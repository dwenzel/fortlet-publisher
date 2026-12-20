<?php

declare(strict_types=1);

namespace Dwenzel\FortletPublisher\Tests\Unit\Client;

use Dwenzel\FortletPublisher\Client\Outcome;
use Dwenzel\FortletPublisher\Client\OutcomeKind;
use Dwenzel\FortletPublisher\Client\Violation;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class OutcomeTest extends UnitTestCase
{
    #[Test]
    public function successCarriesTheStatus(): void
    {
        $outcome = Outcome::success(201);

        self::assertTrue($outcome->isSuccess());
        self::assertSame(OutcomeKind::Success, $outcome->kind);
        self::assertSame(201, $outcome->statusCode);
        self::assertSame([], $outcome->violations);
    }

    #[Test]
    public function rejectedCarriesTheViolations(): void
    {
        $violations = [new Violation('/data/title', 'is required')];
        $outcome = Outcome::rejected(400, 'Invalid page', $violations);

        self::assertFalse($outcome->isSuccess());
        self::assertSame(OutcomeKind::Rejected, $outcome->kind);
        self::assertSame('Invalid page', $outcome->message);
        self::assertSame('/data/title', $outcome->violations[0]->location);
        self::assertSame('is required', $outcome->violations[0]->message);
    }

    #[Test]
    public function otherKindsCarryStatusAndMessage(): void
    {
        self::assertSame(OutcomeKind::NotAuthorised, Outcome::notAuthorised(401, 'Unauthorized')->kind);
        self::assertSame(OutcomeKind::Conflict, Outcome::conflict(409, 'embedded')->kind);
        self::assertSame(409, Outcome::conflict(409, 'embedded')->statusCode);

        $failed = Outcome::failed(null, 'unreachable');
        self::assertSame(OutcomeKind::Failed, $failed->kind);
        self::assertNull($failed->statusCode);
        self::assertSame('unreachable', $failed->message);
    }
}
