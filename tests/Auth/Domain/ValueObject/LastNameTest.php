<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\ValueObject;

use App\Auth\Domain\ValueObject\LastName;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Misma regla que UserName (ver UserNameTest).
 * create() recibe lo que escribe el cliente: sus rechazos son InvalidInputException (400 INVALID_INPUT).
 * fromString() recibe lo que está guardado: sus rechazos son CorruptedPersistedDataException (500).
 */
#[CoversClass(LastName::class)]
final class LastNameTest extends TestCase
{
    #[Test]
    #[DataProvider('validLastNames')]
    public function it_accepts_a_last_name_made_of_letters_and_spaces(string $lastName): void
    {
        self::assertSame($lastName, LastName::create($lastName)->value());
    }

    /** @return array<string, array{string}> */
    public static function validLastNames(): array
    {
        return [
            'simple'                => ['López'],
            'dos apellidos'         => ['López Pérez'],
            'con partícula'         => ['De la Cruz'],
            'con eñe y diéresis'    => ['Muñoz Güell'],
        ];
    }

    #[Test]
    #[DataProvider('lastNamesAtTheLengthLimits')]
    public function it_counts_letters_not_bytes_at_the_length_limits(string $lastName): void
    {
        self::assertSame($lastName, LastName::create($lastName)->value());
    }

    /** @return array<string, array{string}> */
    public static function lastNamesAtTheLengthLimits(): array
    {
        return [
            '3 letras sin tilde'   => ['Paz'],
            '3 letras de 2 bytes'  => [str_repeat('ñ', 3)],
            '32 letras sin tilde'  => [str_repeat('a', 32)],
            '32 letras de 2 bytes' => [str_repeat('ñ', 32)],
        ];
    }

    #[Test]
    #[DataProvider('lastNamesOutsideTheLengthLimits')]
    public function it_rejects_a_last_name_shorter_than_3_or_longer_than_32_letters(string $lastName): void
    {
        $this->expectException(InvalidInputException::class);

        LastName::create($lastName);
    }

    /** @return array<string, array{string}> */
    public static function lastNamesOutsideTheLengthLimits(): array
    {
        return [
            '2 letras sin tilde'              => ['Li'],
            '2 letras, una de 2 bytes'        => ['Ñu'],
            '2 letras con espacios alrededor' => ['  Li  '],
            '33 letras sin tilde'             => [str_repeat('a', 33)],
            '33 letras de 2 bytes'            => [str_repeat('ñ', 33)],
        ];
    }

    #[Test]
    public function it_removes_the_spaces_around_the_last_name(): void
    {
        self::assertSame('López Pérez', LastName::create('  López Pérez  ')->value());
    }

    #[Test]
    #[DataProvider('lastNamesWithoutLetters')]
    public function it_rejects_a_last_name_with_no_letters(string $lastName): void
    {
        $this->expectException(InvalidInputException::class);

        LastName::create($lastName);
    }

    /** @return array<string, array{string}> */
    public static function lastNamesWithoutLetters(): array
    {
        return [
            'vacío'                     => [''],
            'solo espacios'             => ['   '],
            'solo tabuladores'          => ["\t\t\t"],
            'solo espacios sin ruptura' => ["\u{00A0}\u{00A0}\u{00A0}"],
        ];
    }

    #[Test]
    #[DataProvider('lastNamesWithForbiddenCharacters')]
    public function it_rejects_characters_that_are_not_letters(string $lastName): void
    {
        $this->expectException(InvalidInputException::class);

        LastName::create($lastName);
    }

    /** @return array<string, array{string}> */
    public static function lastNamesWithForbiddenCharacters(): array
    {
        return [
            'número'                   => ['López2'],
            'símbolo'                  => ['López!'],
            'etiqueta HTML'            => ['<b>López</b>'],
            'tabulador entre palabras' => ["López\tPérez"],
            'salto de línea'           => ["López\nPérez"],
            'bytes que no son UTF-8'   => ["\xA1\xA1\xA1"],
        ];
    }

    #[Test]
    public function it_loads_a_stored_last_name_that_follows_the_rule(): void
    {
        self::assertSame('López Pérez', LastName::fromString('López Pérez')->value());
    }

    #[Test]
    #[DataProvider('storedLastNamesThatBreakTheRule')]
    public function it_treats_a_stored_last_name_that_breaks_the_rule_as_corrupted_data(string $stored): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        LastName::fromString($stored);
    }

    /** @return array<string, array{string}> */
    public static function storedLastNamesThatBreakTheRule(): array
    {
        return [
            '2 letras'               => ['Ñu'],
            'solo espacios'          => ['   '],
            '33 letras'              => [str_repeat('ñ', 33)],
            'número'                 => ['López2'],
            'bytes que no son UTF-8' => ["\xA1\xA1\xA1"],
        ];
    }

    #[Test]
    public function the_corrupted_data_error_keeps_the_reason_but_not_the_last_name(): void
    {
        try {
            LastName::fromString('Ñu');
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            $previous = $e->getPrevious();
            self::assertInstanceOf(InvalidInputException::class, $previous);
            self::assertStringNotContainsString('Ñu', $e->getMessage());
            self::assertStringNotContainsString('Ñu', $previous->getMessage());
        }
    }
}
