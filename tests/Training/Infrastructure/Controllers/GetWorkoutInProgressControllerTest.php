<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\CompletedSetRequestDTO;
use App\Training\Application\DTO\DiscardWorkoutInProgressRequestDTO;
use App\Training\Application\DTO\MarkedSetResponseDTO;
use App\Training\Application\DTO\SaveWorkoutInProgressRequestDTO;
use App\Training\Application\DTO\WorkoutInProgressResponseDTO;
use App\Training\Application\Service\MarkedSetsFromRequest;
use App\Training\Application\UseCase\DiscardWorkoutInProgress;
use App\Training\Application\UseCase\GetWorkoutInProgress;
use App\Training\Application\UseCase\SaveWorkoutInProgress;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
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
use App\Training\Infrastructure\Controllers\CompletedSetsJson;
use App\Training\Infrastructure\Controllers\DiscardWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\GetWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\SaveWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\WorkoutInProgressJson;
use App\Training\Infrastructure\Controllers\WorkoutVersionJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** GET /training/workouts/in-progress: `data.inProgress`, la sesión en curso del usuario de la petición o null. */
#[CoversClass(GetWorkoutInProgressController::class)]
#[UsesClass(SaveWorkoutInProgressController::class)]
#[UsesClass(DiscardWorkoutInProgressController::class)]
#[UsesClass(WorkoutInProgressJson::class)]
#[UsesClass(WorkoutVersionJson::class)]
#[UsesClass(GetWorkoutInProgress::class)]
#[UsesClass(SaveWorkoutInProgress::class)]
#[UsesClass(DiscardWorkoutInProgress::class)]
#[UsesClass(SaveWorkoutInProgressRequestDTO::class)]
#[UsesClass(DiscardWorkoutInProgressRequestDTO::class)]
#[UsesClass(WorkoutInProgressResponseDTO::class)]
#[UsesClass(MarkedSetResponseDTO::class)]
#[UsesClass(CompletedSetRequestDTO::class)]
#[UsesClass(CompletedSetsJson::class)]
#[UsesClass(MarkedSetsFromRequest::class)]
#[UsesClass(WorkoutInProgress::class)]
#[UsesClass(WorkoutStart::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(MarkedSet::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Weight::class)]
#[UsesClass(Side::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(InvalidInputException::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(RoutineNotFoundException::class)]
#[UsesClass(WorkoutInProgressConflictException::class)]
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
final class GetWorkoutInProgressControllerTest extends WorkoutControllersTestCase
{
    #[Test]
    public function it_answers_the_workout_in_progress_of_the_user_as_saved(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);
        $now = self::now();
        $this->runController($this->save(self::ANA, [
            'id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-20 minutes', $now), 'version' => null,
            'completedSets' => [['entry' => 0, 'set' => 1, 'side' => null, 'exerciseId' => $press, 'reps' => 8, 'weightKg' => 62.5]],
        ]));
        $this->restart();

        $this->runController($this->get(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame('Se ha recuperado la sesión en curso.', $this->sentJson()['msg']);
        self::assertSame(['inProgress' => [
            'id' => self::WORKOUT_A,
            'routineId' => $torso,
            'routineName' => 'Torso',
            'startedAt' => $now->modify('-20 minutes')->format('Y-m-d\TH:i:s\Z'),
            'version' => 1,
            'completedSets' => [['entry' => 0, 'set' => 1, 'side' => null, 'exerciseId' => $press, 'reps' => 8, 'weightKg' => 62.5]],
        ]], $this->sentJson()['data']);
    }

    #[Test]
    public function without_one_getting_it_answers_null(): void
    {
        $this->runController($this->get(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame(['inProgress' => null], $this->sentJson()['data']);
        self::assertSame('No tienes ninguna sesión en curso.', $this->sentJson()['msg']);
    }

    #[Test]
    public function the_owner_is_the_user_of_the_request(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);
        $now = self::now();
        $this->runController($this->save(self::ANA, ['id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-20 minutes', $now), 'completedSets' => []]));
        $this->restart();

        $this->runController($this->get(self::BETO));
        self::assertSame(['inProgress' => null], $this->sentJson()['data']);

        $this->restart();
        $this->runController($this->discard(self::BETO, ['id' => self::WORKOUT_A]));
        self::assertSame(1, $this->inProgress->count(), 'Beto no descarta la de Ana');
    }
}
