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
use App\Training\Application\DTO\CompletedSetResponseDTO;
use App\Training\Application\DTO\RecordWorkoutRequestDTO;
use App\Training\Application\DTO\WorkoutEntryResponseDTO;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Application\UseCase\RecordWorkout;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\ValueObject\WorkoutStart;
use App\Training\Application\Service\MarkedSetsFromRequest;
use App\Training\Infrastructure\Controllers\WorkoutVersionJson;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\Weight;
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
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Infrastructure\Controllers\CompletedSetsJson;
use App\Training\Infrastructure\Controllers\CreateWorkoutController;
use App\Training\Infrastructure\Controllers\WorkoutJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * POST /training/workouts/create con `id` (el UUIDv7 que generó el navegador), `routineId`, `startedAt` y `endedAt`
 * (ISO 8601 UTC), `version` (la de la sesión en curso de la que parte, o null) y `completedSets` (la lista de casillas
 * marcadas, que puede ir vacía) en el cuerpo.
 */
#[CoversClass(CreateWorkoutController::class)]
#[CoversClass(WorkoutJson::class)]
#[UsesClass(RecordWorkout::class)]
#[UsesClass(RecordWorkoutRequestDTO::class)]
#[UsesClass(CompletedSetRequestDTO::class)]
#[UsesClass(WorkoutResponseDTO::class)]
#[UsesClass(WorkoutEntryResponseDTO::class)]
#[UsesClass(CompletedSetResponseDTO::class)]
#[UsesClass(CompletedSetsJson::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(Weight::class)]
#[UsesClass(MarkedSet::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Side::class)]
#[UsesClass(InvalidInputException::class)]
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
#[UsesClass(WorkoutInProgressConflictException::class)]
#[UsesClass(WorkoutInProgress::class)]
#[UsesClass(WorkoutStart::class)]
#[UsesClass(MarkedSetsFromRequest::class)]
#[UsesClass(WorkoutVersionJson::class)]
final class CreateWorkoutControllerTest extends WorkoutControllersTestCase
{
    #[Test]
    public function it_records_the_workout_of_the_session_user_and_answers_201_with_it(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);
        $now = self::now();

        $this->runController($this->controllerFor(self::ANA, [
            'id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now), 'completedSets' => [],
        ]));

