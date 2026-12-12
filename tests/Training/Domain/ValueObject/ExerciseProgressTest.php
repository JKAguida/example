<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseProgress;
use App\Training\Domain\ValueObject\ExerciseProgressGroup;
use App\Training\Domain\ValueObject\ExerciseProgressPoint;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * El progreso de cada ejercicio: un punto por sesión en la que se marcó al menos una serie suya, con las series
 * hechas, las repeticiones, el peso máximo y el volumen (repeticiones × kg). Los ejercicios se agrupan por id; los
 * borrados (entradas sin id), por el nombre que tenían.
 *
 * Las sesiones se pasan como las da el repositorio: la más reciente primero.
 */
#[CoversClass(ExerciseProgress::class)]
#[CoversClass(ExerciseProgressGroup::class)]
#[CoversClass(ExerciseProgressPoint::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Side::class)]
#[UsesClass(Weight::class)]
#[UsesClass(UUIDv7::class)]
final class ExerciseProgressTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const CURL = '019aff3e-7c3d-7e4f-8a51-0000000000e1';
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-0000000000e2';
    private const W1 = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    private const W2 = '019aff3e-7c3d-7e4f-8a51-0000000000c2';
    private const W3 = '019aff3e-7c3d-7e4f-8a51-0000000000c3';

    #[Test]
    public function without_workouts_there_is_no_exercise(): void
    {
        self::assertSame([], ExerciseProgress::of([])->groups());
    }

    #[Test]
    public function each_exercise_gets_one_point_per_workout_from_the_oldest_to_the_newest(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W2, '2026-12-03 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 10, 15]])]),
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 8, 12.5]])]),
        ]);

        self::assertSame([
            [self::CURL, 'Curl', false, [
                [self::W1, '2026-12-01 10:00:00', 1, 8, 1250, 10000],
                [self::W2, '2026-12-03 10:00:00', 1, 10, 1500, 15000],
            ]],
        ], self::flat($progress));
    }

    /** El nombre y si es unilateral salen de la sesión más reciente: el ejercicio se renombró y cambió de tipo. */
    #[Test]
    public function an_exercise_keeps_one_group_with_the_name_it_had_in_its_latest_workout(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W2, '2026-12-03 10:00:00', [self::entry(self::CURL, 'Curl martillo', true, [[0, Side::Left, 10, null]])]),
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 8, null]])]),
        ]);

        $groups = self::flat($progress);
        self::assertCount(1, $groups);
        self::assertSame([self::CURL, 'Curl martillo', true], array_slice($groups[0], 0, 3));
        self::assertCount(2, $groups[0][3]);
    }

    /**
     * El nombre es el de la última sesión en la que se marcó alguna serie: una sesión posterior en la que el
     * ejercicio estaba en la rutina pero no se hizo no da punto, y tampoco nombre.
     */
    #[Test]
    public function a_workout_where_the_exercise_was_not_done_does_not_rename_it(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W2, '2026-12-03 10:00:00', [self::entry(self::CURL, 'Curl martillo', true, [])]),
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 8, null]])]),
        ]);

        self::assertSame([[self::CURL, 'Curl', false, [[self::W1, '2026-12-01 10:00:00', 1, 8, null, null]]]], self::flat($progress));
    }

    /**
     * Un ejercicio borrado deja sus entradas sin id: se agrupan por el nombre copiado. Nunca se mezclan con el
     * ejercicio que tiene id, aunque se llame igual (se borró "Curl" y se creó otro "Curl"), que va antes.
     */
    #[Test]
    public function deleted_exercises_are_grouped_by_name_and_never_mixed_with_one_that_has_an_id(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W3, '2026-12-05 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 12, null]])]),
            self::workout(self::W2, '2026-12-03 10:00:00', [self::entry(null, 'Curl', false, [[0, null, 10, null]])]),
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(null, 'Curl', false, [[0, null, 8, null]])]),
        ]);

        self::assertSame([
            [self::CURL, 'Curl', false, [[self::W3, '2026-12-05 10:00:00', 1, 12, null, null]]],
            [null, 'Curl', false, [
                [self::W1, '2026-12-01 10:00:00', 1, 8, null, null],
                [self::W2, '2026-12-03 10:00:00', 1, 10, null, null],
            ]],
        ], self::flat($progress));
    }

    /** Dos ejercicios borrados con nombres distintos son dos grupos. */
    #[Test]
    public function deleted_exercises_with_different_names_are_different_groups(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [
                self::entry(null, 'Curl', false, [[0, null, 8, null]]),
                self::entry(null, 'Remo', false, [[0, null, 9, null]]),
            ]),
        ]);

        self::assertSame([
            [null, 'Curl', false, [[self::W1, '2026-12-01 10:00:00', 1, 8, null, null]]],
            [null, 'Remo', false, [[self::W1, '2026-12-01 10:00:00', 1, 9, null, null]]],
        ], self::flat($progress));
    }

    /** El mismo ejercicio dos veces en la rutina de una sesión: sus entradas se suman en un solo punto. */
    #[Test]
    public function an_exercise_repeated_in_a_workout_gives_a_single_point(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [
                self::entry(self::CURL, 'Curl', false, [[0, null, 10, 10], [1, null, 8, 12.5]]),
                self::entry(self::PRESS, 'Press', false, [[0, null, 5, 60]]),
                self::entry(self::CURL, 'Curl', false, [[0, null, 6, 15]]),
            ]),
        ]);

        self::assertSame([
            [self::CURL, 'Curl', false, [[self::W1, '2026-12-01 10:00:00', 3, 24, 1500, 10 * 1000 + 8 * 1250 + 6 * 1500]]],
            [self::PRESS, 'Press', false, [[self::W1, '2026-12-01 10:00:00', 1, 5, 6000, 30000]]],
        ], self::flat($progress));
    }

    #[Test]
    public function each_side_of_a_unilateral_exercise_counts_as_a_set(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [
                self::entry(self::CURL, 'Curl', true, [[0, Side::Left, 10, 12.5], [0, Side::Right, 9, 12.5], [1, Side::Left, 8, 12.5]]),
            ]),
        ]);

        self::assertSame([[self::CURL, 'Curl', true, [[self::W1, '2026-12-01 10:00:00', 3, 27, 1250, 27 * 1250]]]], self::flat($progress));
    }

    /** Sin peso (peso corporal o sin anotar): no hay peso máximo ni volumen, pero las repeticiones sí cuentan. */
    #[Test]
    public function without_weights_there_is_no_max_weight_nor_volume_but_the_reps_count(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Dominadas', false, [[0, null, 10, null], [1, null, 8, null]])]),
        ]);

        self::assertSame([[self::CURL, 'Dominadas', false, [[self::W1, '2026-12-01 10:00:00', 2, 18, null, null]]]], self::flat($progress));
    }

    /**
     * Una serie sin repeticiones suma 0 repeticiones y no entra en el volumen, pero su peso sí cuenta para el máximo;
     * una sin peso suma sus repeticiones y tampoco entra en el volumen.
     */
    #[Test]
    public function the_volume_only_uses_the_sets_that_have_reps_and_weight(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 10, 12.5], [1, null, null, 20], [2, null, 7, null]])]),
        ]);

        self::assertSame([[self::CURL, 'Curl', false, [[self::W1, '2026-12-01 10:00:00', 3, 17, 2000, 1250 * 10]]]], self::flat($progress));
    }

    /** Ninguna serie tiene a la vez repeticiones y peso: hay peso máximo, pero no volumen. */
    #[Test]
    public function without_any_set_with_reps_and_weight_there_is_no_volume(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, null, 20], [1, null, 7, null]])]),
        ]);

        self::assertSame([[self::CURL, 'Curl', false, [[self::W1, '2026-12-01 10:00:00', 2, 7, 2000, null]]]], self::flat($progress));
    }

    /** En centésimas, sin coma flotante: 3 series de 10 × 0,1 kg son 3 kg justos, no 3,0000000000000004. */
    #[Test]
    public function the_volume_is_exact_with_decimal_weights(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 10, 0.1], [1, null, 10, 0.1], [2, null, 10, 0.1]])]),
            self::workout(self::W2, '2026-12-02 10:00:00', [self::entry(self::PRESS, 'Press', false, [[0, null, 10, 12.5]])]),
        ]);

        $points = $progress->groups();
        self::assertSame(300, $points[0]->points()[0]->volumeHundredths());
        self::assertSame(12500, $points[1]->points()[0]->volumeHundredths());
    }

    /**
     * Las sesiones de antes de guardar las series (sin entradas) no aportan nada; una entrada sin series marcadas
     * tampoco, y un ejercicio sin ningún punto no sale.
     */
    #[Test]
    public function workouts_without_entries_and_exercises_without_marked_sets_give_no_point(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W3, '2026-12-05 10:00:00', []),
            self::workout(self::W2, '2026-12-03 10:00:00', [self::entry(self::CURL, 'Curl', false, []), self::entry(self::PRESS, 'Press', false, [[0, null, 5, null]])]),
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(null, 'Remo', false, [])]),
        ]);

        self::assertSame([[self::PRESS, 'Press', false, [[self::W2, '2026-12-03 10:00:00', 1, 5, null, null]]]], self::flat($progress));
    }

    /** Por nombre sin distinguir mayúsculas: "banco" va antes que "Curl", que va antes que "press". */
    #[Test]
    public function the_exercises_are_ordered_by_name_ignoring_case(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [
                self::entry(self::PRESS, 'press', false, [[0, null, 5, null]]),
                self::entry(null, 'banco', false, [[0, null, 5, null]]),
                self::entry(self::CURL, 'Curl', false, [[0, null, 5, null]]),
            ]),
        ]);

        self::assertSame(['banco', 'Curl', 'press'], array_map(static fn(array $g) => $g[1], self::flat($progress)));
    }

    /** Los que tienen id van antes que los borrados también con mayúsculas distintas ("curl" borrado, "Curl" vivo). */
    #[Test]
    public function with_the_same_name_ignoring_case_the_exercise_with_an_id_goes_first(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [
                self::entry(null, 'curl', false, [[0, null, 5, null]]),
                self::entry(self::CURL, 'Curl', false, [[0, null, 5, null]]),
            ]),
        ]);

        self::assertSame([[self::CURL, 'Curl'], [null, 'curl']], array_map(static fn(array $g) => [$g[0], $g[1]], self::flat($progress)));
    }

    /**
     * Un ejercicio borrado que se llamaba como el id de otro ejercicio (un nombre raro, pero válido) sigue siendo
     * su propio grupo: el grupo por nombre y el grupo por id no comparten clave.
     */
    #[Test]
    public function a_deleted_exercise_named_like_the_id_of_another_one_is_not_mixed_with_it(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [
                self::entry(self::CURL, 'Curl', false, [[0, null, 8, null]]),
                self::entry(null, self::CURL, false, [[0, null, 9, null]]),
            ]),
        ]);

        self::assertSame([
            [null, self::CURL, false, [[self::W1, '2026-12-01 10:00:00', 1, 9, null, null]]],
            [self::CURL, 'Curl', false, [[self::W1, '2026-12-01 10:00:00', 1, 8, null, null]]],
        ], self::flat($progress));
    }

    /**
     * Dos borrados que solo se distinguen por las mayúsculas son dos grupos (se agrupan por el nombre exacto) y su
     * orden no depende de cuál salió antes: decide el nombre exacto ("Curl" antes que "curl", como en UTF-8).
     */
    #[Test]
    public function the_order_is_fixed_when_the_names_only_differ_in_case(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W2, '2026-12-03 10:00:00', [self::entry(null, 'Curl', false, [[0, null, 9, null]])]),
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(null, 'curl', false, [[0, null, 8, null]])]),
        ]);

        self::assertSame(['Curl', 'curl'], array_map(static fn(array $g) => $g[1], self::flat($progress)));
    }

    /** Dos sesiones que empiezan a la vez: primero la de id menor (UUIDv7 crece con el tiempo: la que se guardó antes). */
    #[Test]
    public function points_that_start_at_the_same_time_are_ordered_by_workout_id(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W2, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 9, null]])]),
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 8, null]])]),
        ]);

        self::assertSame([self::W1, self::W2], array_map(static fn(array $p) => $p[0], self::flat($progress)[0][3]));
    }

    /**
     * Las sesiones pueden llegar en cualquier orden: el nombre sale de la más reciente, no de la última de la lista.
     */
    #[Test]
    public function the_workouts_may_come_in_any_order(): void
    {
        $progress = ExerciseProgress::of([
            self::workout(self::W1, '2026-12-01 10:00:00', [self::entry(self::CURL, 'Curl', false, [[0, null, 8, null]])]),
            self::workout(self::W3, '2026-12-05 10:00:00', [self::entry(self::CURL, 'Curl martillo', false, [[0, null, 10, null]])]),
            self::workout(self::W2, '2026-12-03 10:00:00', [self::entry(self::CURL, 'Curl EZ', false, [[0, null, 9, null]])]),
        ]);

        $groups = self::flat($progress);
        self::assertSame('Curl martillo', $groups[0][1]);
        self::assertSame([self::W1, self::W2, self::W3], array_map(static fn(array $p) => $p[0], $groups[0][3]));
    }

    /**
     * Los grupos en arrays planos para comparar de una vez: id, nombre, unilateral y, por punto, sesión, inicio,
     * series, repeticiones, peso máximo y volumen (los dos en centésimas).
     *
     * @return list<array{?string, string, bool, list<array{string, string, int, int, ?int, ?int}>}>
     */
    private static function flat(ExerciseProgress $progress): array
    {
        return array_map(static fn(ExerciseProgressGroup $g) => [
            $g->exerciseId()?->value(),
            $g->name()->value(),
            $g->isUnilateral(),
            array_map(static fn(ExerciseProgressPoint $p) => [
                $p->workoutId()->value(),
                $p->startedAt()->format('Y-m-d H:i:s'),
                $p->setsDone(),
                $p->totalReps(),
                $p->maxWeight()?->hundredths(),
                $p->volumeHundredths(),
            ], $g->points()),
        ], $progress->groups());
    }

    /** @param list<WorkoutEntry> $entries */
    private static function workout(string $id, string $start, array $entries): Workout
    {
        $end = (new \DateTimeImmutable($start))->modify('+1 hour')->format('Y-m-d H:i:s');

        return Workout::reconstitute(
            WorkoutId::fromString($id), OwnerId::fromString(self::ANA), null, RoutineName::create('Torso'),
            WorkoutPeriod::fromStored($start, $end), $entries,
        );
    }

    /**
     * Una entrada con 4 series planeadas y las marcadas: serie, lado (null en un bilateral), repeticiones y kg.
     *
     * @param list<array{int, ?Side, ?int, int|float|null}> $done
     */
    private static function entry(?string $exerciseId, string $name, bool $unilateral, array $done): WorkoutEntry
    {
        return WorkoutEntry::create(
            $exerciseId === null ? null : ExerciseId::fromString($exerciseId), ExerciseName::create($name), $unilateral,
            Sets::create(4), RepRange::create(8, 12), null,
            array_map(static fn(array $s) => new CompletedSet(
                $s[0], $s[1] ?? Side::Both, $s[2] === null ? null : RepCount::create($s[2]), $s[3] === null ? null : Weight::fromKg($s[3]),
            ), $done),
        );
    }
}
