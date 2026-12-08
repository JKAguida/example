<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\ExerciseNotes;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Las notas de ejecución: hasta 1000 caracteres, con saltos de línea (un "\r\n" se guarda como "\n") y sin
 * otros caracteres de control. Los espacios de los extremos no se guardan. Unas notas vacías no son unas
 * notas: lo que manda el cliente pasa por fromOptional(), que devuelve null.
 */
#[CoversClass(ExerciseNotes::class)]
final class ExerciseNotesTest extends TestCase
{
    #[Test]
    public function it_keeps_the_line_breaks_and_drops_the_spaces_at_both_ends(): void
    {
        self::assertSame(
            "Bajar en 3 s.\nNo bloquear codos.",
            ExerciseNotes::create("  Bajar en 3 s.\r\nNo bloquear codos.\n ")->value(),
        );
    }

    #[Test]
    public function up_to_1000_characters_are_accepted(): void
    {
        self::assertSame(1000, mb_strlen(ExerciseNotes::create(str_repeat('é', 1000))->value()));
    }

    #[Test]
    #[DataProvider('invalidNotes')]
    public function it_rejects_invalid_notes_as_client_input(string $notes): void
    {
        $this->expectException(InvalidInputException::class);

        ExerciseNotes::create($notes);
    }

    /** @return array<string, array{string}> */
    public static function invalidNotes(): array
    {
        return [
            'vacías'                    => [''],
            'solo espacios y saltos'    => [" \n \n "],
            '1001 caracteres'           => [str_repeat('é', 1001)],
            'con un carácter nulo'      => ["Notas\0 más"],
            'con un escape de terminal' => ["Notas \e[31m rojas"],
            'con un tabulador'          => ["Notas\tcon tabulador"],
            'que no es UTF-8 válido'    => ["Notas \xFF más"],
        ];
    }

    /** Lo que manda el cliente puede faltar o venir vacío: en los dos casos no hay notas. */
    #[Test]
    public function an_absent_or_blank_value_means_no_notes(): void
    {
        self::assertNull(ExerciseNotes::fromOptional(null));
        self::assertNull(ExerciseNotes::fromOptional(''));
        self::assertNull(ExerciseNotes::fromOptional("  \n "));
        self::assertSame('Agarre prono', ExerciseNotes::fromOptional(' Agarre prono ')?->value());
    }

    #[Test]
    public function an_optional_value_that_breaks_the_rule_is_still_client_input(): void
    {
        $this->expectException(InvalidInputException::class);

        ExerciseNotes::fromOptional(str_repeat('a', 1001));
    }

    #[Test]
    public function a_stored_value_loads_as_it_is_and_one_that_breaks_the_rule_is_corrupted_data(): void
    {
        self::assertSame("Línea 1\nLínea 2", ExerciseNotes::fromString("Línea 1\nLínea 2")->value());

        $this->expectException(CorruptedPersistedDataException::class);
        ExerciseNotes::fromString(str_repeat('a', 1001));
    }
}
