<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\RoleId;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Shared\Domain\ValueObject\UUIDv7Test;

/**
 * RoleId delega el formato en UUIDv7, que tiene sus propios tests: aquí solo se comprueba que lo usa.
 */
#[CoversClass(RoleId::class)]
#[UsesClass(UUIDv7::class)]
final class RoleIdTest extends TestCase
{
    private const STORED = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    #[Test]
    public function it_generates_a_version_7_uuid(): void
    {
        self::assertMatchesRegularExpression(UUIDv7Test::VERSION_7, RoleId::generate()->value());
    }

    #[Test]
    public function it_generates_a_different_id_each_time(): void
    {
        self::assertNotSame(RoleId::generate()->value(), RoleId::generate()->value());
    }

    #[Test]
    public function it_loads_a_stored_id(): void
    {
        self::assertSame(self::STORED, RoleId::fromString(self::STORED)->value());
    }

    #[Test]
    public function it_treats_a_stored_value_that_is_not_a_uuid_as_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        RoleId::fromString('no-es-un-uuid');
    }

    #[Test]
    public function two_ids_with_the_same_value_are_equal(): void
    {
        self::assertTrue(RoleId::fromString(self::STORED)->equals(RoleId::fromString(self::STORED)));
    }

    #[Test]
    public function two_different_ids_are_not_equal(): void
    {
        self::assertFalse(RoleId::fromString(self::STORED)->equals(RoleId::generate()));
    }
}
