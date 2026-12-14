<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\SaveWorkoutInProgressRequestDTO;
use App\Training\Application\DTO\WorkoutInProgressResponseDTO;
use App\Training\Application\Service\MarkedSetsFromRequest;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Exception\WorkoutAlreadyFinishedException;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\Repository\WorkoutInProgressRepositoryInterface;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutStart;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Guarda la sesión en curso que manda un dispositivo, para continuarla en otro. Llega entera (id, rutina, inicio y
 * todas las casillas) con la versión de la que parte el dispositivo: null si todavía no la ha subido nunca.
 *
 *   - ese id ya es una sesión terminada del usuario: WORKOUT_FINISHED, sea cual sea la versión (se terminó en otro
 *     dispositivo y ya no se puede continuar);
 *   - no hay ninguna en curso y no trae versión: se crea, con la versión 1;
 *   - es la guardada y trae su versión: se sustituyen las casillas y sube la versión (el inicio es el de la primera
 *     vez);
 *   - cualquier otro caso es un conflicto (WORKOUT_CONFLICT): otro dispositivo la cambió, se descartó, o hay otra en
 *     curso. El dispositivo pide la sesión en curso y sigue desde ahí.
 */
final class SaveWorkoutInProgress {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly WorkoutRepositoryInterface $workoutRepository,
        private readonly WorkoutInProgressRepositoryInterface $inProgressRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws InvalidInputException si el id, el inicio, la versión o una casilla no valen, el id ya lo usa otro
     *                               usuario, o la sesión guardada es de otra rutina
     * @throws RoutineNotFoundException si la rutina no es de quien entrena (ajena, inexistente o mal escrita)
     * @throws WorkoutAlreadyFinishedException si ese id ya es una sesión terminada del usuario
     * @throws WorkoutInProgressConflictException si el dispositivo no parte de lo guardado
     */
    public function execute(SaveWorkoutInProgressRequestDTO $dto): WorkoutInProgressResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        // Los datos primero (400) y después el id de la rutina (404), como en RecordWorkout.
        if (!WorkoutId::isWellFormed($dto->workoutId())) throw new InvalidInputException("El id de la sesión no es un UUIDv7");
        $workoutId = WorkoutId::fromString($dto->workoutId());
        $startedAt = WorkoutStart::create($dto->startedAt(), new DateTimeImmutable('now', new DateTimeZone('UTC')));
        $version = $dto->version();
        if ($version !== null && $version < WorkoutInProgress::FIRST_VERSION) {
            throw new InvalidInputException("La versión de la sesión en curso empieza en " . WorkoutInProgress::FIRST_VERSION);
        }
        $marked = MarkedSetsFromRequest::read($dto->completedSets());
        if (!RoutineId::isWellFormed($dto->routineId())) throw new RoutineNotFoundException();
        $routineId = RoutineId::fromString($dto->routineId());

        $this->transactionManager->begin();
        try {
            if ($this->workoutRepository->findByIdAndOwner($workoutId, $ownerId) !== null) {
                throw new WorkoutAlreadyFinishedException();
            }
            $routine = $this->routineRepository->findByIdAndOwner($routineId, $ownerId) ?? throw new RoutineNotFoundException();
            $saved = $this->inProgressRepository->findByOwner($ownerId);

            if ($saved === null) {
                if ($version !== null) {
                    throw new WorkoutInProgressConflictException("El dispositivo parte de una sesión en curso que ya no está guardada (se descartó)");
                }
                $workout = WorkoutInProgress::start($workoutId, $routine, $startedAt, $marked);
                $this->inProgressRepository->add($workout);
            } else {
                if (!$saved->id()->equals($workoutId)) {
                    throw new WorkoutInProgressConflictException("El usuario ya tiene otra sesión en curso");
                }
                if (!$saved->routineId()->equals($routineId)) {
                    throw new InvalidInputException("La sesión en curso guardada es de otra rutina");
                }
                if ($version !== $saved->version()) {
                    throw new WorkoutInProgressConflictException("El dispositivo parte de otra versión de la sesión en curso");
                }
                $saved->replaceMarks($marked);
                if (!$this->inProgressRepository->update($saved, $version)) {
                    throw new WorkoutInProgressConflictException("Otra petición cambió la sesión en curso a la vez");
                }
                $workout = $saved;
            }
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return WorkoutInProgressResponseDTO::of($workout, $routine->name());
    }
}
