<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Training\Application\DTO\DeleteExerciseRequestDTO;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * Borra un ejercicio de quien lo pide. Lleva transacción aunque hoy solo borre una fila: con las rutinas
 * (entrega 2) mirará antes si alguna lo usa, y esa comprobación y el borrado tienen que ir juntos.
 */
final class DeleteExercise {
    public function __construct(
        private readonly ExerciseRepositoryInterface $exerciseRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /** @throws ExerciseNotFoundException si el id no es de un ejercicio de quien lo pide (ajeno, inexistente o mal escrito) */
    public function execute(DeleteExerciseRequestDTO $dto): void {
        $ownerId = OwnerId::fromString($dto->ownerId());
        if (!ExerciseId::isWellFormed($dto->exerciseId())) throw new ExerciseNotFoundException();
        $exerciseId = ExerciseId::fromString($dto->exerciseId());

        $this->transactionManager->begin();
        try {
            $exercise = $this->exerciseRepository->findByIdAndOwner($exerciseId, $ownerId) ?? throw new ExerciseNotFoundException();
            $this->exerciseRepository->delete($exercise);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
