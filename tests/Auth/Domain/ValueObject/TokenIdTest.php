<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\TokenId;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Shared\Domain\ValueObject\UUIDv7Test;

/**
 * TokenId delega el formato en UUIDv7, que tiene sus propios tests: aquí solo se comprueba que lo usa.
 */
#[CoversClass(TokenId::class)]
#[UsesClass(UUIDv7::class)]
final class TokenIdTest extends TestCase
{
    private const STORED = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    #[Test]
    public function it_generates_a_version_7_uuid(): void
    {
        self::assertMatchesRegularExpression(UUIDv7Test::VERSION_7, TokenId::generate()->value());
    }

    #[Test]
    public function it_generates_a_different_id_each_time(): void
    {
        self::assertNotSame(TokenId::generate()->value(), TokenId::generate()->value());
    }

    #[Test]
    public function it_loads_a_stored_id(): void
    {
        self::assertSame(self::STORED, TokenId::fromString(self::STORED)->value());
    }

    #[Test]
    public function it_treats_a_stored_value_that_is_not_a_uuid_as_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        TokenId::fromString('no-es-un-uuid');
    }

    #[Test]
    public function two_ids_with_the_same_value_are_equal(): void
    {
        self::assertTrue(TokenId::fromString(self::STORED)->equals(TokenId::fromString(self::STORED)));
    }

    #[Test]
    public function two_different_ids_are_not_equal(): void
    {
        self::assertFalse(TokenId::fromString(self::STORED)->equals(TokenId::generate()));
    }
}
