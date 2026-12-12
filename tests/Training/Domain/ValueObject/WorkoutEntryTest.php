<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Una entrada de una sesión: la copia de la entrada de la rutina tal como era ese día (ejercicio, si era
 * unilateral, lo planeado) y las series que se marcaron, con sus repeticiones y su peso si se escribieron.
 *
 * Reglas de las series marcadas: la serie existe (de 0 a las planeadas menos una), el lado cuadra con el ejercicio
 * (izquierdo o derecho si es unilateral, ninguno si no) y ninguna se marca dos veces. Salen ordenadas por serie y,
 * en cada serie, la izquierda antes que la derecha.
 */
#[CoversClass(WorkoutEntry::class)]
#[CoversClass(CompletedSet::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Weight::class)]
#[UsesClass(Side::class)]
#[UsesClass(UUIDv7::class)]
final class WorkoutEntryTest extends TestCase
{
    private const CURL = '019aff3e-7c3d-7e4f-8a51-000000000003';

    /** @param list<CompletedSet> $sets */
    private static function entry(bool $unilateral, array $sets, int $planned = 3): WorkoutEntry
    {
        return WorkoutEntry::create(
            ExerciseId::fromString(self::CURL), ExerciseName::create('Curl'), $unilateral,
            Sets::create($planned), RepRange::create(8, 12), Weight::fromKg(12.5), $sets,
        );
    }

    private static function set(int $index, Side $side = Side::Both, ?int $reps = null, int|float|null $kg = null): CompletedSet
    {
        return new CompletedSet($index, $side, $reps === null ? null : RepCount::create($reps), $kg === null ? null : Weight::fromKg($kg));
    }

    /** @return list<string> "serie lado reps peso" de cada serie marcada (el peso en centésimas), en el orden en que salen */
    private static function describe(WorkoutEntry $entry): array
    {
        return array_map(
            static fn(CompletedSet $s) => $s->setIndex() . ' ' . $s->side()->value . ' ' . ($s->reps()?->value() ?? '-') . ' ' . ($s->weight()?->hundredths() ?? '-'),
            $entry->completedSets(),
        );
    }

    #[Test]
    public function an_entry_keeps_the_copy_of_the_routine_entry(): void
    {
        $entry = self::entry(true, []);

        self::assertSame(self::CURL, $entry->exerciseId()?->value());
        self::assertSame('Curl', $entry->exerciseName()->value());
        self::assertTrue($entry->isUnilateral());
        self::assertSame(3, $entry->sets()->value());
        self::assertSame([8, 12], [$entry->reps()->min(), $entry->reps()->max()]);
        self::assertSame(1250, $entry->weight()?->hundredths());
        self::assertSame([], $entry->completedSets());
    }

    #[Test]
    public function a_stored_entry_may_have_lost_its_exercise_and_weight(): void
    {
        $entry = WorkoutEntry::fromStored(null, ExerciseName::fromString('Curl'), false, Sets::fromStored(3), RepRange::fromStored(8, 12), null, []);

        self::assertNull($entry->exerciseId());
        self::assertNull($entry->weight());
        self::assertFalse($entry->isUnilateral());
    }

    #[Test]
    public function the_completed_sets_come_out_by_set_and_left_before_right(): void
    {
        $entry = self::entry(true, [
            self::set(2, Side::Right, 8, 15), self::set(0, Side::Right, 10, 12.5), self::set(2, Side::Left, null, 14), self::set(0, Side::Left, 12),
        ]);

        // Cada serie conserva sus repeticiones y su peso al ordenarse.
        self::assertSame(['0 left 12 -', '0 right 10 1250', '2 left - 1400', '2 right 8 1500'], self::describe($entry));
    }

    #[Test]
    public function a_bilateral_entry_keeps_its_sets_without_side(): void
    {
        $entry = self::entry(false, [self::set(1, Side::Both, 9, 60), self::set(0)]);

        self::assertSame(['0 both - -', '1 both 9 6000'], self::describe($entry));
    }

    #[Test]
    public function the_last_planned_set_exists(): void
    {
        self::assertSame(['2 both - -'], self::describe(self::entry(false, [self::set(2)], 3)));
    }

    #[Test]
    #[DataProvider('wrongSets')]
    public function a_set_that_does_not_fit_the_entry_is_client_input(bool $unilateral, CompletedSet ...$sets): void
    {
        $this->expectException(InvalidInputException::class);

        self::entry($unilateral, array_values($sets), 3);
    }

    /** @return array<string, list<mixed>> */
    public static function wrongSets(): array
    {
        return [
            'una serie más de las planeadas'     => [false, self::set(3)],
            'una serie negativa'                 => [false, self::set(-1)],
            'un lado en un bilateral'            => [false, self::set(0, Side::Left)],
            'sin lado en un unilateral'          => [true, self::set(0, Side::Both)],
            'la misma serie dos veces'           => [false, self::set(1, Side::Both, 8), self::set(1, Side::Both, 9)],
            'el mismo lado de una serie dos veces' => [true, self::set(1, Side::Left), self::set(1, Side::Left, 9)],
        ];
    }

    /** Lo que se cuenta en "14/16 series": cada lado de un unilateral es una casilla. */
    #[Test]
    public function the_planned_sets_count_each_side_of_a_unilateral_entry(): void
    {
        self::assertSame(3, self::entry(false, [], 3)->plannedSets());
        self::assertSame(8, self::entry(true, [], 4)->plannedSets());
    }

    #[Test]
    public function a_stored_entry_that_breaks_the_rules_is_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        WorkoutEntry::fromStored(null, ExerciseName::fromString('Curl'), false, Sets::fromStored(3), RepRange::fromStored(8, 12), null, [self::set(0, Side::Left)]);
    }
}
