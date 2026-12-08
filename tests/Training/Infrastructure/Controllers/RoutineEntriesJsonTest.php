<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\RoutineEntryRequestDTO;
use App\Training\Infrastructure\Controllers\RoutineEntriesJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Lee las entradas de una rutina del cuerpo JSON: presencia y tipo de cada campo, como PayloadValidator con
 * los textos. Los números van como números JSON enteros (`8`, no `"8"` ni `8.0`); el peso puede faltar, ser
 * null o un número con decimales. Si un valor vale o no (series de 1 a 20…) lo deciden los value objects.
 * Un tipo equivocado es 400 INVALID_INPUT; el mensaje dice qué entrada y qué campos, sin copiar los valores.
 */
#[CoversClass(RoutineEntriesJson::class)]
#[UsesClass(RoutineEntryRequestDTO::class)]
final class RoutineEntriesJsonTest extends TestCase
{
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';

    #[Test]
    public function it_reads_each_entry_in_order(): void
    {
        $dtos = RoutineEntriesJson::read([
            ['exerciseId' => self::PRESS, 'sets' => 4, 'repsMin' => 8, 'repsMax' => 12, 'weightKg' => 22.5],
            ['exerciseId' => 'otro', 'sets' => 3, 'repsMin' => 5, 'repsMax' => 5, 'weightKg' => 60],
            ['exerciseId' => self::PRESS, 'sets' => 1, 'repsMin' => 1, 'repsMax' => 1, 'weightKg' => null],
            ['exerciseId' => self::PRESS, 'sets' => 2, 'repsMin' => 2, 'repsMax' => 3],
        ]);

        self::assertSame(
            [
                [self::PRESS, 4, 8, 12, 22.5],
                ['otro', 3, 5, 5, 60],
                [self::PRESS, 1, 1, 1, null],
                [self::PRESS, 2, 2, 3, null],
            ],
            array_map(static fn(RoutineEntryRequestDTO $d) => [$d->exerciseId(), $d->sets(), $d->repsMin(), $d->repsMax(), $d->weightKg()], $dtos),
        );
    }

    /** Fuera de rango no es asunto del lector: lo rechaza el dominio. */
    #[Test]
    public function out_of_range_numbers_pass_through(): void
    {
        $dtos = RoutineEntriesJson::read([['exerciseId' => '', 'sets' => 0, 'repsMin' => -1, 'repsMax' => 500, 'weightKg' => -2]]);

        self::assertSame([0, -1, 500, -2], [$dtos[0]->sets(), $dtos[0]->repsMin(), $dtos[0]->repsMax(), $dtos[0]->weightKg()]);
    }

    /** @param array<mixed> $entry */
    #[Test]
    #[DataProvider('entriesWithAWrongField')]
    public function an_entry_with_a_missing_field_or_a_wrong_type_is_client_input(array|string|int $entry, string $field): void
    {
        $ok = ['exerciseId' => self::PRESS, 'sets' => 3, 'repsMin' => 8, 'repsMax' => 12];

        try {
            RoutineEntriesJson::read([$ok, $entry]);
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('1', $e->getMessage(), 'dice qué entrada (la segunda, índice 1)');
            self::assertStringContainsString($field, $e->getMessage());
        }
    }

    /** @return array<string, array{array<mixed>|string|int, string}> */
    public static function entriesWithAWrongField(): array
    {
        $ok = ['exerciseId' => self::PRESS, 'sets' => 3, 'repsMin' => 8, 'repsMax' => 12];

        return [
            'sin exerciseId'                 => [array_diff_key($ok, ['exerciseId' => 0]), 'exerciseId'],
            'exerciseId como número'          => [['exerciseId' => 7] + $ok, 'exerciseId'],
            'sin sets'                       => [array_diff_key($ok, ['sets' => 0]), 'sets'],
            'sets como texto'                => [['sets' => '3'] + $ok, 'sets'],
            'sets con decimales'             => [['sets' => 3.0] + $ok, 'sets'],
            'repsMin en null'                => [['repsMin' => null] + $ok, 'repsMin'],
            'repsMax como booleano'          => [['repsMax' => true] + $ok, 'repsMax'],
            'peso como texto'                => [['weightKg' => '20'] + $ok, 'weightKg'],
            'peso como lista'                => [['weightKg' => [20]] + $ok, 'weightKg'],
            'peso como booleano'             => [['weightKg' => false] + $ok, 'weightKg'],
            'la entrada es un texto'         => ['press', 'entrada'],
            'la entrada es un número'        => [3, 'entrada'],
            'la entrada es una lista'        => [[self::PRESS, 3, 8, 12], 'entrada'],
            'la entrada está vacía'          => [[], 'exerciseId'],
        ];
    }

    #[Test]
    public function its_message_copies_none_of_the_values(): void
    {
        try {
            RoutineEntriesJson::read([['exerciseId' => 'secreto', 'sets' => 'valor', 'repsMin' => 8, 'repsMax' => 12]]);
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('sets', $e->getMessage());
            self::assertStringNotContainsString('exerciseId', $e->getMessage(), 'exerciseId sí es texto');
            self::assertStringNotContainsString('secreto', $e->getMessage());
            self::assertStringNotContainsString('valor', $e->getMessage());
        }
    }
}
