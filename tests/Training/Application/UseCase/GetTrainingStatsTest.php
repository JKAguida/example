<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Domain\ValueObject\UserTimeZone;
use App\Training\Application\DTO\GetTrainingStatsRequestDTO;
use App\Training\Application\DTO\TrainingStatsResponseDTO;
use App\Training\Application\UseCase\GetTrainingStats;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutRepository;

/**
 * Las estadísticas de quien pregunta, con todas sus sesiones y las semanas contadas en la zona horaria que manda el
 * navegador. Las reglas del cálculo las prueba TrainingStatsTest con un "ahora" fijo; aquí, lo del caso de uso: la
 * zona se mira antes de cargar nada, solo cuentan las sesiones propias y el "ahora" es el reloj real (con fechas
 * lejos de los límites).
 */
#[CoversClass(GetTrainingStats::class)]
#[CoversClass(GetTrainingStatsRequestDTO::class)]
#[CoversClass(TrainingStatsResponseDTO::class)]
#[UsesClass(TrainingStats::class)]
#[UsesClass(TrainingWeek::class)]
#[UsesClass(UserTimeZone::class)]
#[UsesClass(WeeklyStreak::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(Side::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(UUIDv7::class)]
final class GetTrainingStatsTest extends WorkoutUseCaseTestCase
{
    #[Test]
    public function a_time_zone_that_does_not_exist_is_rejected_before_loading_anything(): void
    {
        $workouts = new class extends InMemoryWorkoutRepository {
            public function allByOwner(OwnerId $ownerId): array
            {
                throw new \LogicException('No debería cargar las sesiones con una zona que no vale');
            }
        };

        $this->expectException(InvalidInputException::class);

        (new GetTrainingStats($workouts))->execute(new GetTrainingStatsRequestDTO(self::ANA, 'Mars/Olympus'));
    }

    #[Test]
    public function only_my_workouts_count(): void
    {
        $this->store(self::ANA, '-10 days', 60);
        $this->store(self::ANA, '-20 days', 30);
        $this->store(self::BETO, '-10 days', 90);

        $stats = $this->statsOf(self::ANA);

        self::assertSame(2, $stats->totalWorkouts());
        self::assertSame(45 * 60, $stats->averageDurationSeconds());
    }

    /** Todo el historial, no las 50 últimas que lista la página de entrenar. */
    #[Test]
    public function every_workout_counts_not_only_the_latest_fifty(): void
    {
        for ($day = 1; $day <= 51; $day++) {
            $this->store(self::ANA, "-$day days", 60);
        }

        self::assertSame(51, $this->statsOf(self::ANA)->totalWorkouts());
    }

    /**
     * Hace 10 días cae siempre en una de las 4 semanas completas anteriores (la pasada o la de antes); hace 8 semanas,
     * nunca. Con otro "ahora" (el de una sesión, o uno fijo) la media no saldría así.
     */
    #[Test]
    public function the_weeks_are_counted_from_the_real_clock(): void
    {
        $this->store(self::ANA, '-10 days', 60);
        $this->store(self::ANA, '-8 weeks', 60);

        $stats = $this->statsOf(self::ANA);

        self::assertSame(0.25, $stats->weeklyAverage());
        self::assertSame(1, $stats->bestStreakWeeks());
    }

    #[Test]
    public function the_answer_carries_the_zone_and_every_figure(): void
    {
        $this->store(self::ANA, '-10 days', 50, [
            WorkoutEntry::create(null, ExerciseName::create('Curl'), true, Sets::create(3), RepRange::create(8, 12), null, [
                new CompletedSet(0, Side::Left, null, null), new CompletedSet(0, Side::Right, null, null),
            ]),
        ]);

        $stats = $this->statsOf(self::ANA, 'America/Mexico_City');

        self::assertSame('America/Mexico_City', $stats->timeZone());
        self::assertSame(1, $stats->totalWorkouts());
        self::assertSame(0, $stats->workoutsThisWeek());
        self::assertSame(50 * 60, $stats->averageDurationSeconds());
        self::assertSame([2, 6], [$stats->setsDone(), $stats->setsPlanned()]);
        self::assertSame(1, $stats->bestStreakWeeks());
        self::assertContains($stats->currentStreakWeeks(), [0, 1]);
    }

    #[Test]
    public function without_workouts_there_is_no_average_duration(): void
    {
        $stats = $this->statsOf(self::ANA);

        self::assertSame(0, $stats->totalWorkouts());
        self::assertNull($stats->averageDurationSeconds());
        self::assertSame([0, 0], [$stats->currentStreakWeeks(), $stats->bestStreakWeeks()]);
    }

    private function statsOf(string $owner, string $zone = 'UTC'): TrainingStatsResponseDTO
    {
        return (new GetTrainingStats($this->workouts))->execute(new GetTrainingStatsRequestDTO($owner, $zone));
    }

    /** @param list<WorkoutEntry> $entries */
    private function store(string $owner, string $ago, int $minutes, array $entries = []): void
    {
        $start = self::now()->modify($ago);
        $this->workouts->save(Workout::reconstitute(
            WorkoutId::generate(), OwnerId::fromString($owner), null, RoutineName::create('Torso'),
            WorkoutPeriod::fromStored($start->format('Y-m-d H:i:s'), $start->modify("+$minutes minutes")->format('Y-m-d H:i:s')),
            $entries,
        ));
    }
}
