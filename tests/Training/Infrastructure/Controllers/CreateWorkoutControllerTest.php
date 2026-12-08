<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Exception\IncompletePayloadException;
use App\Shared\Infrastructure\Http\PayloadValidator;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\RecordWorkoutRequestDTO;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Application\UseCase\RecordWorkout;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Exception\RoutineNotFoundException;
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
use App\Training\Infrastructure\Controllers\CreateWorkoutController;
use App\Training\Infrastructure\Controllers\WorkoutJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** POST /training/workouts/create con `routineId`, `startedAt` y `endedAt` (ISO 8601 UTC) en el cuerpo. */
#[CoversClass(CreateWorkoutController::class)]
#[CoversClass(WorkoutJson::class)]
#[UsesClass(RecordWorkout::class)]
#[UsesClass(RecordWorkoutRequestDTO::class)]
#[UsesClass(WorkoutResponseDTO::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(PayloadValidator::class)]
#[UsesClass(IncompletePayloadException::class)]
#[UsesClass(RoutineNotFoundException::class)]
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
final class CreateWorkoutControllerTest extends WorkoutControllersTestCase
{
    #[Test]
    public function it_records_the_workout_of_the_session_user_and_answers_201_with_it(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);
        $now = self::now();

        $this->runController($this->controllerFor(self::ANA, [
            'routineId' => $torso, 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now),
        ]));

        self::assertSame(201, http_response_code());
        $sent = $this->sentJson();
        self::assertSame('Sesión guardada.', $sent['msg']);
        $stored = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);
        self::assertCount(1, $stored);
        self::assertSame(['workout' => [
            'id' => $stored[0]->id()->value(),
            'routineId' => $torso,
            'routineName' => 'Torso',
            'startedAt' => $now->modify('-50 minutes')->format('Y-m-d\TH:i:s\Z'),
            'endedAt' => $now->modify('-2 minutes')->format('Y-m-d\TH:i:s\Z'),
            'durationSeconds' => 48 * 60,
        ]], $sent['data']);
    }

    #[Test]
    public function the_three_fields_are_required_and_must_be_text(): void
    {
        $missing = $this->failureOfController($this->controllerFor(self::ANA, ['routineId' => 'x']));
        $notText = $this->failureOfController($this->controllerFor(self::ANA, ['routineId' => 'x', 'startedAt' => 1765100000, 'endedAt' => 'y']));

        self::assertInstanceOf(IncompletePayloadException::class, $missing);
        self::assertSame(['missingFields' => ['startedAt', 'endedAt']], $missing->context());
        self::assertInstanceOf(InvalidInputException::class, $notText);
        self::assertSame(0, $this->workouts->count());
        $this->assertNothingWasSent();
    }

    #[Test]
    public function the_routine_of_another_user_goes_up_as_not_found(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);
        $now = self::now();

        $error = $this->failureOfController($this->controllerFor(self::BETO, [
            'routineId' => $torso, 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now),
        ]));

        self::assertInstanceOf(RoutineNotFoundException::class, $error);
        self::assertSame(0, $this->workouts->count());
        $this->assertNothingWasSent();
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): CreateWorkoutController
    {
        return new CreateWorkoutController(
            new RecordWorkout($this->routines, $this->workouts, $this->transaction),
            self::requestOf($owner, 'POST', '/training/workouts/create', $body),
        );
    }
}
