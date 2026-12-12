<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\CompletedSetRequestDTO;
use App\Training\Application\DTO\RecordWorkoutRequestDTO;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepCount;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\Weight;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Guarda una sesión de entrenamiento al pulsar "Terminar rutina". El inicio, el fin y las casillas marcadas los
 * manda el navegador (puede no haber red en el gimnasio); aquí se comprueban las fechas contra el reloj del
 * servidor, que la rutina sea de quien entrena y que cada casilla cuadre con la rutina guardada. La sesión copia las
 * entradas de la rutina con el nombre de cada ejercicio y si es unilateral.
 */
final class RecordWorkout {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly ExerciseRepositoryInterface $exerciseRepository,
        private readonly WorkoutRepositoryInterface $workoutRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws InvalidInputException si el periodo no tiene sentido o una casilla no vale o no cuadra con la rutina
     * @throws RoutineNotFoundException si la rutina no es de quien entrena (ajena, inexistente o mal escrita)
     * @throws CorruptedPersistedDataException si un ejercicio de la rutina no se puede cargar
     */
    public function execute(RecordWorkoutRequestDTO $dto): WorkoutResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        // Los datos primero (400) y después el id (404), como en las rutinas.
        $period = WorkoutPeriod::create($dto->startedAt(), $dto->endedAt(), new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $marked = array_map(self::marked(...), $dto->completedSets());
        if (!RoutineId::isWellFormed($dto->routineId())) throw new RoutineNotFoundException();
        $routineId = RoutineId::fromString($dto->routineId());

        $this->transactionManager->begin();
        try {
            $routine = $this->routineRepository->findByIdAndOwner($routineId, $ownerId) ?? throw new RoutineNotFoundException();
            $exerciseIds = $routine->entries()->exerciseIds();
            $exercises = $this->exerciseRepository->findByIdsAndOwner($exerciseIds, $ownerId);
            // La clave foránea no deja borrar un ejercicio que está en una rutina: si falta uno, el dato está roto.
            if (count($exercises) !== count($exerciseIds)) {
                throw new CorruptedPersistedDataException("Una rutina guardada usa un ejercicio que no se encuentra entre los de su dueño");
            }
            $workout = Workout::record(WorkoutId::generate(), $routine, $exercises, $period, $marked);
            $this->workoutRepository->save($workout);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return WorkoutResponseDTO::of($workout);
    }

    /**
     * Tipos y rangos de una casilla, antes de abrir la transacción. Que cuadre con la rutina lo mira Workout::record().
     *
     * @throws InvalidInputException
     */
    private static function marked(CompletedSetRequestDTO $set): MarkedSet {
        if (!ExerciseId::isWellFormed($set->exerciseId())) {
            throw new InvalidInputException("Una casilla no dice bien de qué ejercicio es");
        }
        $reps = $set->reps() === null ? null : RepCount::create($set->reps());
        $weight = $set->weightKg() === null ? null : Weight::fromKg($set->weightKg());

        return new MarkedSet($set->entry(), ExerciseId::fromString($set->exerciseId()), new CompletedSet($set->set(), Side::fromRequest($set->side()), $reps, $weight));
    }
}
