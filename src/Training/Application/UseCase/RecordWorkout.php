<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\RecordWorkoutRequestDTO;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Domain\Entity\Workout;
use App\Training\Application\Service\MarkedSetsFromRequest;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
use App\Training\Domain\Repository\WorkoutInProgressRepositoryInterface;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Guarda una sesión al pulsar "Terminar rutina". El id (generado al pulsar "Iniciar rutina"), el inicio, el fin y las
 * casillas marcadas los manda el navegador (puede no haber red en el gimnasio); aquí se comprueban las fechas contra
 * el reloj del servidor, que la rutina sea de quien entrena y que cada casilla cuadre con la rutina guardada. La sesión
 * copia las entradas de la rutina con el nombre de cada ejercicio y si es unilateral.
 *
 * Con la sesión en curso (para continuarla en otro dispositivo):
 *   - terminar con un id que ya es una sesión guardada del usuario devuelve esa sesión, sin guardar otra ("Guardar de
 *     nuevo" tras perder la respuesta, o dos dispositivos que terminan la misma);
 *   - si el usuario tiene guardada la sesión en curso de ese id, el dispositivo tiene que partir de su versión (si no,
 *     otro dispositivo la cambió: conflicto), y terminar la borra en la misma transacción;
 *   - si el dispositivo dice partir de una versión y la sesión en curso ya no está, se descartó en otro dispositivo:
 *     también es un conflicto (descartar gana);
 *   - una sesión que nunca se subió (sin versión) se guarda aunque haya otra en curso, que no se toca.
 */
final class RecordWorkout {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly ExerciseRepositoryInterface $exerciseRepository,
        private readonly WorkoutRepositoryInterface $workoutRepository,
        private readonly WorkoutInProgressRepositoryInterface $inProgressRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws InvalidInputException si el id, el periodo o la versión no valen, una casilla no vale o no cuadra con la
     *                               rutina, el id ya es de otro usuario, o la sesión en curso de ese id es de otra rutina
     * @throws RoutineNotFoundException si la rutina no es de quien entrena (ajena, inexistente o mal escrita)
     * @throws WorkoutInProgressConflictException si el dispositivo no parte de la sesión en curso guardada
     * @throws CorruptedPersistedDataException si un ejercicio de la rutina no se puede cargar
     */
    public function execute(RecordWorkoutRequestDTO $dto): WorkoutResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        // Los datos primero (400) y después el id de la rutina (404), como en las rutinas.
        if (!WorkoutId::isWellFormed($dto->workoutId())) throw new InvalidInputException("El id de la sesión no es un UUIDv7");
        $workoutId = WorkoutId::fromString($dto->workoutId());
        $period = WorkoutPeriod::create($dto->startedAt(), $dto->endedAt(), new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $version = $dto->version();
        if ($version !== null && $version < WorkoutInProgress::FIRST_VERSION) {
            throw new InvalidInputException("La versión de la sesión en curso empieza en " . WorkoutInProgress::FIRST_VERSION);
        }
        $marked = MarkedSetsFromRequest::read($dto->completedSets());
        if (!RoutineId::isWellFormed($dto->routineId())) throw new RoutineNotFoundException();
        $routineId = RoutineId::fromString($dto->routineId());

        $this->transactionManager->begin();
        try {
            $recorded = $this->workoutRepository->findByIdAndOwner($workoutId, $ownerId);
            if ($recorded !== null) {
                $this->transactionManager->commit();
                return WorkoutResponseDTO::of($recorded);
            }

            $inProgress = $this->inProgressRepository->findByOwner($ownerId);
            $ofThisId = $inProgress !== null && $inProgress->id()->equals($workoutId) ? $inProgress : null;
            if ($ofThisId !== null) {
                if (!$ofThisId->routineId()->equals($routineId)) {
                    throw new InvalidInputException("La sesión en curso de ese id es de otra rutina");
                }
                if ($version !== $ofThisId->version()) {
                    throw new WorkoutInProgressConflictException("Se terminó partiendo de otra versión de la sesión en curso");
                }
            } elseif ($version !== null) {
                throw new WorkoutInProgressConflictException("Se terminó una sesión en curso que ya no está guardada (se descartó)");
            }

            $routine = $this->routineRepository->findByIdAndOwner($routineId, $ownerId) ?? throw new RoutineNotFoundException();
            $exerciseIds = $routine->entries()->exerciseIds();
            $exercises = $this->exerciseRepository->findByIdsAndOwner($exerciseIds, $ownerId);
            // La clave foránea no deja borrar un ejercicio que está en una rutina: si falta uno, el dato está roto.
            if (count($exercises) !== count($exerciseIds)) {
                throw new CorruptedPersistedDataException("Una rutina guardada usa un ejercicio que no se encuentra entre los de su dueño");
            }
            $workout = Workout::record($workoutId, $routine, $exercises, $period, $marked);
            $this->workoutRepository->save($workout);
            if ($ofThisId !== null) $this->inProgressRepository->delete($ofThisId);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return WorkoutResponseDTO::of($workout);
    }
}