        self::assertSame(201, http_response_code());
        $sent = $this->sentJson();
        self::assertSame('Sesión guardada.', $sent['msg']);
        $stored = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);
        self::assertCount(1, $stored);
        self::assertSame(self::WORKOUT_A, $stored[0]->id()->value());
        self::assertSame(['workout' => [
            'id' => self::WORKOUT_A,
            'routineId' => $torso,
            'routineName' => 'Torso',
            'startedAt' => $now->modify('-50 minutes')->format('Y-m-d\TH:i:s\Z'),
            'endedAt' => $now->modify('-2 minutes')->format('Y-m-d\TH:i:s\Z'),
            'durationSeconds' => 48 * 60,
            'entries' => [[
                'exerciseId' => $stored[0]->entries()[0]->exerciseId()?->value(),
                'exerciseName' => 'Press', 'unilateral' => false, 'sets' => 3, 'repsMin' => 8, 'repsMax' => 12, 'weightKg' => null,
                'completedSets' => [],
            ]],
        ]], $sent['data']);
    }

    #[Test]
    public function it_reads_the_marked_sets_and_answers_them_inside_their_entries(): void
    {
        $curl = $this->storeExercise(self::ANA, 'Curl', null, true);
        $press = $this->storeExercise(self::ANA, 'Press');
        $brazo = $this->storeRoutine(self::ANA, 'Brazo', [$curl, $press]);
        $now = self::now();

        $this->runController($this->controllerFor(self::ANA, [
            'id' => self::WORKOUT_A, 'routineId' => $brazo, 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now),
            'completedSets' => [
                ['entry' => 0, 'set' => 0, 'side' => 'right', 'exerciseId' => $curl, 'weightKg' => 12.5],
                ['entry' => 1, 'set' => 2, 'side' => null, 'exerciseId' => $press, 'reps' => 9, 'weightKg' => 60],
                ['entry' => 0, 'set' => 0, 'side' => 'left', 'exerciseId' => $curl, 'reps' => 10],
            ],
        ]));

        self::assertSame(201, http_response_code());
        self::assertSame([
            [
                'exerciseId' => $curl, 'exerciseName' => 'Curl', 'unilateral' => true, 'sets' => 3, 'repsMin' => 8, 'repsMax' => 12, 'weightKg' => null,
                'completedSets' => [['set' => 0, 'side' => 'left', 'reps' => 10, 'weightKg' => null], ['set' => 0, 'side' => 'right', 'reps' => null, 'weightKg' => 12.5]],
            ],
            [
                'exerciseId' => $press, 'exerciseName' => 'Press', 'unilateral' => false, 'sets' => 3, 'repsMin' => 8, 'repsMax' => 12, 'weightKg' => null,
                'completedSets' => [['set' => 2, 'side' => null, 'reps' => 9, 'weightKg' => 60]],
            ],
        ], $this->sentJson()['data']['workout']['entries']);
    }

    #[Test]
    public function the_marked_sets_are_required_as_a_list(): void
    {
        $now = self::now();
        $fields = ['id' => self::WORKOUT_A, 'routineId' => 'x', 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now)];

        $missing = $this->failureOfController($this->controllerFor(self::ANA, $fields));
        $asObject = $this->failureOfController($this->controllerFor(self::ANA, $fields + ['completedSets' => ['0' => 1, 'a' => 2]]));
        $wrongSet = $this->failureOfController($this->controllerFor(self::ANA, $fields + ['completedSets' => [['entry' => '0', 'set' => 0, 'exerciseId' => 'x']]]));

        self::assertInstanceOf(IncompletePayloadException::class, $missing);
        self::assertSame(['missingFields' => ['completedSets']], $missing->context());
        self::assertInstanceOf(InvalidInputException::class, $asObject);
        self::assertInstanceOf(InvalidInputException::class, $wrongSet);
        self::assertSame(0, $this->workouts->count());
        $this->assertNothingWasSent();
    }

    #[Test]
    public function the_four_fields_are_required_and_must_be_text(): void
    {
        $missing = $this->failureOfController($this->controllerFor(self::ANA, ['routineId' => 'x']));
        $notText = $this->failureOfController($this->controllerFor(self::ANA, ['id' => self::WORKOUT_A, 'routineId' => 'x', 'startedAt' => 1765100000, 'endedAt' => 'y']));

        self::assertInstanceOf(IncompletePayloadException::class, $missing);
        self::assertSame(['missingFields' => ['id', 'startedAt', 'endedAt']], $missing->context());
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
            'id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now), 'completedSets' => [],
        ]));

        self::assertInstanceOf(RoutineNotFoundException::class, $error);
        self::assertSame(0, $this->workouts->count());
        $this->assertNothingWasSent();
    }

    /** La versión de la sesión en curso llega al caso de uso: con la guardada, terminar la borra. */
    #[Test]
    public function it_reads_the_version_and_finishing_deletes_the_workout_in_progress(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);
        $now = self::now();
        $this->inProgress->add(WorkoutInProgress::reconstitute(
            WorkoutId::fromString(self::WORKOUT_A), OwnerId::fromString(self::ANA), RoutineId::fromString($torso),
            WorkoutStart::create(self::iso('-50 minutes', $now), $now), [], 3,
        ));
        $body = ['id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now), 'completedSets' => []];

        $stale = $this->failureOfController($this->controllerFor(self::ANA, $body + ['version' => 2]));
        $this->runController($this->controllerFor(self::ANA, $body + ['version' => 3]));

        self::assertInstanceOf(WorkoutInProgressConflictException::class, $stale);
        self::assertSame(201, http_response_code());
        self::assertSame(0, $this->inProgress->count());
        self::assertSame(1, $this->workouts->count());
    }

    #[Test]
    public function the_version_must_be_an_integer_or_null(): void
    {
        $now = self::now();
        $body = ['id' => self::WORKOUT_A, 'routineId' => 'x', 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now), 'completedSets' => []];

        foreach (['"3"' => '3', '3.0' => 3.0, 'true' => true, 'una lista' => [3]] as $case => $version) {
            $error = $this->failureOfController($this->controllerFor(self::ANA, $body + ['version' => $version]));
            self::assertInstanceOf(InvalidInputException::class, $error, $case);
        }
        $this->assertNothingWasSent();
    }

    /** "Guardar de nuevo" tras perder la respuesta: responde la misma sesión, sin guardar otra. */
    #[Test]
    public function finishing_again_with_the_same_id_answers_the_same_workout(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);
        $now = self::now();
        $body = ['id' => self::WORKOUT_A, 'routineId' => $torso, 'startedAt' => self::iso('-50 minutes', $now), 'endedAt' => self::iso('-2 minutes', $now), 'completedSets' => []];
        $this->runController($this->controllerFor(self::ANA, $body));
        $first = $this->sentJson()['data'];
        $this->stopCapturing();
        $this->startCapturing();

        $this->runController($this->controllerFor(self::ANA, $body));

        self::assertSame(201, http_response_code());
        self::assertSame($first, $this->sentJson()['data']);
        self::assertSame(1, $this->workouts->count());
    }

    /** @param ?array<mixed> $body */
    private function controllerFor(string $owner, ?array $body): CreateWorkoutController
    {
        return new CreateWorkoutController(
            new RecordWorkout($this->routines, $this->exercises, $this->workouts, $this->inProgress, $this->transaction),
            self::requestOf($owner, 'POST', '/training/workouts/create', $body),
        );
    }
}
