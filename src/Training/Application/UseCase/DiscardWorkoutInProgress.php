<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Application\DTO\DiscardWorkoutInProgressRequestDTO;
use App\Training\Domain\Repository\WorkoutInProgressRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\WorkoutId;

/**
 * Descarta la sesión en curso ("Descartar sesión"): no se guarda nada. Idempotente, como cerrar sesión: si ya no está,
 * o la guardada tiene otro id (se empezó otra después en otro dispositivo), no toca nada y no falla.
 */
final class DiscardWorkoutInProgress {
    public function __construct(
        private readonly WorkoutInProgressRepositoryInterface $inProgressRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /** @throws InvalidInputException si el id no es un UUIDv7 */
    public function execute(DiscardWorkoutInProgressRequestDTO $dto): void {
        $ownerId = OwnerId::fromString($dto->ownerId());
        if (!WorkoutId::isWellFormed($dto->workoutId())) throw new InvalidInputException("El id de la sesión no es un UUIDv7");
        $workoutId = WorkoutId::fromString($dto->workoutId());

        $this->transactionManager->begin();
        try {
            $saved = $this->inProgressRepository->findByOwner($ownerId);
            if ($saved !== null && $saved->id()->equals($workoutId)) $this->inProgressRepository->delete($saved);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
