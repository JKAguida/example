<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Training\Application\DTO\DeleteRoutineRequestDTO;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;

/** Borra una rutina con sus entradas. Los ejercicios se quedan: son de "Mis ejercicios". */
final class DeleteRoutine {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /** @throws RoutineNotFoundException si el id no es de una rutina de quien la borra (ajena, inexistente o mal escrita) */
    public function execute(DeleteRoutineRequestDTO $dto): void {
        $ownerId = OwnerId::fromString($dto->ownerId());
        if (!RoutineId::isWellFormed($dto->routineId())) throw new RoutineNotFoundException();
        $routineId = RoutineId::fromString($dto->routineId());

        $this->transactionManager->begin();
        try {
            $routine = $this->routineRepository->findByIdAndOwner($routineId, $ownerId) ?? throw new RoutineNotFoundException();
            $this->routineRepository->delete($routine);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }
    }
}
