<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\CompletedSetResponseDTO;
use App\Training\Application\DTO\WorkoutEntryResponseDTO;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Application\UseCase\ListWorkouts;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Infrastructure\Controllers\ListWorkoutsController;
use App\Training\Infrastructure\Controllers\WorkoutJson;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** GET /training/workouts: las últimas sesiones del usuario de la sesión. */
#[CoversClass(ListWorkoutsController::class)]
#[CoversClass(WorkoutJson::class)]
#[UsesClass(ListWorkouts::class)]
#[UsesClass(WorkoutResponseDTO::class)]
#[UsesClass(WorkoutEntryResponseDTO::class)]
#[UsesClass(CompletedSetResponseDTO::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(Sets::class)]
#[UsesClass(Side::class)]
#[UsesClass(Weight::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(UUIDv7::class)]
final class ListWorkoutsControllerTest extends WorkoutControllersTestCase
{
    private const W1 = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    private const W2 = '019aff3e-7c3d-7e4f-8a51-0000000000c2';
    private const TORSO = '019aff3e-7c3d-7e4f-8a51-0000000000a1';

    /** @param list<WorkoutEntry> $entries */
    private function storeWorkout(string $id, string $owner, ?string $routine, string $start, string $end, array $entries = []): void
    {
        $this->workouts->save(Workout::reconstitute(
            WorkoutId::fromString($id), OwnerId::fromString($owner), $routine === null ? null : RoutineId::fromString($routine),
            RoutineName::create('Torso'), WorkoutPeriod::fromStored($start, $end), $entries,
        ));
    }

    #[Test]
    public function it_answers_200_with_the_workouts_of_the_session_user_newest_first(): void
    {
        $this->storeWorkout(self::W1, self::ANA, self::TORSO, '2026-12-01 10:00:00', '2026-12-01 10:45:00');
        $this->storeWorkout(self::W2, self::ANA, null, '2026-12-03 10:00:00', '2026-12-03 11:00:00');
        $this->storeWorkout('019aff3e-7c3d-7e4f-8a51-0000000000c3', self::BETO, null, '2026-12-04 10:00:00', '2026-12-04 11:00:00');

        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame([
            'status' => 'success',
            'code' => null,
            'msg' => 'Se han recuperado las sesiones.',
            'data' => ['workouts' => [
                ['id' => self::W2, 'routineId' => null, 'routineName' => 'Torso', 'startedAt' => '2026-12-03T10:00:00Z', 'endedAt' => '2026-12-03T11:00:00Z', 'durationSeconds' => 3600, 'entries' => []],
                ['id' => self::W1, 'routineId' => self::TORSO, 'routineName' => 'Torso', 'startedAt' => '2026-12-01T10:00:00Z', 'endedAt' => '2026-12-01T10:45:00Z', 'durationSeconds' => 2700, 'entries' => []],
            ]],
            'metadata' => null,
        ], $this->sentJson());
    }

    /** El ejercicio borrado deja la entrada sin id; los pesos salen como número JSON; los lados, "left"/"right"/null. */
    #[Test]
    public function each_workout_carries_its_entries_with_their_marked_sets(): void
    {
        $this->storeWorkout(self::W1, self::ANA, self::TORSO, '2026-12-01 10:00:00', '2026-12-01 10:45:00', [
            WorkoutEntry::create(null, ExerciseName::create('Curl'), true, Sets::create(2), RepRange::create(8, 12), Weight::fromKg(12.5), [
                new CompletedSet(1, Side::Left, RepCount::create(9), Weight::fromKg(15)), new CompletedSet(0, Side::Right, null, Weight::fromKg(12.5)),
            ]),
            WorkoutEntry::create(null, ExerciseName::create('Dominadas'), false, Sets::create(3), RepRange::create(5, 5), null, [
                new CompletedSet(0, Side::Both, RepCount::create(5), null),
            ]),
        ]);

        $this->runController($this->controllerFor(self::ANA));

        self::assertSame([
            [
                'exerciseId' => null, 'exerciseName' => 'Curl', 'unilateral' => true, 'sets' => 2, 'repsMin' => 8, 'repsMax' => 12, 'weightKg' => 12.5,
                'completedSets' => [['set' => 0, 'side' => 'right', 'reps' => null, 'weightKg' => 12.5], ['set' => 1, 'side' => 'left', 'reps' => 9, 'weightKg' => 15]],
            ],
            [
                'exerciseId' => null, 'exerciseName' => 'Dominadas', 'unilateral' => false, 'sets' => 3, 'repsMin' => 5, 'repsMax' => 5, 'weightKg' => null,
                'completedSets' => [['set' => 0, 'side' => null, 'reps' => 5, 'weightKg' => null]],
            ],
        ], $this->sentJson()['data']['workouts'][0]['entries']);
    }

    #[Test]
    public function without_workouts_the_list_is_empty(): void
    {
        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(['workouts' => []], $this->sentJson()['data']);
    }

    private function controllerFor(string $owner): ListWorkoutsController
    {
        return new ListWorkoutsController(new ListWorkouts($this->workouts), self::requestOf($owner, 'GET', '/training/workouts'));
    }
}
