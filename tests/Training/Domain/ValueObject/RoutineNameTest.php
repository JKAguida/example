<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\RoutineName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El nombre de una rutina: la misma regla que el de un ejercicio (de 1 a 60 caracteres sin contar los
 * espacios de los extremos, en una sola línea). create() para el cliente (400), fromString() para lo guardado (500).
 */
#[CoversClass(RoutineName::class)]
final class RoutineNameTest extends TestCase
{
    #[Test]
    #[DataProvider('validNames')]
    public function it_accepts_any_printable_text_of_up_to_60_characters(string $name): void
    {
        self::assertSame($name, RoutineName::create($name)->value());
    }

    /** @return array<string, array{string}> */
    public static function validNames(): array
    {
        return [
            'una letra'                => ['A'],
            'con números y signos'     => ['Día 1: pierna (pesado)'],
            '60 caracteres con tildes' => [str_repeat('é', 60)],
        ];
    }

    #[Test]
    public function the_spaces_at_both_ends_do_not_count_and_are_not_kept(): void
    {
        self::assertSame('Torso', RoutineName::create("  Torso \t")->value());
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function it_rejects_an_invalid_name_as_client_input(string $name): void
    {
        $this->expectException(InvalidInputException::class);

        RoutineName::create($name);
    }

    /** @return array<string, array{string}> */
    public static function invalidNames(): array
    {
        return [
            'vacío'                  => [''],
            'solo espacios'          => ['   '],
            '61 caracteres'          => [str_repeat('é', 61)],
            'con un salto de línea'  => ["Día\n1"],
            'con U+2028 dentro'      => ["Día\u{2028}1"],
            'con U+2029 dentro'      => ["Día\u{2029}1"],
            'que no es UTF-8 válido' => ["Día \xFF"],
        ];
    }

    #[Test]
    public function a_stored_name_that_breaks_the_rule_is_corrupted_data_without_copying_it(): void
    {
        self::assertSame('Pierna', RoutineName::fromString('Pierna')->value());
        try {
            RoutineName::fromString("rutina\nsecreta");
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            self::assertStringNotContainsString('secreta', $e->getMessage());
            self::assertInstanceOf(InvalidInputException::class, $e->getPrevious());
        }
    }
}
