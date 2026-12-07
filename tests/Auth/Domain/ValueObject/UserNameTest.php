<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Todos los rechazos son InvalidInputException: el nombre lo escribe el cliente (400 INVALID_INPUT).
 */
#[CoversClass(UserName::class)]
final class UserNameTest extends TestCase
{
    #[Test]
    #[DataProvider('validNames')]
    public function it_accepts_a_name_made_of_letters_and_spaces(string $name): void
    {
        self::assertSame($name, UserName::create($name)->value());
    }

    /** @return array<string, array{string}> */
    public static function validNames(): array
    {
        return [
            'simple'               => ['Ana'],
            'compuesto'            => ['Ana María'],
            'con eñe'              => ['Begoña'],
            'con diéresis'         => ['Günter'],
            'mayúsculas con tilde' => ['ÍÑIGO'],
        ];
    }

    /**
     * Los límites son de 3 y 32 letras. Una letra con tilde o una eñe ocupa 2 bytes en UTF-8,
     * así que contar bytes deja pasar nombres de 2 letras y rechaza nombres de 32.
     */
    #[Test]
    #[DataProvider('namesAtTheLengthLimits')]
    public function it_counts_letters_not_bytes_at_the_length_limits(string $name): void
    {
        self::assertSame($name, UserName::create($name)->value());
    }

    /** @return array<string, array{string}> */
    public static function namesAtTheLengthLimits(): array
    {
        return [
            '3 letras sin tilde'   => ['Eva'],
            '3 letras de 2 bytes'  => [str_repeat('ñ', 3)],
            '32 letras sin tilde'  => [str_repeat('a', 32)],
            '32 letras de 2 bytes' => [str_repeat('ñ', 32)],
        ];
    }

    #[Test]
    #[DataProvider('namesOutsideTheLengthLimits')]
    public function it_rejects_a_name_shorter_than_3_or_longer_than_32_letters(string $name): void
    {
        $this->expectException(InvalidInputException::class);

        UserName::create($name);
    }

    /** @return array<string, array{string}> */
    public static function namesOutsideTheLengthLimits(): array
    {
        return [
            '2 letras sin tilde'            => ['Jo'],
            '2 letras, una de 2 bytes'      => ['Añ'],
            '2 letras con espacios alrededor' => ['  Jo  '],
            '33 letras sin tilde'           => [str_repeat('a', 33)],
            '33 letras de 2 bytes'          => [str_repeat('ñ', 33)],
        ];
    }

    /**
     * Los espacios de los extremos casi siempre son un descuido al escribir: se quitan y no se guardan.
     */
    #[Test]
    public function it_removes_the_spaces_around_the_name(): void
    {
        self::assertSame('Ana María', UserName::create('  Ana María  ')->value());
    }

    #[Test]
    #[DataProvider('namesWithoutLetters')]
    public function it_rejects_a_name_with_no_letters(string $name): void
    {
        $this->expectException(InvalidInputException::class);

        UserName::create($name);
    }

    /** @return array<string, array{string}> */
    public static function namesWithoutLetters(): array
    {
        return [
            'vacío'                      => [''],
            'solo espacios'              => ['   '],
            'solo tabuladores'           => ["\t\t\t"],
            'solo espacios sin ruptura'  => ["\u{00A0}\u{00A0}\u{00A0}"],
        ];
    }

    #[Test]
    #[DataProvider('namesWithForbiddenCharacters')]
    public function it_rejects_characters_that_are_not_letters(string $name): void
    {
        $this->expectException(InvalidInputException::class);

        UserName::create($name);
    }

    /** @return array<string, array{string}> */
    public static function namesWithForbiddenCharacters(): array
    {
        return [
            'número'                    => ['Ana2'],
            'símbolo'                   => ['Ana!'],
            'etiqueta HTML'             => ['<b>Ana</b>'],
            'tabulador entre palabras'  => ["Ana\tMaría"],
            'salto de línea'            => ["Ana\nMaría"],
            'bytes que no son UTF-8'    => ["\xA1\xA1\xA1"],
        ];
    }
}
