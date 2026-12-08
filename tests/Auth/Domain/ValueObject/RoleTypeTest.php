<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\RoleType;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RoleType::fromString() es para el valor guardado en la base (roles.roleType y user_roles). Uno que el código no conoce es un dato
 * corrupto (500 CORRUPTED_DATA), como en los demás fromString(). El from() nativo de PHP lanzaba ValueError,
 * que salía como un error inesperado (500 SERVER_ERROR) (decidido el 2026-12-07).
 */
#[CoversClass(RoleType::class)]
final class RoleTypeTest extends TestCase
{
    #[Test]
    #[DataProvider('storedValues')]
    public function a_known_stored_value_gives_its_case(string $stored, RoleType $expected): void
    {
        self::assertSame($expected, RoleType::fromString($stored));
    }

    /** @return array<string, array{string, RoleType}> */
    public static function storedValues(): array
    {
        return [
            'rol de usuario' => ['user_role', RoleType::User],
            'rol de admin'   => ['admin_role', RoleType::Admin],
        ];
    }

    /** Sin tolerancias: el valor tiene que ser exactamente el que guarda la app. */
    #[Test]
    #[DataProvider('unknownValues')]
    public function an_unknown_stored_value_is_corrupted_data(string $stored): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        RoleType::fromString($stored);
    }

    /** @return array<string, array{string}> */
    public static function unknownValues(): array
    {
        return [
            'un rol que el código no conoce' => ['jefe_role'],
            'en mayúsculas'                  => ['ADMIN_ROLE'],
            'con un espacio delante'         => [' admin_role'],
            'el nombre del caso, no su valor' => ['Admin'],
            'vacío'                          => [''],
        ];
    }

    /** El mensaje va al log: dice qué se esperaba y no copia el valor, como los demás fromString(). */
    #[Test]
    public function its_message_names_the_type_and_does_not_copy_the_value(): void
    {
        try {
            RoleType::fromString('jefe_role');
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            self::assertStringContainsString('RoleType', $e->getMessage());
            self::assertStringNotContainsString('jefe_role', $e->getMessage());
        }
    }
}
