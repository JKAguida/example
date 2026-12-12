<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\CompletedSetRequestDTO;
use App\Training\Infrastructure\Controllers\CompletedSetsJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Lee las casillas marcadas de una sesión del cuerpo JSON: presencia y tipo de cada campo, como RoutineEntriesJson.
 * `entry` y `set` son enteros JSON; `exerciseId`, texto; `side`, texto o null (puede faltar: un bilateral); `reps`,
 * entero o null (puede faltar). Si un valor vale (lado conocido, repeticiones de 1 a 100, que cuadre con la rutina)
 * lo deciden el caso de uso y el dominio. Un tipo equivocado es 400 INVALID_INPUT; el mensaje dice qué casilla y qué
 * campos, sin copiar los valores.
 */
#[CoversClass(CompletedSetsJson::class)]
#[UsesClass(CompletedSetRequestDTO::class)]
final class CompletedSetsJsonTest extends TestCase
{
    private const CURL = '019aff3e-7c3d-7e4f-8a51-000000000003';

    #[Test]
    public function it_reads_each_set_in_order(): void
    {
        $dtos = CompletedSetsJson::read([
            ['entry' => 0, 'set' => 1, 'side' => 'left', 'exerciseId' => self::CURL, 'reps' => 10, 'weightKg' => 12.5],
            ['entry' => 2, 'set' => 0, 'side' => null, 'exerciseId' => 'otro', 'reps' => null, 'weightKg' => null],
            ['entry' => 1, 'set' => 3, 'exerciseId' => self::CURL, 'weightKg' => 60],
            ['entry' => 1, 'set' => 2, 'exerciseId' => self::CURL],
        ]);

        // El peso, un número JSON entero o con decimales; null o ausente si no se escribió.
        self::assertSame(
            [[0, 1, 'left', self::CURL, 10, 12.5], [2, 0, null, 'otro', null, null], [1, 3, null, self::CURL, null, 60], [1, 2, null, self::CURL, null, null]],
            array_map(static fn(CompletedSetRequestDTO $d) => [$d->entry(), $d->set(), $d->side(), $d->exerciseId(), $d->reps(), $d->weightKg()], $dtos),
        );
    }

    #[Test]
    public function an_empty_list_has_no_sets(): void
    {
        self::assertSame([], CompletedSetsJson::read([]));
    }

    /** Fuera de rango o un lado desconocido no es asunto del lector. */
    #[Test]
    public function values_out_of_range_pass_through(): void
    {
        $dtos = CompletedSetsJson::read([['entry' => -1, 'set' => 99, 'side' => 'arriba', 'exerciseId' => '', 'reps' => 0, 'weightKg' => -3.333]]);

        self::assertSame([-1, 99, 'arriba', '', 0, -3.333], [$dtos[0]->entry(), $dtos[0]->set(), $dtos[0]->side(), $dtos[0]->exerciseId(), $dtos[0]->reps(), $dtos[0]->weightKg()]);
    }

    /** @param array<mixed>|string|int $set */
    #[Test]
    #[DataProvider('setsWithAWrongField')]
    public function a_set_with_a_missing_field_or_a_wrong_type_is_client_input(array|string|int $set, string $field): void
    {
        $ok = ['entry' => 0, 'set' => 0, 'side' => null, 'exerciseId' => self::CURL, 'reps' => 8];

        try {
            CompletedSetsJson::read([$ok, $set]);
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('1', $e->getMessage(), 'dice qué casilla (la segunda, índice 1)');
            self::assertStringContainsString($field, $e->getMessage());
        }
    }

    /** @return array<string, array{array<mixed>|string|int, string}> */
    public static function setsWithAWrongField(): array
    {
        $ok = ['entry' => 0, 'set' => 0, 'side' => null, 'exerciseId' => self::CURL, 'reps' => 8];

        return [
            'sin entry'                  => [array_diff_key($ok, ['entry' => 0]), 'entry'],
            'entry como texto'           => [['entry' => '0'] + $ok, 'entry'],
            'entry en null'              => [['entry' => null] + $ok, 'entry'],
            'sin set'                    => [array_diff_key($ok, ['set' => 0]), 'set'],
            'set con decimales'          => [['set' => 1.0] + $ok, 'set'],
            'set como booleano'          => [['set' => true] + $ok, 'set'],
            'sin exerciseId'             => [array_diff_key($ok, ['exerciseId' => 0]), 'exerciseId'],
            'exerciseId como número'     => [['exerciseId' => 7] + $ok, 'exerciseId'],
            'side como número'           => [['side' => 1] + $ok, 'side'],
            'side como booleano'         => [['side' => false] + $ok, 'side'],
            'side como lista'            => [['side' => ['left']] + $ok, 'side'],
            'reps como texto'            => [['reps' => '10'] + $ok, 'reps'],
            'reps con decimales'         => [['reps' => 10.5] + $ok, 'reps'],
            'reps como booleano'         => [['reps' => true] + $ok, 'reps'],
            'weightKg como texto'        => [['weightKg' => '12.5'] + $ok, 'weightKg'],
            'weightKg como booleano'     => [['weightKg' => true] + $ok, 'weightKg'],
            'weightKg como lista'        => [['weightKg' => [12.5]] + $ok, 'weightKg'],
            'la casilla es un texto'     => ['0-1-L', 'casilla'],
            'la casilla es un número'    => [3, 'casilla'],
            'la casilla es una lista'    => [[0, 1, 'left', self::CURL, 10], 'casilla'],
            'la casilla está vacía'      => [[], 'entry'],
        ];
    }

    #[Test]
    public function its_message_copies_none_of_the_values(): void
    {
        try {
            CompletedSetsJson::read([['entry' => 0, 'set' => 'secreto', 'side' => 'valor', 'exerciseId' => 'otro-valor', 'reps' => 8]]);
            self::fail('Se esperaba InvalidInputException');
        } catch (InvalidInputException $e) {
            self::assertStringContainsString('set', $e->getMessage());
            self::assertStringNotContainsString('side', $e->getMessage(), 'side sí es texto');
            self::assertStringNotContainsString('secreto', $e->getMessage());
            self::assertStringNotContainsString('valor', $e->getMessage());
        }
    }
}
