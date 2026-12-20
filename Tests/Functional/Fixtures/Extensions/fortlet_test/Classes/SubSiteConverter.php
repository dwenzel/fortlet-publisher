<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Functional\Fixtures\Extensions\fortlet_test\Classes;

use Dwenzel\FortletPublisher\Mapping\Configuration\PropertyMapping;
use Dwenzel\FortletPublisher\Mapping\Converter\ConversionContext;
use Dwenzel\FortletPublisher\Mapping\Converter\Converter;
use Dwenzel\FortletPublisher\Mapping\Converter\ConverterRegistry;
use Dwenzel\FortletPublisher\Mapping\Converter\ReadsNoField;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * A converter of an installation: a page starts a section when it carries its own
 * TypoScript template record.
 */
final readonly class SubSiteConverter implements Converter, ReadsNoField
{
    public function __construct(
        private ConnectionPool $connectionPool,
    ) {}

    public function name(): string
    {
        return 'subSite';
    }

    public function validate(PropertyMapping $property, ConverterRegistry $converters): array
    {
        return [];
    }

    public function convert(mixed $value, PropertyMapping $property, ConversionContext $context): bool
    {
        $uid = $context->record['uid'] ?? 0;
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_template');

        return $queryBuilder
            ->count('uid')
            ->from('sys_template')
            ->where($queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter(is_numeric($uid) ? (int)$uid : 0, \Doctrine\DBAL\ParameterType::INTEGER)))
            ->executeQuery()
            ->fetchOne() > 0;
    }
}
