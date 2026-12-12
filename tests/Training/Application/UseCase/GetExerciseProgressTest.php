<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\ValueObject\UUIDv7;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * El progreso por ejercicio de quien pregunta, con todas sus sesiones. Las reglas del cálculo las prueba
 * ExerciseProgressTest; aquí, lo del caso de uso: solo cuentan las sesiones propias, se usan todas (no las 50 del
 * listado) y la forma de la respuesta (fechas en ISO 8601 UTC y kilos con decimales).
 */
#[CoversClass(GetExerciseProgress::class)]
#[CoversClass(ExerciseProgressResponseDTO::class)]
#[CoversClass(ExerciseProgressPointResponseDTO::class)]
#[UsesClass(ExerciseProgress::class)]
#[UsesClass(ExerciseProgressGroup::class)]
#[UsesClass(ExerciseProgressPoint::class)]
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
final class GetExerciseProgressTest extends WorkoutUseCaseTestCase
{
    private const CURL = '019aff3e-7c3d-7e4f-8a51-0000000000e1';
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-0000000000e2';
    private const W1 = '019aff3e-7c3d-7e4f-8a51-0000000000c1';

    #[Test]
    public function without_workouts_there_is_no_exercise(): void
    {
        self::assertSame([], $this->progressOf(self::ANA));
    }

    #[Test]
    public function only_my_workouts_count(): void
    {
        $this->store(self::ANA, '2026-11-01 10:00:00', [self::workoutEntry(self::CURL, 'Curl', 10)]);
        $this->store(self::BETO, '2026-11-02 10:00:00', [self::workoutEntry(self::PRESS, 'Press', 5)]);
        $this->store(self::BETO, '2026-11-03 10:00:00', [self::workoutEntry(self::CURL, 'Curl', 8)]);

        $progress = $this->progressOf(self::ANA);

        self::assertCount(1, $progress);
        self::assertSame(self::CURL, $progress[0]->exerciseId());
        self::assertSame([10], array_map(static fn(ExerciseProgressPointResponseDTO $p) => $p->totalReps(), $progress[0]->sessions()));
        self::assertSame([], $this->progressOf('019aff3e-8d4e-7f50-a162-6c7d8e9fa0b1'));
    }

    /** Todo el historial, no las 50 últimas que lista la página de entrenar. */
    #[Test]
    public function every_workout_counts_not_only_the_latest_fifty(): void
    {
        for ($day = 1; $day <= 51; $day++) {
            $this->store(self::ANA, '2026-10-01 10:00:00', [self::workoutEntry(self::CURL, 'Curl', 10)], $day * 120);
        }

        self::assertCount(51, $this->progressOf(self::ANA)[0]->sessions());
    }

    #[Test]
    public function the_answer_carries_each_exercise_with_its_sessions(): void
    {
        $this->store(self::ANA, '2026-11-01 10:00:00', [
            WorkoutEntry::create(null, ExerciseName::create('Curl'), true, Sets::create(3), RepRange::create(8, 12), null, [
                new CompletedSet(0, Side::Left, RepCount::create(10), Weight::fromKg(12.5)),
                new CompletedSet(0, Side::Right, RepCount::create(9), Weight::fromKg(15)),
            ]),
            WorkoutEntry::create(ExerciseId::fromString(self::PRESS), ExerciseName::create('Dominadas'), false, Sets::create(3), RepRange::create(5, 8), null, [
                new CompletedSet(0, Side::Both, RepCount::create(6), null),
            ]),
        ], id: self::W1);

        $progress = $this->progressOf(self::ANA);

        self::assertSame(
            [[null, 'Curl', true], [self::PRESS, 'Dominadas', false]],
            array_map(static fn(ExerciseProgressResponseDTO $e) => [$e->exerciseId(), $e->name(), $e->unilateral()], $progress),
        );
        $curl = $progress[0]->sessions()[0];
        self::assertSame(
            [self::W1, '2026-11-01T10:00:00Z', 2, 19, 15.0, 260.0],
            [$curl->workoutId(), $curl->startedAt(), $curl->setsDone(), $curl->totalReps(), $curl->maxWeightKg(), $curl->volumeKg()],
        );
        $pullUps = $progress[1]->sessions()[0];
        self::assertSame([1, 6, null, null], [$pullUps->setsDone(), $pullUps->totalReps(), $pullUps->maxWeightKg(), $pullUps->volumeKg()]);
    }

    /** 3 × 10 × 0,1 kg: el volumen se calcula en centésimas y sale en kilos sin error de coma flotante. */
    #[Test]
    public function the_volume_comes_out_in_kilos_without_floating_point_error(): void
    {
        $sets = array_map(static fn(int $s) => new CompletedSet($s, Side::Both, RepCount::create(10), Weight::fromKg(0.1)), [0, 1, 2]);
        $this->store(self::ANA, '2026-11-01 10:00:00', [
            WorkoutEntry::create(ExerciseId::fromString(self::CURL), ExerciseName::create('Curl'), false, Sets::create(3), RepRange::create(8, 12), null, $sets),
        ]);

        $point = $this->progressOf(self::ANA)[0]->sessions()[0];

        self::assertSame(3.0, $point->volumeKg());
        self::assertSame(0.1, $point->maxWeightKg());
    }

    /** @return list<ExerciseProgressResponseDTO> */
    private function progressOf(string $owner): array
    {
        return (new GetExerciseProgress($this->workouts))->execute($owner);
    }

    private static function workoutEntry(string $exerciseId, string $name, int $reps): WorkoutEntry
    {
        return WorkoutEntry::create(
            ExerciseId::fromString($exerciseId), ExerciseName::create($name), false, Sets::create(3), RepRange::create(8, 12), null,
            [new CompletedSet(0, Side::Both, RepCount::create($reps), null)],
        );
    }

    /** @param list<WorkoutEntry> $entries */
    private function store(string $owner, string $start, array $entries, int $minute = 0, ?string $id = null): void
    {
        $startAt = (new \DateTimeImmutable($start))->modify("+$minute minutes");
        $this->workouts->save(Workout::reconstitute(
            $id === null ? WorkoutId::generate() : WorkoutId::fromString($id), OwnerId::fromString($owner), null, RoutineName::create('Torso'),
            WorkoutPeriod::fromStored($startAt->format('Y-m-d H:i:s'), $startAt->modify('+1 hour')->format('Y-m-d H:i:s')),
            $entries,
        ));
    }
}
