<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Training\Application\DTO\RecordWorkoutRequestDTO;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Guarda una sesión de entrenamiento al pulsar "Terminar rutina". El inicio y el fin los mide el navegador (puede
 * no haber red en el gimnasio); aquí se comprueban contra el reloj del servidor y se mira que la rutina sea de
 * quien entrena.
 */
final class RecordWorkout {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly WorkoutRepositoryInterface $workoutRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws \App\Shared\Domain\Exception\InvalidInputException si el periodo no tiene sentido
     * @throws RoutineNotFoundException si la rutina no es de quien entrena (ajena, inexistente o mal escrita)
     */
    public function execute(RecordWorkoutRequestDTO $dto): WorkoutResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        // Los datos primero (400) y después el id (404), como en las rutinas.
        $period = WorkoutPeriod::create($dto->startedAt(), $dto->endedAt(), new DateTimeImmutable('now', new DateTimeZone('UTC')));
        if (!RoutineId::isWellFormed($dto->routineId())) throw new RoutineNotFoundException();
        $routineId = RoutineId::fromString($dto->routineId());

        $this->transactionManager->begin();
        try {
            $routine = $this->routineRepository->findByIdAndOwner($routineId, $ownerId) ?? throw new RoutineNotFoundException();
            $workout = Workout::record(WorkoutId::generate(), $routine, $period);
            $this->workoutRepository->save($workout);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return WorkoutResponseDTO::of($workout);
    }
}
