<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\PlannedActivityId;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** El id de una actividad de un día. Delega el formato en UUIDv7, que tiene sus propios tests. */
#[CoversClass(PlannedActivityId::class)]
#[UsesClass(UUIDv7::class)]
final class PlannedActivityIdTest extends TestCase
{
    private const STORED = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OTHER = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e90';

    #[Test]
    public function every_generated_id_is_different(): void
    {
        self::assertFalse(PlannedActivityId::generate()->equals(PlannedActivityId::generate()));
    }

    #[Test]
    public function it_loads_a_stored_id(): void
    {
        self::assertSame(self::STORED, PlannedActivityId::fromString(self::STORED)->value());
    }

    #[Test]
    public function it_treats_a_stored_value_that_is_not_a_uuid_as_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        PlannedActivityId::fromString('no-es-un-uuid');
    }

    #[Test]
    public function it_tells_whether_what_the_client_sends_can_be_an_id(): void
    {
        self::assertTrue(PlannedActivityId::isWellFormed(self::STORED));
        self::assertFalse(PlannedActivityId::isWellFormed('no-es-un-uuid'));
        self::assertFalse(PlannedActivityId::isWellFormed(strtoupper(self::STORED)));
    }

    #[Test]
    public function two_ids_are_equal_only_with_the_same_value(): void
    {
        self::assertTrue(PlannedActivityId::fromString(self::STORED)->equals(PlannedActivityId::fromString(self::STORED)));
        self::assertFalse(PlannedActivityId::fromString(self::STORED)->equals(PlannedActivityId::fromString(self::OTHER)));
    }
}
