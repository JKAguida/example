<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Training\Application\DTO\CreateRoutineRequestDTO;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Application\Service\RoutineEntriesOfOwner;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;

final class CreateRoutine {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly RoutineEntriesOfOwner $entriesOfOwner,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws \App\Shared\Domain\Exception\InvalidInputException si un dato no cumple las reglas o algún ejercicio
     *         no es de quien crea la rutina
     * @throws \App\Training\Domain\Exception\RoutineNameAlreadyExistsException si ya tiene una rutina con ese nombre
     */
    public function execute(CreateRoutineRequestDTO $dto): RoutineResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        $name = RoutineName::create($dto->name());
        $entries = RoutineEntriesOfOwner::from($dto->entries());
        $routine = Routine::create(RoutineId::generate(), $ownerId, $name, $entries);

        $this->transactionManager->begin();
        try {
            // Dentro de la transacción: los ejercicios se comprueban y la rutina se guarda juntos.
            $exercises = $this->entriesOfOwner->exercisesOf($entries, $ownerId);
            $this->routineRepository->save($routine);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return RoutineResponseDTO::of($routine, $exercises);
    }
}
