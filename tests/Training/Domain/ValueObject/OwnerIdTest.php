<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\ValueObject\OwnerId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * El dueño de un ejercicio o una rutina. Es el id del usuario de Auth, pero Training no importa nada de Auth:
 * tiene su propio value object. Delega el formato en UUIDv7, que tiene sus propios tests.
 */
#[CoversClass(OwnerId::class)]
#[UsesClass(UUIDv7::class)]
final class OwnerIdTest extends TestCase
{
    private const STORED = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const OTHER = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e90';

    #[Test]
    public function it_loads_an_id(): void
    {
        self::assertSame(self::STORED, OwnerId::fromString(self::STORED)->value());
    }

    #[Test]
    public function it_treats_a_value_that_is_not_a_uuid_as_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        OwnerId::fromString('no-es-un-uuid');
    }

    #[Test]
    public function two_ids_are_equal_only_with_the_same_value(): void
    {
        self::assertTrue(OwnerId::fromString(self::STORED)->equals(OwnerId::fromString(self::STORED)));
        self::assertFalse(OwnerId::fromString(self::STORED)->equals(OwnerId::fromString(self::OTHER)));
    }
}
