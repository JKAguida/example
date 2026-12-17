<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El nombre de la plantilla: de 1 a 60 caracteres sin contar los espacios de los extremos, en una sola línea.
 * create() para el cliente (400), fromString() para lo guardado (500).
 */
#[CoversClass(DayTemplateName::class)]
final class DayTemplateNameTest extends TestCase
{
    #[Test]
    #[DataProvider('validTexts')]
    public function it_accepts_any_printable_text_of_up_to_60_characters(string $text): void
    {
        self::assertSame($text, DayTemplateName::create($text)->value());
    }

    /** @return array<string, array{string}> */
    public static function validTexts(): array
    {
        return [
            'una letra'                => ['A'],
            'con números y signos'     => ['Día de oficina (martes)'],
            '60 caracteres con tildes' => [str_repeat('é', 60)],
        ];
    }

    #[Test]
    public function the_spaces_at_both_ends_do_not_count_and_are_not_kept(): void
    {
        self::assertSame('Oficina', DayTemplateName::create("  Oficina \t")->value());
    }

    #[Test]
    #[DataProvider('invalidTexts')]
    public function it_rejects_an_invalid_text_as_client_input(string $text): void
    {
        $this->expectException(InvalidInputException::class);

        DayTemplateName::create($text);
    }

    /** @return array<string, array{string}> */
    public static function invalidTexts(): array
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
    public function a_stored_text_that_breaks_the_rule_is_corrupted_data_without_copying_it(): void
    {
        self::assertSame('Oficina', DayTemplateName::fromString('Oficina')->value());
        try {
            DayTemplateName::fromString("cita\nsecreta");
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            self::assertStringNotContainsString('secreta', $e->getMessage());
            self::assertInstanceOf(InvalidInputException::class, $e->getPrevious());
        }
    }
}
