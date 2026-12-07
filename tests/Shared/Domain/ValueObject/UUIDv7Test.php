<?php

declare(strict_types=1);

namespace Tests\Shared\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * La regla de todos los ids (UserId, RoleId, TokenId) vive aquí. fromString() recibe valores de la base o
 * del JWT, que firma el servidor: si no son un UUID, el problema es del servidor (500 CORRUPTED_DATA).
 */
#[CoversClass(UUIDv7::class)]
final class UUIDv7Test extends TestCase
{
    /** Versión 7 en el primer dígito del tercer bloque; variante RFC (8, 9, a o b) en el primero del cuarto. */
    public const VERSION_7 = '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/';

    private const STORED = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    #[Test]
    public function it_generates_a_version_7_uuid(): void
    {
        self::assertMatchesRegularExpression(self::VERSION_7, UUIDv7::generate()->value());
    }

    #[Test]
    public function it_generates_a_different_uuid_each_time(): void
    {
        self::assertNotSame(UUIDv7::generate()->value(), UUIDv7::generate()->value());
    }

    #[Test]
    public function it_loads_a_stored_uuid(): void
    {
        self::assertSame(self::STORED, UUIDv7::fromString(self::STORED)->value());
    }

    #[Test]
    #[DataProvider('valuesThatAreNotUuids')]
    public function it_treats_a_value_that_is_not_a_uuid_as_corrupted_data(string $value): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        UUIDv7::fromString($value);
    }

    /** @return array<string, array{string}> */
    public static function valuesThatAreNotUuids(): array
    {
        return [
            'vacío'                        => [''],
            'texto'                        => ['no-es-un-uuid'],
            'un carácter de menos'         => ['019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9'],
            'letra que no es hexadecimal'  => ['019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9g'],
            'sin guiones'                  => ['019aff3e5a1b7c2d8e3f4a5b6c7d8e9f'],
        ];
    }

    #[Test]
    public function two_uuids_with_the_same_value_are_equal(): void
    {
        self::assertTrue(UUIDv7::fromString(self::STORED)->equals(UUIDv7::fromString(self::STORED)));
    }

    #[Test]
    public function two_different_uuids_are_not_equal(): void
    {
        self::assertFalse(UUIDv7::fromString(self::STORED)->equals(UUIDv7::generate()));
    }
}
