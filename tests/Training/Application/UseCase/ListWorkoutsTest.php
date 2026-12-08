<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Application\UseCase\ListWorkouts;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\VideoUrl;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** Las últimas sesiones de quien pregunta, de la más reciente a la más antigua, 50 como mucho. */
#[CoversClass(ListWorkouts::class)]
#[UsesClass(WorkoutResponseDTO::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(Routine::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(UUIDv7::class)]
final class ListWorkoutsTest extends WorkoutUseCaseTestCase
{
    /** Guarda una sesión de esa rutina que empezó el día y la hora dados (formato de la base) y duró una hora. */
    private function storeWorkout(string $routineId, string $owner, string $startedAt): void
    {
        $routine = $this->routines->findByIdAndOwner(RoutineId::fromString($routineId), OwnerId::fromString($owner));
        self::assertNotNull($routine);
        $end = (new \DateTimeImmutable($startedAt))->modify('+1 hour')->format('Y-m-d H:i:s');
        $this->workouts->save(Workout::record(WorkoutId::generate(), $routine, WorkoutPeriod::fromStored($startedAt, $end)));
    }

    #[Test]
    public function it_lists_only_my_workouts_newest_first(): void
    {
        $torso = $this->anasRoutine('Torso');
        $pierna = $this->anasRoutine('Pierna');
        $betos = $this->storeRoutine(self::BETO, 'Torso', [$this->storeExercise(self::BETO, 'Press')]);
        $this->storeWorkout($torso, self::ANA, '2026-12-01 10:00:00');
        $this->storeWorkout($pierna, self::ANA, '2026-12-03 10:00:00');
        $this->storeWorkout($torso, self::ANA, '2026-12-02 10:00:00');
        $this->storeWorkout($betos, self::BETO, '2026-12-04 10:00:00');

        $list = (new ListWorkouts($this->workouts))->execute(self::ANA);

        self::assertSame(
            ['2026-12-03T10:00:00Z Pierna', '2026-12-02T10:00:00Z Torso', '2026-12-01T10:00:00Z Torso'],
            array_map(static fn(WorkoutResponseDTO $w) => $w->startedAt() . ' ' . $w->routineName(), $list),
        );
        self::assertSame([$pierna, $torso, $torso], array_map(static fn(WorkoutResponseDTO $w) => $w->routineId(), $list));
        self::assertSame(3600, $list[0]->durationSeconds());
        self::assertSame('2026-12-03T11:00:00Z', $list[0]->endedAt());
    }

    #[Test]
    public function it_returns_the_latest_fifty_at_most(): void
    {
        $torso = $this->anasRoutine();
        $first = new \DateTimeImmutable('2026-10-01 08:00:00');
        for ($day = 0; $day < 51; $day++) {
            $this->storeWorkout($torso, self::ANA, $first->modify("+$day days")->format('Y-m-d H:i:s'));
        }

        $list = (new ListWorkouts($this->workouts))->execute(self::ANA);

        self::assertCount(ListWorkouts::LIMIT, $list);
        self::assertSame(50, ListWorkouts::LIMIT);
        self::assertSame('2026-11-20T08:00:00Z', $list[0]->startedAt());
        // La primera (1 de octubre) es la que se queda fuera.
        self::assertSame('2026-10-02T08:00:00Z', $list[49]->startedAt());
    }

    #[Test]
    public function without_workouts_the_list_is_empty(): void
    {
        self::assertSame([], (new ListWorkouts($this->workouts))->execute(self::ANA));
    }

    #[Test]
    public function a_workout_whose_routine_was_deleted_keeps_its_name_without_routine(): void
    {
        $period = WorkoutPeriod::fromStored('2026-12-01 10:00:00', '2026-12-01 10:45:00');
        $this->workouts->save(Workout::reconstitute(WorkoutId::generate(), OwnerId::fromString(self::ANA), null, RoutineName::fromString('Vieja'), $period));

        $list = (new ListWorkouts($this->workouts))->execute(self::ANA);

        self::assertCount(1, $list);
        self::assertNull($list[0]->routineId());
        self::assertSame('Vieja', $list[0]->routineName());
        self::assertSame(45 * 60, $list[0]->durationSeconds());
    }
}
