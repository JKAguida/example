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

/**
 * POST /training/workouts/in-progress/save con `id`, `routineId`, `startedAt`, `version` (entero o null; ausente cuenta
 * como null) y `completedSets`: responde la sesión en curso con su versión nueva en `data.inProgress`. El dueño es el
 * usuario de la petición (lo pone CheckAuthMiddleware), nunca uno del cuerpo.
 */
#[CoversClass(SaveWorkoutInProgressController::class)]
#[CoversClass(WorkoutInProgressJson::class)]
#[CoversClass(WorkoutVersionJson::class)]
#[UsesClass(GetWorkoutInProgressController::class)]
#[UsesClass(DiscardWorkoutInProgressController::class)]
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
final class SaveWorkoutInProgressControllerTest extends WorkoutControllersTestCase
{
    #[Test]
    public function saving_creates_it_and_answers_it_and_getting_it_answers_the_same(): void
    {
        $curl = $this->storeExercise(self::ANA, 'Curl', null, true);
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$curl]);
        $now = self::now();

        $this->runController($this->save(self::ANA, [
            'id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-20 minutes', $now), 'version' => null,
            'completedSets' => [
                ['entry' => 0, 'set' => 0, 'side' => 'right', 'exerciseId' => $curl, 'reps' => 9, 'weightKg' => 12.5],
                ['entry' => 0, 'set' => 0, 'side' => 'left', 'exerciseId' => $curl],
            ],
        ]));

        self::assertSame(200, http_response_code());
        $saved = $this->sentJson();
        self::assertSame('Sesión en curso guardada.', $saved['msg']);
        self::assertSame(['inProgress' => [
            'id' => self::WORKOUT_A,
            'routineId' => $torso,
            'routineName' => 'Torso',
            'startedAt' => $now->modify('-20 minutes')->format('Y-m-d\TH:i:s\Z'),
            'version' => 1,
            'completedSets' => [
                ['entry' => 0, 'set' => 0, 'side' => 'left', 'exerciseId' => $curl, 'reps' => null, 'weightKg' => null],
                ['entry' => 0, 'set' => 0, 'side' => 'right', 'exerciseId' => $curl, 'reps' => 9, 'weightKg' => 12.5],
            ],
        ]], $saved['data']);

        $this->restart();
        $this->runController($this->get(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame($saved['data'], $this->sentJson()['data']);
    }

    #[Test]
    public function the_version_goes_to_the_use_case_and_a_missing_one_counts_as_null(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);
        $now = self::now();
        $body = ['id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-20 minutes', $now), 'completedSets' => []];
        $this->runController($this->save(self::ANA, $body));
        $this->restart();

        $stale = $this->failureOfController($this->save(self::ANA, $body));
        $this->runController($this->save(self::ANA, $body + ['version' => 1]));

        self::assertInstanceOf(WorkoutInProgressConflictException::class, $stale, 'sin version es "nunca la subí"');
        self::assertSame(2, $this->sentJson()['data']['inProgress']['version']);
    }

    #[Test]
    public function saving_requires_its_fields_with_their_types(): void
    {
        $now = self::now();
        $fields = ['id' => self::WORKOUT_A, 'routineId' => 'x', 'startedAt' => self::iso('-20 minutes', $now)];

        $missing = $this->failureOfController($this->save(self::ANA, ['routineId' => 'x', 'completedSets' => []]));
        $noSets = $this->failureOfController($this->save(self::ANA, $fields));
        $notText = $this->failureOfController($this->save(self::ANA, ['id' => 5] + $fields + ['completedSets' => []]));
        $badVersion = $this->failureOfController($this->save(self::ANA, $fields + ['completedSets' => [], 'version' => '1']));
        $badSet = $this->failureOfController($this->save(self::ANA, $fields + ['completedSets' => [['entry' => '0', 'set' => 0, 'exerciseId' => 'x']]]));

        self::assertInstanceOf(IncompletePayloadException::class, $missing);
        self::assertSame(['missingFields' => ['id', 'startedAt']], $missing->context());
        self::assertInstanceOf(IncompletePayloadException::class, $noSets);
        self::assertSame(['missingFields' => ['completedSets']], $noSets->context());
        self::assertInstanceOf(InvalidInputException::class, $notText);
        self::assertInstanceOf(InvalidInputException::class, $badVersion);
        self::assertInstanceOf(InvalidInputException::class, $badSet);
        self::assertSame(0, $this->inProgress->count());
        $this->assertNothingWasSent();
    }

    #[Test]
    public function saving_with_the_routine_of_another_user_goes_up_as_not_found(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);

        $error = $this->failureOfController($this->save(self::BETO, [
            'id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-20 minutes', self::now()), 'completedSets' => [],
        ]));

        self::assertInstanceOf(RoutineNotFoundException::class, $error);
        $this->assertNothingWasSent();
    }
}
