<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\CompletedSetRequestDTO;
use App\Training\Application\DTO\MarkedSetResponseDTO;
use App\Training\Application\DTO\RecordWorkoutRequestDTO;
use App\Training\Application\DTO\SaveWorkoutInProgressRequestDTO;
use App\Training\Application\DTO\WorkoutEntryResponseDTO;
use App\Training\Application\DTO\WorkoutInProgressResponseDTO;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Application\Service\MarkedSetsFromRequest;
use App\Training\Application\UseCase\RecordWorkout;
use App\Training\Application\UseCase\SaveWorkoutInProgress;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Exception\WorkoutAlreadyFinishedException;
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
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Domain\ValueObject\WorkoutStart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutInProgressRepository;

/**
 * Guardar la sesión en curso, para continuarla en otro dispositivo. El navegador manda la sesión entera (id, rutina,
 * inicio y todas las casillas) y la versión de la que parte (null si nunca la subió). La primera vez se crea; después
 * se sustituyen las casillas y sube la versión. Un usuario tiene una como mucho.
 *
 * Salidas: la sesión con su versión nueva; 409 WORKOUT_FINISHED si ese id ya es una sesión terminada; 409
 * WORKOUT_CONFLICT si el dispositivo no parte de lo guardado (versión vieja, se descartó, o hay otra en curso).
 */
#[CoversClass(SaveWorkoutInProgress::class)]
#[CoversClass(WorkoutInProgressResponseDTO::class)]
#[CoversClass(MarkedSetResponseDTO::class)]
#[UsesClass(SaveWorkoutInProgressRequestDTO::class)]
#[UsesClass(CompletedSetRequestDTO::class)]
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
#[UsesClass(WorkoutAlreadyFinishedException::class)]
#[UsesClass(WorkoutInProgressConflictException::class)]
#[UsesClass(RecordWorkout::class)]
#[UsesClass(RecordWorkoutRequestDTO::class)]
#[UsesClass(Workout::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(WorkoutResponseDTO::class)]
#[UsesClass(WorkoutEntryResponseDTO::class)]
final class SaveWorkoutInProgressTest extends WorkoutUseCaseTestCase
{
    private function useCase(?InMemoryWorkoutInProgressRepository $inProgress = null): SaveWorkoutInProgress
    {
        return new SaveWorkoutInProgress($this->routines, $this->workouts, $inProgress ?? $this->inProgress, $this->transaction);
    }

    /** @param list<CompletedSetRequestDTO> $sets */
    private function save(string $owner, string $routineId, ?int $version = null, array $sets = [], string $id = self::WORKOUT_A, string $start = '-30 minutes'): WorkoutInProgressResponseDTO
    {
        return $this->useCase()->execute(new SaveWorkoutInProgressRequestDTO($owner, $id, $routineId, self::iso($start), $version, $sets));
    }

    private static function mark(int $entry, int $set, ?string $side, string $exerciseId, ?int $reps = null, int|float|null $kg = null): CompletedSetRequestDTO
    {
        return new CompletedSetRequestDTO($entry, $set, $side, $exerciseId, $reps, $kg);
    }

    /** @return list<string> "entrada serie lado reps peso" de cada casilla de la respuesta */
    private static function marks(WorkoutInProgressResponseDTO $result): array
    {
        return array_map(
            static fn(MarkedSetResponseDTO $m) => $m->entry() . ' ' . $m->set() . ' ' . ($m->side() ?? 'null') . ' ' . ($m->reps() ?? '-') . ' ' . ($m->weightKg() ?? '-'),
            $result->completedSets(),
        );
    }

