<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Domain\ValueObject\UserTimeZone;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\TrainingStats;
use App\Training\Domain\ValueObject\TrainingWeek;
use App\Training\Domain\ValueObject\WeeklyStreak;
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * El resumen de las sesiones de una persona: cuántas lleva, cuántas esta semana, la media semanal de las 4 últimas
 * semanas completas, la duración media, las series hechas frente a las planeadas y la racha. Las semanas van de
 * lunes a domingo en su zona horaria.
 *
 * El "ahora" es fijo: el miércoles 9 de diciembre de 2026 a las 12:00 UTC. La semana en curso empezó el lunes 7.
 */
#[CoversClass(TrainingStats::class)]
#[UsesClass(TrainingWeek::class)]
#[UsesClass(UserTimeZone::class)]
#[UsesClass(WeeklyStreak::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(Side::class)]
#[UsesClass(UUIDv7::class)]
final class TrainingStatsTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    #[Test]
    public function without_workouts_everything_is_zero_and_there_is_no_average_duration(): void
    {
        $stats = self::stats([]);

        self::assertSame(0, $stats->totalWorkouts());
        self::assertSame(0, $stats->workoutsThisWeek());
        self::assertSame(0.0, $stats->weeklyAverage());
        self::assertNull($stats->averageDurationSeconds());
        self::assertSame([0, 0], [$stats->setsDone(), $stats->setsPlanned()]);
        self::assertSame([0, 0], [$stats->streak()->current(), $stats->streak()->best()]);
    }

    #[Test]
    public function this_week_starts_on_monday_at_midnight(): void
    {
        $stats = self::stats([
            self::workout('2026-12-06 23:59:00', '2026-12-07 00:30:00'),
            self::workout('2026-12-07 00:00:00', '2026-12-07 01:00:00'),
            self::workout('2026-12-09 11:00:00', '2026-12-09 11:45:00'),
        ]);

        self::assertSame(3, $stats->totalWorkouts());
        self::assertSame(2, $stats->workoutsThisWeek());
    }

    /**
     * Una sesión puede terminar hasta 5 minutos en el futuro (relojes desajustados): el domingo a las 23:58 del
     * servidor, una que empezó el lunes a las 00:01 del navegador ya es de la semana siguiente. Cuenta como de esta,
     * como en la racha.
     */
    #[Test]
    public function a_workout_that_already_falls_in_next_week_counts_in_this_one(): void
    {
        $stats = self::stats([self::workout('2026-12-14 00:01:00', '2026-12-14 00:02:00')], 'UTC', '2026-12-13 23:58:00');

        self::assertSame(1, $stats->workoutsThisWeek());
        self::assertSame(1, $stats->streak()->current());
        self::assertSame(0.0, $stats->weeklyAverage());
    }

    /** Una sesión que empieza el domingo a las 23:30 en Ciudad de México ya es lunes en UTC. */
    #[Test]
    public function the_weeks_are_counted_in_the_users_time_zone(): void
    {
        $sundayNightInMexico = [self::workout('2026-12-07 05:30:00', '2026-12-07 06:30:00')];

        self::assertSame(1, self::stats($sundayNightInMexico, 'UTC')->workoutsThisWeek());
        self::assertSame(0, self::stats($sundayNightInMexico, 'America/Mexico_City')->workoutsThisWeek());
    }

    /** Las 4 semanas completas antes de esta: del lunes 9 de noviembre al domingo 6 de diciembre. */
    #[Test]
    public function the_weekly_average_is_over_the_last_four_complete_weeks(): void
    {
        $stats = self::stats([
            self::workout('2026-11-08 23:00:00', '2026-11-08 23:50:00'), // domingo de la quinta semana: fuera
            self::workout('2026-11-09 00:30:00', '2026-11-09 01:30:00'),
            self::workout('2026-11-15 10:00:00', '2026-11-15 11:00:00'),
            self::workout('2026-11-20 10:00:00', '2026-11-20 11:00:00'),
            self::workout('2026-11-25 10:00:00', '2026-11-25 11:00:00'),
            self::workout('2026-11-30 10:00:00', '2026-11-30 11:00:00'),
            self::workout('2026-12-02 10:00:00', '2026-12-02 11:00:00'),
            self::workout('2026-12-06 23:00:00', '2026-12-06 23:50:00'),
            self::workout('2026-12-07 10:00:00', '2026-12-07 11:00:00'), // esta semana: fuera
        ]);

        self::assertSame(1.75, $stats->weeklyAverage());
    }

    #[Test]
    public function the_average_duration_is_rounded_to_the_second(): void
    {
        $stats = self::stats([
            self::workout('2026-12-01 10:00:00', '2026-12-01 11:00:00'),
            self::workout('2026-12-02 10:00:00', '2026-12-02 11:00:01'),
        ]);

        self::assertSame(3601, $stats->averageDurationSeconds());
    }

    /** Las sesiones de antes de guardar las series (sin entradas) no cuentan ni en las hechas ni en las planeadas. */
    #[Test]
    public function the_sets_done_are_counted_against_the_planned_ones_by_side(): void
    {
        $stats = self::stats([
            self::workout('2026-12-01 10:00:00', '2026-12-01 11:00:00', [
                self::entry(true, 4, [[0, Side::Left], [0, Side::Right], [1, Side::Left]]),
                self::entry(false, 3, [[0, Side::Both], [2, Side::Both]]),
            ]),
            self::workout('2026-12-02 10:00:00', '2026-12-02 11:00:00'),
        ]);

        self::assertSame(5, $stats->setsDone());
        self::assertSame(11, $stats->setsPlanned());
    }

    #[Test]
    public function the_streak_counts_weeks_with_workouts_up_to_now(): void
    {
        $stats = self::stats([
            self::workout('2026-10-27 10:00:00', '2026-10-27 11:00:00'),
            self::workout('2026-11-03 10:00:00', '2026-11-03 11:00:00'),
            self::workout('2026-11-12 10:00:00', '2026-11-12 11:00:00'),
            self::workout('2026-11-26 10:00:00', '2026-11-26 11:00:00'),
            self::workout('2026-11-29 10:00:00', '2026-11-29 11:00:00'),
            self::workout('2026-12-04 10:00:00', '2026-12-04 11:00:00'),
        ]);

        // Esta semana todavía no hay sesión: la racha llega hasta la pasada (23 y 30 de noviembre).
        self::assertSame(2, $stats->streak()->current());
        // La mejor: las semanas del 26 de octubre, 2 de noviembre y 9 de noviembre.
        self::assertSame(3, $stats->streak()->best());
    }

    /** @param list<Workout> $workouts */
    private static function stats(array $workouts, string $zone = 'UTC', string $now = '2026-12-09 12:00:00'): TrainingStats
    {
        return TrainingStats::of($workouts, UserTimeZone::create($zone), new DateTimeImmutable($now, new DateTimeZone('UTC')));
    }

    /** @param list<WorkoutEntry> $entries */
    private static function workout(string $start, string $end, array $entries = []): Workout
    {
        return Workout::reconstitute(
            WorkoutId::generate(), OwnerId::fromString(self::ANA), null, RoutineName::create('Torso'),
            WorkoutPeriod::fromStored($start, $end), $entries,
        );
    }

    /** @param list<array{int, Side}> $done */
    private static function entry(bool $unilateral, int $sets, array $done): WorkoutEntry
    {
        return WorkoutEntry::create(
            null, ExerciseName::create('Curl'), $unilateral, Sets::create($sets), RepRange::create(8, 12), null,
            array_map(static fn(array $s) => new CompletedSet($s[0], $s[1], null, null), $done),
        );
    }
}
