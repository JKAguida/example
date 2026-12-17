<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * El título de la actividad: de 1 a 100 caracteres sin contar los espacios de los extremos, en una sola línea.
 * create() para el cliente (400), fromString() para lo guardado (500).
 */
#[CoversClass(ActivityTitle::class)]
final class ActivityTitleTest extends TestCase
{
    #[Test]
    #[DataProvider('validTexts')]
    public function it_accepts_any_printable_text_of_up_to_100_characters(string $text): void
    {
        self::assertSame($text, ActivityTitle::create($text)->value());
    }

    /** @return array<string, array{string}> */
    public static function validTexts(): array
    {
        return [
            'una letra'                 => ['A'],
            'con números y signos'      => ['Reunión: plan 2027 (sala 3)'],
            '100 caracteres con tildes' => [str_repeat('é', 100)],
        ];
    }

    #[Test]
    public function the_spaces_at_both_ends_do_not_count_and_are_not_kept(): void
    {
        self::assertSame('Oficina', ActivityTitle::create("  Oficina \t")->value());
    }

    #[Test]
    #[DataProvider('invalidTexts')]
    public function it_rejects_an_invalid_text_as_client_input(string $text): void
    {
        $this->expectException(InvalidInputException::class);

        ActivityTitle::create($text);
    }

    /** @return array<string, array{string}> */
    public static function invalidTexts(): array
    {
        return [
            'vacío'                  => [''],
            'solo espacios'          => ['   '],
            '101 caracteres'         => [str_repeat('é', 101)],
            'con un salto de línea'  => ["Día\n1"],
            'con U+2028 dentro'      => ["Día\u{2028}1"],
            'con U+2029 dentro'      => ["Día\u{2029}1"],
            'que no es UTF-8 válido' => ["Día \xFF"],
        ];
    }

    #[Test]
    public function a_stored_text_that_breaks_the_rule_is_corrupted_data_without_copying_it(): void
    {
        self::assertSame('Oficina', ActivityTitle::fromString('Oficina')->value());
        try {
            ActivityTitle::fromString("cita\nsecreta");
            self::fail('Se esperaba CorruptedPersistedDataException');
        } catch (CorruptedPersistedDataException $e) {
            self::assertStringNotContainsString('secreta', $e->getMessage());
            self::assertInstanceOf(InvalidInputException::class, $e->getPrevious());
        }
    }
}
