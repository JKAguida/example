<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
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
use App\Training\Application\Service\MarkedSetsFromRequest;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\ValueObject\WorkoutStart;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutRepository;

/**
 * Guardar una sesión al pulsar "Terminar rutina". El id, las fechas y las casillas marcadas las manda el navegador; el
 * caso de uso comprueba que la rutina sea de quien entrena, que el periodo tenga sentido con el reloj del servidor
 * y que cada casilla cuadre con la rutina guardada. La sesión copia las entradas de la rutina con sus ejercicios.
 *
 * Con la sesión en curso: terminar con un id ya guardado devuelve esa sesión (no la duplica), terminar borra la sesión
 * en curso de ese id, y si el dispositivo no parte de la versión guardada de la sesión en curso, es un conflicto.
 */
#[CoversClass(RecordWorkout::class)]
#[UsesClass(RecordWorkoutRequestDTO::class)]
#[UsesClass(CompletedSetRequestDTO::class)]
#[UsesClass(WorkoutResponseDTO::class)]
#[UsesClass(WorkoutEntryResponseDTO::class)]
#[UsesClass(CompletedSetResponseDTO::class)]
#[UsesClass(WorkoutEntry::class)]
#[UsesClass(CompletedSet::class)]
#[UsesClass(MarkedSet::class)]
#[UsesClass(RepCount::class)]
#[UsesClass(Weight::class)]
#[UsesClass(Side::class)]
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
#[UsesClass(WorkoutInProgressConflictException::class)]
#[UsesClass(MarkedSetsFromRequest::class)]
#[UsesClass(WorkoutInProgress::class)]
#[UsesClass(WorkoutStart::class)]
final class RecordWorkoutTest extends WorkoutUseCaseTestCase
{
    private function useCase(?InMemoryWorkoutRepository $workouts = null, ?InMemoryExerciseRepository $exercises = null): RecordWorkout
    {
        return new RecordWorkout($this->routines, $exercises ?? $this->exercises, $workouts ?? $this->workouts, $this->inProgress, $this->transaction);
    }

    /** @param list<CompletedSetRequestDTO> $completedSets */
    private function record(string $owner, string $routineId, array $completedSets = [], string $start = '-50 minutes', string $end = '-2 minutes', string $id = self::WORKOUT_A, ?int $version = null): WorkoutResponseDTO
    {
        return $this->useCase()->execute(new RecordWorkoutRequestDTO($owner, $id, $routineId, self::iso($start), self::iso($end), $version, $completedSets));
    }

    private static function mark(int $entry, int $set, ?string $side, string $exerciseId, ?int $reps = null, int|float|null $kg = null): CompletedSetRequestDTO
    {
        return new CompletedSetRequestDTO($entry, $set, $side, $exerciseId, $reps, $kg);
    }

    /**
     * Brazo: curl unilateral (3 series por lado) y press (3 series), los dos de Ana.
     *
     * @return array{string, string, string} rutina, curl y press
     */
    private function anasArmRoutine(): array
    {
        $curl = $this->storeExercise(self::ANA, 'Curl', null, true);
        $press = $this->storeExercise(self::ANA, 'Press');

        return [$this->storeRoutine(self::ANA, 'Brazo', [$curl, $press]), $curl, $press];
    }

    /** @return list<string> "serie lado reps peso" de las series marcadas de una entrada de la respuesta */
    private static function sets(WorkoutEntryResponseDTO $entry): array
    {
        return array_map(
            static fn(CompletedSetResponseDTO $s) => $s->set() . ' ' . ($s->side() ?? 'null') . ' ' . ($s->reps() ?? '-') . ' ' . ($s->weightKg() ?? '-'),
            $entry->completedSets(),
        );
    }

