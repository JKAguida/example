<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\ExerciseName;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El nombre de un ejercicio: de 1 a 60 caracteres sin contar los espacios de los extremos, que no se
 * guardan, y sin caracteres de control. Admite cualquier letra, número o signo ("Press 45°", "Curl (EZ)").
 * create() es para lo que escribe el cliente (400); fromString(), para lo guardado (500).
 */
#[CoversClass(ExerciseName::class)]
final class ExerciseNameTest extends TestCase
{
    #[Test]
    #[DataProvider('validNames')]
    public function it_accepts_any_printable_text_of_up_to_60_characters(string $name): void
    {
        self::assertSame($name, ExerciseName::create($name)->value());
    }

    /** @return array<string, array{string}> */
    public static function validNames(): array
    {
        return [
            'una letra'                => ['A'],
            'con números y signos'     => ['Press inclinado 45° (mancuernas)'],
            'con eñe y tildes'         => ['Extensión de cuádriceps en máquina'],
            '60 caracteres con tildes' => [str_repeat('á', 60)],
            'espacios dentro'          => ['Peso   muerto'],
        ];
    }

    #[Test]
    public function the_spaces_at_both_ends_do_not_count_and_are_not_kept(): void
    {
        self::assertSame('Sentadilla', ExerciseName::create("  Sentadilla \t")->value());
        self::assertSame(str_repeat('a', 60), ExerciseName::create(' ' . str_repeat('a', 60) . ' ')->value());
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function it_rejects_an_invalid_name_as_client_input(string $name): void
    {
        $this->expectException(InvalidInputException::class);

        ExerciseName::create($name);
    }

    /** @return array<string, array{string}> */
    public static function invalidNames(): array
    {
        return [
            'vacío'                        => [''],
            'solo espacios'                => ['   '],
            '61 caracteres'                => [str_repeat('á', 61)],
            'con un salto de línea dentro' => ["Press\nbanca"],
            'con un tabulador dentro'      => ["Press\tbanca"],
            'con un carácter nulo'         => ["Press\0banca"],
            'con U+2028 dentro'            => ["Press\u{2028}banca"],
            'que no es UTF-8 válido'       => ["Press \xFF"],
        ];
    }

    #[Test]
    public function a_stored_valid_name_loads_as_it_is(): void
    {
        self::assertSame('Dominadas', ExerciseName::fromString('Dominadas')->value());
    }

    #[Test]
    public function a_stored_name_that_breaks_the_rule_is_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        ExerciseName::fromString('');
    }

    /** El mensaje va al log y el nombre lo escribió el usuario: no se copia. */
    #[Test]
    public function the_corrupted_data_message_does_not_copy_the_stored_value(): void
    {
        try {
            ExerciseName::fromString("nombre\nsecreto");
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            self::assertStringNotContainsString('secreto', $e->getMessage());
            self::assertInstanceOf(InvalidInputException::class, $e->getPrevious());
        }
    }
}
