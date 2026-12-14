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

/** POST /training/workouts/in-progress/discard con el `id` de la sesión en curso. Idempotente. */
#[CoversClass(DiscardWorkoutInProgressController::class)]
#[UsesClass(GetWorkoutInProgressController::class)]
#[UsesClass(SaveWorkoutInProgressController::class)]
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
final class DiscardWorkoutInProgressControllerTest extends WorkoutControllersTestCase
{
    #[Test]
    public function discarding_deletes_it_and_again_answers_the_same(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);
        $this->runController($this->save(self::ANA, ['id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-20 minutes', self::now()), 'completedSets' => []]));
        $this->restart();

        $this->runController($this->discard(self::ANA, ['id' => self::WORKOUT_A]));
        $first = $this->sentJson();
        $this->restart();
        $this->runController($this->discard(self::ANA, ['id' => self::WORKOUT_A]));

        self::assertSame(200, http_response_code());
        self::assertSame('Sesión en curso descartada.', $first['msg']);
        self::assertSame($first, $this->sentJson());
        self::assertSame(0, $this->inProgress->count());
    }

    #[Test]
    public function discarding_requires_the_id_as_text(): void
    {
        $missing = $this->failureOfController($this->discard(self::ANA, null));
        $notText = $this->failureOfController($this->discard(self::ANA, ['id' => ['x']]));

        self::assertInstanceOf(IncompletePayloadException::class, $missing);
        self::assertInstanceOf(InvalidInputException::class, $notText);
        $this->assertNothingWasSent();
    }
}