    #[Test]
    public function the_first_save_creates_it_with_the_first_version_and_answers_it_with_the_routine_name(): void
    {
        $curl = $this->storeExercise(self::ANA, 'Curl', null, true);
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$curl]);
        $now = self::now();

        $result = $this->useCase()->execute(new SaveWorkoutInProgressRequestDTO(self::ANA, self::WORKOUT_A, $torso, self::iso('-30 minutes', $now), null, [
            self::mark(0, 1, 'right', $curl, 9, 12.5),
            self::mark(0, 0, 'left', $curl, 10),
        ]));

        self::assertSame(self::WORKOUT_A, $result->id());
        self::assertSame($torso, $result->routineId());
        self::assertSame('Torso', $result->routineName());
        self::assertSame($now->modify('-30 minutes')->format('Y-m-d\TH:i:s\Z'), $result->startedAt());
        self::assertSame(1, $result->version());
        self::assertSame(['0 0 left 10 -', '0 1 right 9 12.5'], self::marks($result));
        self::assertSame($curl, $result->completedSets()[0]->exerciseId());

        $stored = $this->inProgressOf(self::ANA);
        self::assertSame(self::WORKOUT_A, $stored?->id()->value());
        self::assertSame(1, $stored->version());
        self::assertCount(2, $stored->marked());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function saving_from_the_stored_version_replaces_the_marks_and_raises_the_version(): void
    {
        $torso = $this->anasRoutine();
        $press = $this->routines->findByIdAndOwner(RoutineId::fromString($torso), OwnerId::fromString(self::ANA))?->entries()->exerciseIds()[0]->value() ?? '';
        $this->save(self::ANA, $torso, null, [self::mark(0, 0, null, $press)]);

        $result = $this->save(self::ANA, $torso, 1, [self::mark(0, 1, null, $press, 8, 60), self::mark(0, 2, null, $press)]);

        self::assertSame(2, $result->version());
        self::assertSame(['0 1 null 8 60', '0 2 null - -'], self::marks($result));
        self::assertSame(2, $this->inProgressOf(self::ANA)?->version());
        self::assertCount(2, $this->inProgressOf(self::ANA)->marked());
    }

    /** El inicio lo fija la primera vez: un dispositivo con otro reloj no lo mueve después. */
    #[Test]
    public function later_saves_keep_the_start_of_the_first(): void
    {
        $torso = $this->anasRoutine();
        $first = $this->save(self::ANA, $torso, null, [], self::WORKOUT_A, '-30 minutes');

        $later = $this->save(self::ANA, $torso, 1, [], self::WORKOUT_A, '-10 minutes');

        self::assertSame($first->startedAt(), $later->startedAt());
    }

    /** Otro dispositivo la cambió mientras tanto: este pide la sesión otra vez y sigue desde ahí. */
    #[Test]
    public function saving_from_another_version_is_a_conflict_and_changes_nothing(): void
    {
        $torso = $this->anasRoutine();
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $torso, 3);

        foreach (['una versión vieja' => 2, 'una versión que no existe' => 4, 'sin versión (la creó y no supo)' => null] as $case => $version) {
            $thrown = $this->catchFrom(fn() => $this->save(self::ANA, $torso, $version));
            self::assertInstanceOf(WorkoutInProgressConflictException::class, $thrown, $case);
        }
        self::assertSame(3, $this->inProgressOf(self::ANA)?->version());
        self::assertNotContains('commit', $this->transaction->calls());
    }

    /** Un dispositivo que la había subido, pero ya no está y no se terminó: se descartó en otro. Descartar gana. */
    #[Test]
    public function saving_one_that_was_discarded_on_another_device_is_a_conflict_and_does_not_create_it_again(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->save(self::ANA, $torso, 5));

        self::assertInstanceOf(WorkoutInProgressConflictException::class, $thrown);
        self::assertNull($this->inProgressOf(self::ANA));
    }

    #[Test]
    public function with_another_workout_in_progress_saving_is_a_conflict(): void
    {
        $torso = $this->anasRoutine('Torso');
        $pierna = $this->anasRoutine('Pierna');
        $this->storeInProgress(self::WORKOUT_B, self::ANA, $pierna, 2);

        foreach ([null, 2] as $version) {
            $thrown = $this->catchFrom(fn() => $this->save(self::ANA, $torso, $version, [], self::WORKOUT_A));
            self::assertInstanceOf(WorkoutInProgressConflictException::class, $thrown);
        }
        self::assertSame(self::WORKOUT_B, $this->inProgressOf(self::ANA)?->id()->value());
        self::assertSame(2, $this->inProgressOf(self::ANA)->version());
    }

    /** Se terminó en otro dispositivo: este ya no la puede continuar, y no se crea otra vez. */
    #[Test]
    public function saving_one_already_finished_says_so_whatever_the_version(): void
    {
        $torso = $this->anasRoutine();
        (new RecordWorkout($this->routines, $this->exercises, $this->workouts, $this->inProgress, $this->transaction))->execute(
            new RecordWorkoutRequestDTO(self::ANA, self::WORKOUT_A, $torso, self::iso('-50 minutes'), self::iso('-2 minutes'), null, [])
        );

        foreach ([null, 1, 7] as $version) {
            $thrown = $this->catchFrom(fn() => $this->save(self::ANA, $torso, $version));
            self::assertInstanceOf(WorkoutAlreadyFinishedException::class, $thrown);
        }
        self::assertNull($this->inProgressOf(self::ANA));
    }

    /** "Terminada" se mira antes que la rutina: aunque se borrara después, el dispositivo tiene que saber que acabó. */
    #[Test]
    public function finished_is_said_before_looking_at_the_routine(): void
    {
        $torso = $this->anasRoutine();
        (new RecordWorkout($this->routines, $this->exercises, $this->workouts, $this->inProgress, $this->transaction))->execute(
            new RecordWorkoutRequestDTO(self::ANA, self::WORKOUT_A, $torso, self::iso('-50 minutes'), self::iso('-2 minutes'), null, [])
        );
        $this->routines->delete($this->routines->findByIdAndOwner(RoutineId::fromString($torso), OwnerId::fromString(self::ANA)) ?? self::fail('falta'));

        $thrown = $this->catchFrom(fn() => $this->save(self::ANA, $torso, 1));

        self::assertInstanceOf(WorkoutAlreadyFinishedException::class, $thrown);
    }

    /** La sesión terminada de otro usuario con ese id no se revela: para este dueño no existe. */
    #[Test]
    public function a_finished_workout_of_another_owner_with_that_id_is_not_revealed(): void
    {
        $torso = $this->anasRoutine();
        (new RecordWorkout($this->routines, $this->exercises, $this->workouts, $this->inProgress, $this->transaction))->execute(
            new RecordWorkoutRequestDTO(self::ANA, self::WORKOUT_A, $torso, self::iso('-50 minutes'), self::iso('-2 minutes'), null, [])
        );
        $betos = $this->storeRoutine(self::BETO, 'Pierna', [$this->storeExercise(self::BETO, 'Sentadilla')]);

        $result = $this->save(self::BETO, $betos, null, [], self::WORKOUT_A);

        self::assertSame(1, $result->version());
    }

    #[Test]
    public function the_routine_of_another_owner_is_not_found_and_nothing_is_saved(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->save(self::BETO, $torso));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertSame(0, $this->inProgress->count());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    #[Test]
    public function a_malformed_routine_id_is_not_found_before_the_transaction(): void
    {
        $thrown = $this->catchFrom(fn() => $this->save(self::ANA, 'no-es-un-uuid'));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function the_saved_workout_in_progress_cannot_change_routine(): void
    {
        $torso = $this->anasRoutine('Torso');
        $pierna = $this->anasRoutine('Pierna');
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $torso, 1);

        $thrown = $this->catchFrom(fn() => $this->save(self::ANA, $pierna, 1));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame($torso, $this->inProgressOf(self::ANA)?->routineId()->value());
        self::assertSame(1, $this->inProgressOf(self::ANA)->version());
    }

    /** Los datos se miran antes de abrir la transacción, como en RecordWorkout. */
    #[Test]
    public function wrong_data_is_client_input_checked_before_the_transaction(): void
    {
        $torso = $this->anasRoutine();
        $press = $this->storeExercise(self::ANA, 'Press suelto');

        foreach ([
            'id mal escrito'          => fn() => $this->save(self::ANA, $torso, null, [], 'no-es-un-uuid'),
            'id v4'                   => fn() => $this->save(self::ANA, $torso, null, [], '3b241101-e2bb-4255-8caf-4136c566a962'),
            'inicio en el futuro'     => fn() => $this->save(self::ANA, $torso, null, [], self::WORKOUT_A, '+1 hour'),
            'inicio de hace 31 días'  => fn() => $this->save(self::ANA, $torso, null, [], self::WORKOUT_A, '-31 days'),
            'versión 0'               => fn() => $this->save(self::ANA, $torso, 0),
            'cero repeticiones'       => fn() => $this->save(self::ANA, $torso, null, [self::mark(0, 0, null, $press, 0)]),
            'tres decimales de peso'  => fn() => $this->save(self::ANA, $torso, null, [self::mark(0, 0, null, $press, null, 12.125)]),
            'un lado que no existe'   => fn() => $this->save(self::ANA, $torso, null, [self::mark(0, 0, 'both', $press)]),
            'ejercicio mal escrito'   => fn() => $this->save(self::ANA, $torso, null, [self::mark(0, 0, null, 'x')]),
            'entrada 30'              => fn() => $this->save(self::ANA, $torso, null, [self::mark(30, 0, null, $press)]),
            'casilla repetida'        => fn() => $this->save(self::ANA, $torso, null, [self::mark(0, 0, null, $press), self::mark(0, 0, null, $press, 9)]),
        ] as $case => $action) {
            $thrown = $this->catchFrom($action);
            self::assertInstanceOf(InvalidInputException::class, $thrown, $case);
        }
        self::assertSame(0, $this->inProgress->count());
        self::assertNotContains('commit', $this->transaction->calls());
    }

    /** Si cuadran con la rutina se mira al terminar (Workout::record()), no en cada guardado. */
    #[Test]
    public function marks_that_do_not_fit_the_routine_are_saved_all_the_same(): void
    {
        $torso = $this->anasRoutine();
        $other = $this->storeExercise(self::ANA, 'Otro');

        $result = $this->save(self::ANA, $torso, null, [self::mark(3, 5, 'left', $other)]);

        self::assertSame(['3 5 left - -'], self::marks($result));
    }

    /** Dos peticiones a la vez desde la misma versión: la que llega tarde ya no la encuentra en esa versión. */
    #[Test]
    public function an_update_that_loses_the_race_is_a_conflict(): void
    {
        $torso = $this->anasRoutine();
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $torso, 1);
        $lost = new class extends InMemoryWorkoutInProgressRepository {
            public function update(WorkoutInProgress $workout, int $expectedVersion): bool
            {
                return false;
            }
        };
        $lost->add($this->inProgressOf(self::ANA) ?? self::fail('falta'));

        $thrown = $this->catchFrom(fn() => $this->useCase($lost)->execute(
            new SaveWorkoutInProgressRequestDTO(self::ANA, self::WORKOUT_A, $torso, self::iso('-30 minutes'), 1, [])
        ));

        self::assertInstanceOf(WorkoutInProgressConflictException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    #[Test]
    public function a_failure_while_saving_rolls_back_and_is_rethrown(): void
    {
        $torso = $this->anasRoutine();
        $failing = new class extends InMemoryWorkoutInProgressRepository {
            public function add(WorkoutInProgress $workout): void
            {
                throw new RuntimeException('la base se cayó');
            }
        };

        $thrown = $this->catchFrom(fn() => $this->useCase($failing)->execute(
            new SaveWorkoutInProgressRequestDTO(self::ANA, self::WORKOUT_A, $torso, self::iso('-30 minutes'), null, [])
        ));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }
}
