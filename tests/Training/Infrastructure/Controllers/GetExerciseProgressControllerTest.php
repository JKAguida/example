<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use App\Training\Application\DTO\ExerciseProgressPointResponseDTO;
use App\Training\Application\DTO\ExerciseProgressResponseDTO;
use App\Training\Application\UseCase\GetExerciseProgress;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseProgress;
use App\Training\Domain\ValueObject\ExerciseProgressGroup;
use App\Training\Domain\ValueObject\ExerciseProgressPoint;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Infrastructure\Controllers\GetExerciseProgressController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * GET /training/exercise-progress: el progreso por ejercicio del usuario de la sesión, para la tabla y las gráficas
 * del front. Sin query: se usa todo el historial. Los kilos salen como número JSON (15, no 15.0 ni "15").
 */
#[CoversClass(GetExerciseProgressController::class)]
#[UsesClass(GetExerciseProgress::class)]
#[UsesClass(ExerciseProgressResponseDTO::class)]
#[UsesClass(ExerciseProgressPointResponseDTO::class)]
#[UsesClass(ExerciseProgress::class)]
#[UsesClass(ExerciseProgressGroup::class)]
#[UsesClass(ExerciseProgressPoint::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Side::class)]
#[UsesClass(Weight::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(UUIDv7::class)]
final class GetExerciseProgressControllerTest extends WorkoutControllersTestCase
{
    private const CURL = '019aff3e-7c3d-7e4f-8a51-0000000000e1';
    private const W1 = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    private const W2 = '019aff3e-7c3d-7e4f-8a51-0000000000c2';
    private const W3 = '019aff3e-7c3d-7e4f-8a51-0000000000c3';

    #[Test]
    public function it_answers_200_with_the_progress_of_the_session_user(): void
    {
        $this->storeWorkout(self::W2, self::ANA, '2026-12-03 10:00:00', [
            self::workoutEntry(self::CURL, 'Curl martillo', true, [
                new CompletedSet(0, Side::Left, RepCount::create(10), Weight::fromKg(15)),
                new CompletedSet(0, Side::Right, RepCount::create(10), Weight::fromKg(15)),
                new CompletedSet(1, Side::Left, RepCount::create(8), Weight::fromKg(12.5)),
            ]),
            self::workoutEntry(null, 'Dominadas', false, [new CompletedSet(0, Side::Both, RepCount::create(6), null)]),
        ]);
        $this->storeWorkout(self::W1, self::ANA, '2026-12-01 10:00:00', [
            self::workoutEntry(self::CURL, 'Curl', true, [new CompletedSet(0, Side::Left, null, null)]),
        ]);
        $this->storeWorkout(self::W3, self::BETO, '2026-12-02 10:00:00', [
            self::workoutEntry(self::CURL, 'Curl', true, [new CompletedSet(0, Side::Left, RepCount::create(5), Weight::fromKg(40))]),
        ]);

        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(200, http_response_code());
        self::assertSame([
            'status' => 'success',
            'code' => null,
            'msg' => 'Se ha calculado el progreso.',
            'data' => ['exercises' => [
                ['exerciseId' => self::CURL, 'name' => 'Curl martillo', 'unilateral' => true, 'sessions' => [
                    ['workoutId' => self::W1, 'startedAt' => '2026-12-01T10:00:00Z', 'setsDone' => 1, 'totalReps' => 0, 'maxWeightKg' => null, 'volumeKg' => null],
                    ['workoutId' => self::W2, 'startedAt' => '2026-12-03T10:00:00Z', 'setsDone' => 3, 'totalReps' => 28, 'maxWeightKg' => 15, 'volumeKg' => 400],
                ]],
                ['exerciseId' => null, 'name' => 'Dominadas', 'unilateral' => false, 'sessions' => [
                    ['workoutId' => self::W2, 'startedAt' => '2026-12-03T10:00:00Z', 'setsDone' => 1, 'totalReps' => 6, 'maxWeightKg' => null, 'volumeKg' => null],
                ]],
            ]],
            'metadata' => null,
        ], $this->sentJson());
    }

    /** Los kilos con decimales salen con sus decimales: 3 × 12,25 kg son 36,75 kg de volumen. */
    #[Test]
    public function the_kilos_keep_their_decimals(): void
    {
        $this->storeWorkout(self::W1, self::ANA, '2026-12-01 10:00:00', [
            self::workoutEntry(self::CURL, 'Curl', false, [new CompletedSet(0, Side::Both, RepCount::create(3), Weight::fromKg(12.25))]),
        ]);

        $this->runController($this->controllerFor(self::ANA));

        $session = $this->sentJson()['data']['exercises'][0]['sessions'][0];
        self::assertSame([12.25, 36.75], [$session['maxWeightKg'], $session['volumeKg']]);
    }

    #[Test]
    public function without_workouts_the_list_is_empty(): void
    {
        $this->runController($this->controllerFor(self::ANA));

        self::assertSame(['exercises' => []], $this->sentJson()['data']);
    }

    /** @param list<WorkoutEntry> $entries */
    private function storeWorkout(string $id, string $owner, string $start, array $entries): void
    {
        $end = (new \DateTimeImmutable($start))->modify('+1 hour')->format('Y-m-d H:i:s');
        $this->workouts->save(Workout::reconstitute(
            WorkoutId::fromString($id), OwnerId::fromString($owner), null, RoutineName::create('Torso'), WorkoutPeriod::fromStored($start, $end), $entries,
        ));
    }

    /** @param list<CompletedSet> $done */
    private static function workoutEntry(?string $exerciseId, string $name, bool $unilateral, array $done): WorkoutEntry
    {
        return WorkoutEntry::create(
            $exerciseId === null ? null : ExerciseId::fromString($exerciseId), ExerciseName::create($name), $unilateral,
            Sets::create(3), RepRange::create(8, 12), null, $done,
        );
    }

    private function controllerFor(string $owner): GetExerciseProgressController
    {
        return new GetExerciseProgressController(new GetExerciseProgress($this->workouts), self::requestOf($owner, 'GET', '/training/exercise-progress'));
    }
}
