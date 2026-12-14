<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\MarkedSetResponseDTO;
use App\Training\Application\DTO\WorkoutInProgressResponseDTO;
use App\Training\Application\UseCase\GetWorkoutInProgress;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\VideoUrl;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Domain\ValueObject\WorkoutStart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** La sesión en curso de quien pregunta, para continuarla en este dispositivo; null si no tiene ninguna. Solo lee. */
#[CoversClass(GetWorkoutInProgress::class)]
#[UsesClass(WorkoutInProgressResponseDTO::class)]
#[UsesClass(MarkedSetResponseDTO::class)]
#[UsesClass(WorkoutInProgress::class)]
#[UsesClass(WorkoutStart::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(MarkedSet::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Weight::class)]
#[UsesClass(Side::class)]
#[UsesClass(WorkoutId::class)]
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
final class GetWorkoutInProgressTest extends WorkoutUseCaseTestCase
{
    private function useCase(): GetWorkoutInProgress
    {
        return new GetWorkoutInProgress($this->routines, $this->inProgress);
    }

    #[Test]
    public function without_one_it_answers_null(): void
    {
        self::assertNull($this->useCase()->execute(self::ANA));
    }

    #[Test]
    public function it_answers_the_one_of_the_owner_with_its_routine_name_version_and_marks(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);
        $now = self::now();
        $this->inProgress->add(WorkoutInProgress::reconstitute(
            WorkoutId::fromString(self::WORKOUT_A), OwnerId::fromString(self::ANA), RoutineId::fromString($torso),
            WorkoutStart::create(self::iso('-20 minutes', $now), $now),
            [new MarkedSet(0, ExerciseId::fromString($press), new CompletedSet(1, Side::Both, RepCount::create(8), Weight::fromKg(60)))], 4,
        ));

        $result = $this->useCase()->execute(self::ANA);

        self::assertNotNull($result);
        self::assertSame([self::WORKOUT_A, $torso, 'Torso', $now->modify('-20 minutes')->format('Y-m-d\TH:i:s\Z'), 4],
            [$result->id(), $result->routineId(), $result->routineName(), $result->startedAt(), $result->version()]);
        $mark = $result->completedSets()[0];
        self::assertSame([0, 1, null, $press, 8, 60.0], [$mark->entry(), $mark->set(), $mark->side(), $mark->exerciseId(), $mark->reps(), $mark->weightKg()]);
        self::assertSame([], $this->transaction->calls(), 'solo lee');
    }

    #[Test]
    public function the_one_of_another_owner_is_not_answered(): void
    {
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $this->anasRoutine());

        self::assertNull($this->useCase()->execute(self::BETO));
    }

    /** Borrar la rutina se lleva su sesión en curso (clave foránea): si falta, el dato está roto. */
    #[Test]
    public function a_workout_in_progress_whose_routine_is_gone_is_corrupted_data(): void
    {
        $torso = $this->anasRoutine();
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $torso);
        $this->routines->delete($this->routines->findByIdAndOwner(RoutineId::fromString($torso), OwnerId::fromString(self::ANA)) ?? self::fail('falta'));

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(self::ANA));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
    }
}
