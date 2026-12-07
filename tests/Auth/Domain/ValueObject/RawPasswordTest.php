<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\RawPassword;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * create() es para una contraseña nueva (registro, cambio de contraseña): aplica la longitud mínima y sus
 * rechazos son InvalidInputException (400 INVALID_INPUT).
 * fromString() es para el login: no valida, para no revelar la política a quien prueba contraseñas.
 */
#[CoversClass(RawPassword::class)]
final class RawPasswordTest extends TestCase
{
    /**
     * El mínimo es de 8 caracteres, no de 8 bytes. Una "ñ" o una letra con tilde ocupa 2 bytes en UTF-8 y un
     * emoji 4, así que contar bytes deja pasar contraseñas de 4 caracteres, o de 2.
     */
    #[Test]
    #[DataProvider('passwordsLongEnough')]
    public function it_accepts_a_new_password_of_at_least_8_characters(string $password): void
    {
        self::assertSame($password, RawPassword::create($password)->value());
    }

    /** @return array<string, array{string}> */
    public static function passwordsLongEnough(): array
    {
        return [
            '8 caracteres, el mínimo'      => ['abcdefgh'],
            '8 caracteres de 2 bytes'      => [str_repeat('ñ', 8)],
            'frase larga'                  => ['una frase de paso bastante larga'],
        ];
    }

    #[Test]
    #[DataProvider('passwordsTooShort')]
    public function it_rejects_a_new_password_shorter_than_8_characters_as_client_input(string $password): void
    {
        $this->expectException(InvalidInputException::class);

        RawPassword::create($password);
    }

    /** @return array<string, array{string}> */
    public static function passwordsTooShort(): array
    {
        return [
            'vacía'                              => [''],
            '7 caracteres'                       => ['abcdefg'],
            '7 caracteres de 2 bytes (14 bytes)' => [str_repeat('ñ', 7)],
            '4 caracteres de 2 bytes (8 bytes)'  => ['ñáéí'],
            '2 emojis (8 bytes)'                 => ["\u{1F512}\u{1F511}"],
        ];
    }

    /**
     * Se guarda tal cual la escribió la persona: no se recortan espacios ni se cambian mayúsculas.
     * Si se tocara, el login compararía contra algo distinto de lo que se escribe.
     */
    #[Test]
    public function it_keeps_the_password_exactly_as_typed(): void
    {
        self::assertSame('  Mi Clave 1  ', RawPassword::create('  Mi Clave 1  ')->value());
    }

    /**
     * Un error distinto para "demasiado corta" en el login le diría a quien prueba contraseñas cuál es la
     * política. Una contraseña que no la cumple simplemente no coincide con el hash.
     */
    #[Test]
    public function the_login_takes_any_password_without_checking_the_policy(): void
    {
        self::assertSame('abc', RawPassword::fromString('abc')->value());
    }
}
