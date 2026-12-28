<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Controller;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\TargetClient;
use Dwenzel\FortletPublisher\Configuration\Target;
use Dwenzel\FortletPublisher\Configuration\TargetRegistry;
use Dwenzel\FortletPublisher\Identity\FortletIdGenerator;
use Dwenzel\FortletPublisher\Mapping\ItemMapper;
use Dwenzel\FortletPublisher\Mapping\NotPublishable;
use Dwenzel\FortletPublisher\Mapping\Tca;
use Dwenzel\FortletPublisher\Mapping\TypeCheck;
use Dwenzel\FortletPublisher\Permission\PublishPermission;
use Dwenzel\FortletPublisher\Publication\PublicationRepository;
use Dwenzel\FortletPublisher\Publication\Publisher;
use Dwenzel\FortletPublisher\Publication\RecordReference;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Publishes or removes the independent item of one record on one target, without the pages
 * that refer to it. A record whose entry follows its pages (`publish: withPages`) is only
 * updated: sent again while its item is on the target.
 *
 * POST fields: table, uid, target (identifier), action (publish|remove|update).
 * Answers JSON {success, title, message, violations}. Refused requests
 * (400/403) never reach the target.
 */
final readonly class RecordActionController
{
    use AnswersActions;

    private const ACTIONS = ['publish', 'remove', 'update'];

    public function __construct(
        private TargetRegistry $targetRegistry,
        private PublishPermission $permission,
        private ItemMapper $itemMapper,
        private Publisher $publisher,
        private FortletIdGenerator $idGenerator,
        private LanguageServiceFactory $languageServiceFactory,
        private TargetClient $client,
        private TypeCheck $typeCheck,
        private PublicationRepository $publications,
    ) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $user = $GLOBALS['BE_USER'] ?? null;
        if (!$user instanceof BackendUserAuthentication || !is_array($user->user)) {
            return $this->refuse($this->languageServiceFactory->create('en'), 'noUser', 403);
        }
        $language = $this->languageServiceFactory->createFromUserPreferences($user);

        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $table = $body['table'] ?? null;
        $uid = filter_var($body['uid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $targetIdentifier = $body['target'] ?? null;
        $action = $body['action'] ?? null;
        if (!is_string($table) || !Tca::exists($table) || $table === 'pages' || !is_int($uid)
            || !is_string($targetIdentifier) || !in_array($action, self::ACTIONS, true)) {
            return $this->refuse($language, 'badRequest', 400);
        }
        if (!$user->check('tables_select', $table)) {
            return $this->refuse($language, 'recordAccess', 403);
        }
        $record = BackendUtility::getRecord($table, $uid);
        if (!is_array($record)) {
            return $this->refuse($language, 'recordAccess', 403);
        }
        $pid = is_numeric($record['pid'] ?? null) ? (int)$record['pid'] : 0;
        if ($pid < 1 || !is_array(BackendUtility::readPageAccess($pid, $user->getPagePermsClause(Permission::PAGE_SHOW)))) {
            return $this->refuse($language, 'recordAccess', 403);
        }
        try {
            $site = $this->itemMapper->siteOf($table, $uid);
        } catch (NotPublishable) {
            return $this->refuse($language, 'recordOutsideSite', 400);
        }
        $target = $this->targetRegistry->forSite($site)->get($targetIdentifier);
        if ($target === null) {
            return $this->refuse($language, 'unknownTarget', 400, [$targetIdentifier]);
        }
        if (!$this->permission->mayPublish($user, $target)) {
            return $this->refuse($language, 'permission', 403, [$target->label]);
        }
        if (!$this->itemMapper->maps($site, $table)) {
            return $this->refuse($language, 'unmappedTable', 400, [$table]);
        }

        $followsPages = $this->itemMapper->followsPages($site, $table);
        if ($followsPages && $action !== 'update') {
            return $this->refuse($language, 'followsPages', 400, [$table]);
        }
        if ($action === 'update' && !(bool)$this->publications->find(new RecordReference($table, $uid), $target->identifier)?->isPublished()) {
            return $this->refuse($language, 'notOnTarget', 400, [$target->label]);
        }

        $title = BackendUtility::getRecordTitle($table, $record);
        $title = $title !== '' ? $title : $table . ':' . $uid;

        return $action === 'remove'
            ? $this->remove($language, $site, $table, $uid, $title, $target)
            : $this->publish($language, $table, $uid, $title, $target, $action === 'update' ? 'record.update' : 'record.publish');
    }

    private function publish(LanguageService $language, string $table, int $uid, string $title, Target $target, string $labels): ResponseInterface
    {
        try {
            $item = $this->itemMapper->map($table, $uid, $target);
        } catch (NotPublishable $e) {
            return $this->answer(
                false,
                $this->label($language, 'action.' . $labels . '.failure.title'),
                $this->label($language, 'action.' . $labels . '.failure', [$title, $target->label])
                    . ' ' . $this->label($language, $e->labelKey(), $e->arguments, false),
            );
        }
        $types = $this->client->types($target);
        if ($types instanceof Outcome) {
            return $this->outcome($language, $labels, $types, $title, $target);
        }
        $problems = $this->typeCheck->problems([], $types, [$item->document], $item->selectionTypes);
        if ($problems !== []) {
            return $this->answer(
                false,
                $this->label($language, 'action.' . $labels . '.failure.title'),
                $this->label($language, 'action.' . $labels . '.failure', [$title, $target->label])
                    . ' ' . $this->label($language, 'check.missing', [$target->label, $this->missing($language, $problems)]),
            );
        }
        $outcome = $this->publisher->publishItem($target, $item->source, $item->fortletId, $item->document, $item->files);

        return $this->outcome($language, $labels, $outcome, $title, $target);
    }

    private function remove(LanguageService $language, Site $site, string $table, int $uid, string $title, Target $target): ResponseInterface
    {
        $namespace = $this->targetRegistry->forSite($site)->idNamespace;
        if ($namespace === null) {
            return $this->refuse($language, 'unknownTarget', 400, [$target->identifier]);
        }
        $outcome = $this->publisher->removeItem($target, new RecordReference($table, $uid), $this->idGenerator->forUid($namespace, $table, $uid));

        return $this->outcome($language, 'record.remove', $outcome, $title, $target);
    }
}