    #[Test]
    public function it_records_the_workout_of_the_routine_with_a_copy_of_its_name(): void
    {
        $torso = $this->anasRoutine('Torso');
        $now = self::now();
        $start = self::iso('-50 minutes', $now);
        $end = self::iso('-2 minutes', $now);

        $result = $this->useCase()->execute(new RecordWorkoutRequestDTO(self::ANA, self::WORKOUT_A, $torso, $start, $end, null, []));

        self::assertSame($torso, $result->routineId());
        self::assertSame('Torso', $result->routineName());
        self::assertSame(48 * 60, $result->durationSeconds());
        // Sin milisegundos: se guardan segundos.
        self::assertSame(substr($start, 0, 19) . 'Z', $result->startedAt());

        $stored = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10);
        self::assertCount(1, $stored);
        self::assertSame(self::WORKOUT_A, $result->id(), 'el id que generó el navegador');
        self::assertSame(self::WORKOUT_A, $stored[0]->id()->value());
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
        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, 'no-es-un-uuid', [], '-2 minutes', '-50 minutes'));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function the_server_clock_decides_what_is_the_future(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $torso, [], '-10 minutes', '+1 hour'));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame(0, $this->workouts->count());
    }

    #[Test]
    public function the_server_clock_decides_what_is_too_old(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $torso, [], '-31 days', '-31 days +1 hour'));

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
            new RecordWorkoutRequestDTO(self::ANA, self::WORKOUT_A, $torso, self::iso('-50 minutes'), self::iso('-2 minutes'), null, [])
        ));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame('la base se cayó', $thrown->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    #[Test]
    public function it_copies_the_entries_of_the_routine_with_the_marked_sets_their_reps_and_weight(): void
    {
        [$brazo, $curl, $press] = $this->anasArmRoutine();

        $result = $this->record(self::ANA, $brazo, [
            self::mark(0, 0, 'right', $curl, 9, 12.5),
            self::mark(1, 2, null, $press, null, 60),
            self::mark(0, 0, 'left', $curl, 10, 12.5),
            self::mark(1, 0, null, $press, 12),
        ]);

        $entries = $result->entries();
        self::assertCount(2, $entries);
        self::assertSame([$curl, 'Curl', true, 3, 8, 12, null], [
            $entries[0]->exerciseId(), $entries[0]->exerciseName(), $entries[0]->unilateral(),
            $entries[0]->sets(), $entries[0]->repsMin(), $entries[0]->repsMax(), $entries[0]->weightKg(),
        ]);
        self::assertSame(['0 left 10 12.5', '0 right 9 12.5'], self::sets($entries[0]));
        self::assertSame([$press, 'Press', false], [$entries[1]->exerciseId(), $entries[1]->exerciseName(), $entries[1]->unilateral()]);
        self::assertSame(['0 null 12 -', '2 null - 60'], self::sets($entries[1]));

        $stored = $this->workouts->latestByOwner(OwnerId::fromString(self::ANA), 10)[0];
        self::assertSame(['Curl', 'Press'], array_map(static fn(WorkoutEntry $e) => $e->exerciseName()->value(), $stored->entries()));
        self::assertSame([1250, 1250], array_map(static fn(CompletedSet $s) => $s->weight()?->hundredths(), $stored->entries()[0]->completedSets()));
        self::assertSame([null, 6000], array_map(static fn(CompletedSet $s) => $s->weight()?->hundredths(), $stored->entries()[1]->completedSets()));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function without_marked_sets_the_entries_are_copied_all_the_same(): void
    {
        [$brazo] = $this->anasArmRoutine();

        $entries = $this->record(self::ANA, $brazo)->entries();

        self::assertSame(['Curl', 'Press'], array_map(static fn(WorkoutEntryResponseDTO $e) => $e->exerciseName(), $entries));
        self::assertSame([[], []], [self::sets($entries[0]), self::sets($entries[1])]);
    }

    /** Los tipos y los rangos se miran antes de abrir la transacción, como el periodo. */
    #[Test]
    public function a_mark_with_wrong_values_is_client_input_checked_before_the_transaction(): void
    {
        [$brazo, $curl] = $this->anasArmRoutine();

        foreach ([
            'cero repeticiones'       => self::mark(0, 0, 'left', $curl, 0),
            'ciento una'              => self::mark(0, 0, 'left', $curl, 101),
            'cero kilos'              => self::mark(0, 0, 'left', $curl, 10, 0),
            'un peso negativo'        => self::mark(0, 0, 'left', $curl, 10, -5),
            'más de 1000 kg'          => self::mark(0, 0, 'left', $curl, 10, 1000.01),
            'tres decimales'          => self::mark(0, 0, 'left', $curl, 10, 12.125),
            'un lado que no existe'   => self::mark(0, 0, 'izquierda', $curl),
            '"both" como lado'        => self::mark(0, 0, 'both', $curl),
            'un ejercicio mal escrito' => self::mark(0, 0, 'left', 'no-es-un-uuid'),
        ] as $case => $mark) {
            $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $brazo, [$mark]));
            self::assertInstanceOf(InvalidInputException::class, $thrown, $case);
        }
        self::assertSame([], $this->transaction->calls());
        self::assertSame(0, $this->workouts->count());
    }

    /** La rutina cambió mientras se entrenaba (o el ejercicio pasó a unilateral): las casillas ya no cuadran. */
    #[Test]
    public function a_mark_that_does_not_fit_the_stored_routine_is_client_input_and_nothing_is_recorded(): void
    {
        [$brazo, $curl, $press] = $this->anasArmRoutine();

        foreach ([
            'otro ejercicio en esa entrada' => self::mark(1, 0, null, $curl),
            'una entrada que no existe'     => self::mark(2, 0, null, $press),
            'una serie que no existe'       => self::mark(1, 3, null, $press),
            'sin lado en un unilateral'     => self::mark(0, 0, null, $curl),
            'con lado en un bilateral'      => self::mark(1, 0, 'left', $press),
        ] as $case => $mark) {
            $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $brazo, [$mark]));
            self::assertInstanceOf(InvalidInputException::class, $thrown, $case);
        }
        $twice = $this->catchFrom(fn() => $this->record(self::ANA, $brazo, [self::mark(1, 0, null, $press), self::mark(1, 0, null, $press, 8)]));

        self::assertInstanceOf(InvalidInputException::class, $twice);
        self::assertSame(0, $this->workouts->count());
        self::assertSame(['begin', 'rollback'], array_slice($this->transaction->calls(), -2));
        self::assertNotContains('commit', $this->transaction->calls());
    }

    /** No debería pasar (la clave foránea no deja borrar un ejercicio que está en una rutina): es un dato roto. */
    #[Test]
    public function an_exercise_of_the_routine_that_cannot_be_loaded_is_corrupted_data(): void
    {
        [$brazo] = $this->anasArmRoutine();
        $lost = new class extends InMemoryExerciseRepository {
            public function findByIdsAndOwner(array $ids, OwnerId $ownerId): array
            {
                return array_slice(parent::findByIdsAndOwner($ids, $ownerId), 0, 1);
            }
        };
        foreach ($this->exercises->findAllByOwner(OwnerId::fromString(self::ANA)) as $exercise) $lost->save($exercise);

        $thrown = $this->catchFrom(fn() => $this->useCase(null, $lost)->execute(
            new RecordWorkoutRequestDTO(self::ANA, self::WORKOUT_A, $brazo, self::iso('-50 minutes'), self::iso('-2 minutes'), null, [])
        ));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame(0, $this->workouts->count());
    }

    /**
     * Los ejercicios se buscan como "de este dueño": uno ajeno no se copia nunca. Una rutina de Ana con un ejercicio
     * de Beto no puede existir (lo impide RoutineEntriesOfOwner); si existiera, sería un dato roto.
     */
    #[Test]
    public function an_exercise_of_another_owner_is_never_copied(): void
    {
        $betos = $this->storeExercise(self::BETO, 'Press de Beto');
        $routine = $this->storeRoutine(self::ANA, 'Rota', [$betos]);

        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $routine));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
        self::assertSame(0, $this->workouts->count());
    }

    #[Test]
    public function a_malformed_id_is_client_input_checked_before_the_transaction(): void
    {
        $torso = $this->anasRoutine();

        foreach (['no-es-un-uuid', strtoupper(self::WORKOUT_A), '3b241101-e2bb-4255-8caf-4136c566a962'] as $id) {
            $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $torso, [], '-50 minutes', '-2 minutes', $id));
            self::assertInstanceOf(InvalidInputException::class, $thrown, $id);
        }
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function a_version_below_the_first_is_client_input_checked_before_the_transaction(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $torso, [], '-50 minutes', '-2 minutes', self::WORKOUT_A, 0));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    /**
     * "Guardar de nuevo" tras perder la respuesta, o dos dispositivos que terminan la misma sesión: la segunda vez
     * devuelve la sesión que ya estaba, sin guardar otra ni cambiarla.
     */
    #[Test]
    public function finishing_again_with_the_same_id_returns_the_workout_already_recorded(): void
    {
        $torso = $this->anasRoutine();
        $first = $this->record(self::ANA, $torso, [], '-50 minutes', '-2 minutes');

        $again = $this->record(self::ANA, $torso, [], '-40 minutes', '-1 minutes');

        self::assertSame(1, $this->workouts->count());
        self::assertSame($first->id(), $again->id());
        self::assertSame($first->endedAt(), $again->endedAt());
        self::assertSame(['begin', 'commit', 'begin', 'commit'], $this->transaction->calls());
    }

    /** El id lo elige el cliente: uno que ya es de una sesión de otro usuario no se guarda ni se revela de quién es. */
    #[Test]
    public function an_id_already_used_by_a_workout_of_another_owner_is_client_input(): void
    {
        $this->record(self::ANA, $this->anasRoutine());
        $betos = $this->storeRoutine(self::BETO, 'Pierna', [$this->storeExercise(self::BETO, 'Sentadilla')]);

        $thrown = $this->catchFrom(fn() => $this->record(self::BETO, $betos));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->workouts->latestByOwner(OwnerId::fromString(self::BETO), 10));
        self::assertSame(['begin', 'rollback'], array_slice($this->transaction->calls(), -2));
    }

    #[Test]
    public function finishing_deletes_the_workout_in_progress_of_that_id_in_the_same_transaction(): void
    {
        $torso = $this->anasRoutine();
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $torso, 3);

        $this->record(self::ANA, $torso, [], '-50 minutes', '-2 minutes', self::WORKOUT_A, 3);

        self::assertNull($this->inProgressOf(self::ANA));
        self::assertSame(1, $this->workouts->count());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function if_saving_fails_the_workout_in_progress_is_kept(): void
    {
        $torso = $this->anasRoutine();
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $torso, 3);
        $failing = new class extends InMemoryWorkoutRepository {
            public function save(Workout $workout): void
            {
                throw new RuntimeException('la base se cayó');
            }
        };

        $thrown = $this->catchFrom(fn() => $this->useCase($failing)->execute(
            new RecordWorkoutRequestDTO(self::ANA, self::WORKOUT_A, $torso, self::iso('-50 minutes'), self::iso('-2 minutes'), 3, [])
        ));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    /** Otro dispositivo cambió la sesión en curso mientras este terminaba: este pide la sesión otra vez y la revisa. */
    #[Test]
    public function finishing_from_another_version_of_the_workout_in_progress_is_a_conflict(): void
    {
        $torso = $this->anasRoutine();
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $torso, 3);

        foreach (['una versión vieja' => 2, 'sin versión (nunca la subió)' => null] as $case => $version) {
            $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $torso, [], '-50 minutes', '-2 minutes', self::WORKOUT_A, $version));
            self::assertInstanceOf(WorkoutInProgressConflictException::class, $thrown, $case);
        }
        self::assertSame(0, $this->workouts->count());
        self::assertSame(3, $this->inProgressOf(self::ANA)?->version());
        self::assertNotContains('commit', $this->transaction->calls());
    }

    /** El dispositivo la había subido, pero ya no está: se descartó en otro dispositivo. Descartar gana. */
    #[Test]
    public function finishing_one_that_was_discarded_on_another_device_is_a_conflict(): void
    {
        $torso = $this->anasRoutine();

        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $torso, [], '-50 minutes', '-2 minutes', self::WORKOUT_A, 2));

        self::assertInstanceOf(WorkoutInProgressConflictException::class, $thrown);
        self::assertSame(0, $this->workouts->count());
    }

    /** Se empezó sin red y nunca se subió, mientras otro dispositivo tiene otra en curso: se guarda y la otra sigue. */
    #[Test]
    public function finishing_one_never_uploaded_leaves_the_other_workout_in_progress_alone(): void
    {
        $torso = $this->anasRoutine();
        $this->storeInProgress(self::WORKOUT_B, self::ANA, $torso, 4);

        $this->record(self::ANA, $torso, [], '-50 minutes', '-2 minutes', self::WORKOUT_A, null);

        $other = $this->inProgressOf(self::ANA);
        self::assertSame(1, $this->workouts->count());
        self::assertSame(self::WORKOUT_B, $other?->id()->value());
        self::assertSame(4, $other->version());
    }

    #[Test]
    public function the_workout_in_progress_of_that_id_must_be_of_the_same_routine(): void
    {
        $torso = $this->anasRoutine('Torso');
        $pierna = $this->anasRoutine('Pierna');
        $this->storeInProgress(self::WORKOUT_A, self::ANA, $torso, 3);

        $thrown = $this->catchFrom(fn() => $this->record(self::ANA, $pierna, [], '-50 minutes', '-2 minutes', self::WORKOUT_A, 3));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame(0, $this->workouts->count());
        self::assertNotNull($this->inProgressOf(self::ANA));
    }
}
