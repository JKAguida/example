<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** El id de una actividad de plantilla. Delega el formato en UUIDv7, que tiene sus propios tests. */
#[CoversClass(TemplateActivityId::class)]
#[UsesClass(UUIDv7::class)]
final class TemplateActivityIdTest extends TestCase
{
    private const STORED = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OTHER = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e90';

    #[Test]
    public function every_generated_id_is_different(): void
    {
        self::assertFalse(TemplateActivityId::generate()->equals(TemplateActivityId::generate()));
    }

    #[Test]
    public function it_loads_a_stored_id(): void
    {
        self::assertSame(self::STORED, TemplateActivityId::fromString(self::STORED)->value());
    }

    #[Test]
    public function it_treats_a_stored_value_that_is_not_a_uuid_as_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        TemplateActivityId::fromString('no-es-un-uuid');
    }

    #[Test]
    public function it_tells_whether_what_the_client_sends_can_be_an_id(): void
    {
        self::assertTrue(TemplateActivityId::isWellFormed(self::STORED));
        self::assertFalse(TemplateActivityId::isWellFormed('no-es-un-uuid'));
        self::assertFalse(TemplateActivityId::isWellFormed(strtoupper(self::STORED)));
    }

    #[Test]
    public function two_ids_are_equal_only_with_the_same_value(): void
    {
        self::assertTrue(TemplateActivityId::fromString(self::STORED)->equals(TemplateActivityId::fromString(self::STORED)));
        self::assertFalse(TemplateActivityId::fromString(self::STORED)->equals(TemplateActivityId::fromString(self::OTHER)));
    }
}
