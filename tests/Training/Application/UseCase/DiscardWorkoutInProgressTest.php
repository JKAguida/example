<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\DiscardWorkoutInProgressRequestDTO;
use App\Training\Application\UseCase\DiscardWorkoutInProgress;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\WorkoutInProgress;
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
use App\Training\Domain\ValueObject\WorkoutStart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutInProgressRepository;

/**
 * Descartar la sesión en curso ("Descartar sesión"). Es idempotente, como cerrar sesión: si ya no está, o la guardada
 * es otra, responde lo mismo y no toca nada. Solo borra la del id que dice el dispositivo, para que uno con una copia
 * vieja no se lleve otra sesión que se empezó después.
 */
#[CoversClass(DiscardWorkoutInProgress::class)]
#[UsesClass(DiscardWorkoutInProgressRequestDTO::class)]
#[UsesClass(WorkoutInProgress::class)]
#[UsesClass(WorkoutStart::class)]
#[UsesClass(WorkoutPeriod::class)]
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
final class DiscardWorkoutInProgressTest extends WorkoutUseCaseTestCase
{
    private function discard(string $owner, string $id, ?InMemoryWorkoutInProgressRepository $inProgress = null): void
    {
        (new DiscardWorkoutInProgress($inProgress ?? $this->inProgress, $this->transaction))->execute(new DiscardWorkoutInProgressRequestDTO($owner, $id));
    }

    #[Test]
    public function it_deletes_the_workout_in_progress_of_that_id(): void
    {
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $this->anasRoutine());

        $this->discard(self::ANA, self::WORKOUT_A);

        self::assertNull($this->inProgressOf(self::ANA));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function discarding_again_or_without_one_does_nothing_and_does_not_fail(): void
    {
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $this->anasRoutine());
        $this->discard(self::ANA, self::WORKOUT_A);

        $this->discard(self::ANA, self::WORKOUT_A);
        $this->discard(self::BETO, self::WORKOUT_B);

        self::assertSame(0, $this->inProgress->count());
    }

    /** Un dispositivo con una copia vieja no se lleva la sesión que se empezó después en otro. */
    #[Test]
    public function another_workout_in_progress_of_the_owner_is_not_touched(): void
    {
        $this->storeInProgress(self::WORKOUT_B, self::ANA, $this->anasRoutine());

        $this->discard(self::ANA, self::WORKOUT_A);

        self::assertSame(self::WORKOUT_B, $this->inProgressOf(self::ANA)?->id()->value());
    }

    #[Test]
    public function the_workout_in_progress_of_another_owner_is_not_touched(): void
    {
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $this->anasRoutine());

        $this->discard(self::BETO, self::WORKOUT_A);

        self::assertNotNull($this->inProgressOf(self::ANA));
    }

    #[Test]
    public function a_malformed_id_is_client_input_checked_before_the_transaction(): void
    {
        $thrown = $this->catchFrom(fn() => $this->discard(self::ANA, 'no-es-un-uuid'));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function a_failure_while_deleting_rolls_back_and_is_rethrown(): void
    {
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $this->anasRoutine());
        $failing = new class extends InMemoryWorkoutInProgressRepository {
            public function delete(WorkoutInProgress $workout): void
            {
                throw new RuntimeException('la base se cayó');
            }
        };
        $failing->add($this->inProgressOf(self::ANA) ?? self::fail('falta'));

        $thrown = $this->catchFrom(fn() => $this->discard(self::ANA, self::WORKOUT_A, $failing));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }
}
