<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutRepository;

/**
 * Guardar una sesión al pulsar "Terminar rutina". Las fechas las mide el navegador; el caso de uso comprueba
 * que la rutina sea de quien entrena y que el periodo tenga sentido con el reloj del servidor.
 */
#[CoversClass(RecordWorkout::class)]
#[UsesClass(RecordWorkoutRequestDTO::class)]
#[UsesClass(WorkoutResponseDTO::class)]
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
#[UsesClass(RoutineNotFoundException::class)]
final class RecordWorkoutTest extends WorkoutUseCaseTestCase
{
    private function useCase(?InMemoryWorkoutRepository $workouts = null): RecordWorkout
    {
        return new RecordWorkout($this->routines, $workouts ?? $this->workouts, $this->transaction);
    }

    private function record(string $owner, string $routineId, string $start = '-50 minutes', string $end = '-2 minutes'): WorkoutResponseDTO
    {
        return $this->useCase()->execute(new RecordWorkoutRequestDTO($owner, $routineId, self::iso($start), self::iso($end)));
    }

    #[Test]
    public function it_records_the_workout_of_the_routine_with_a_copy_of_its_name(): void
    {
        $torso = $this->anasRoutine('Torso');
        $now = self::now();
        $start = self::iso('-50 minutes', $now);
        $end = self::iso('-2 minutes', $now);

        $result = $this->useCase()->execute(new RecordWorkoutRequestDTO(self::ANA, $torso, $start, $end));

        self::assertSame($torso, $result->routineId());
        self::assertSame('Torso', $result->routineName());
        self::assertSame(48 * 60, $result->durationSeconds());
        // Sin milisegundos: se guardan segundos.
        self::assertSame(substr($start, 0, 19) . 'Z', $result->startedAt());

        $stored = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);
        self::assertCount(1, $stored);
        self::assertSame($result->id(), $stored[0]->id()->value());
        self::assertSame($torso, $stored[0]->routineId()?->value());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function the_routine_of_another_owner_is_not_found_and_nothing_is_recorded(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->record(self::BETO, $torso));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertSame(0, $this->workouts->count());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    #[Test]
    public function a_routine_that_does_not_exist_is_not_found(): void
    {
        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, RoutineId::generate()->value()));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertSame(0, $this->workouts->count());
    }

    #[Test]
    public function a_malformed_routine_id_is_not_found_before_the_transaction(): void
    {
        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, 'no-es-un-uuid'));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function an_invalid_period_is_client_input_checked_before_the_routine(): void
    {
        // El fin antes del inicio, y con un id que tampoco vale: los datos se miran primero, como en las rutinas.
        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, 'no-es-un-uuid', '-2 minutes', '-50 minutes'));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function the_server_clock_decides_what_is_the_future(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $torso, '-10 minutes', '+1 hour'));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame(0, $this->workouts->count());
    }

    #[Test]
    public function the_server_clock_decides_what_is_too_old(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $torso, '-31 days', '-31 days +1 hour'));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame(0, $this->workouts->count());
    }

    #[Test]
    public function a_failure_while_saving_rolls_back_and_is_rethrown(): void
    {
        $torso = $this->anasRoutine();
        $failing = new class extends InMemoryWorkoutRepository {
            public function save(Workout $workout): void
            {
                throw new RuntimeException('la base se cayó');
            }
        };

        $thrown = $this->catchFrom(fn() => $this->useCase($failing)->execute(
            new RecordWorkoutRequestDTO(self::ANA, $torso, self::iso('-50 minutes'), self::iso('-2 minutes'))
        ));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame('la base se cayó', $thrown->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }
}
