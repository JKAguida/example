<?php

namespace App\Training\Application\UseCase;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Application\DTO\UpdateRoutineRequestDTO;
use App\Training\Application\Service\RoutineEntriesOfOwner;
use App\Training\Domain\Exception\RoutineNotFoundException;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;

/** Sustituye el nombre y la lista entera de una rutina: el cliente la manda completa. */
final class UpdateRoutine {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly RoutineEntriesOfOwner $entriesOfOwner,
        private readonly TransactionManagerInterface $transactionManager,
    ){}

    /**
     * @throws \App\Shared\Domain\Exception\InvalidInputException si un dato no cumple las reglas o algún ejercicio
     *         no es de quien la edita
     * @throws RoutineNotFoundException si el id no es de una rutina de quien la edita (ajena, inexistente o mal escrita)
     * @throws \App\Training\Domain\Exception\RoutineNameAlreadyExistsException si otra rutina suya ya usa ese nombre
     */
    public function execute(UpdateRoutineRequestDTO $dto): RoutineResponseDTO {
        $ownerId = OwnerId::fromString($dto->ownerId());
        // Los datos se validan antes de buscar nada: un 400 no depende de si el id existe.
        $name = RoutineName::create($dto->name());
        $entries = RoutineEntriesOfOwner::from($dto->entries());
        if (!RoutineId::isWellFormed($dto->routineId())) throw new RoutineNotFoundException();
        $routineId = RoutineId::fromString($dto->routineId());

        $this->transactionManager->begin();
        try {
            // También los ejercicios antes que la rutina, por la misma razón.
            $exercises = $this->entriesOfOwner->exercisesOf($entries, $ownerId);
            // "La rutina X de este dueño": una ajena no se llega a cargar.
            $routine = $this->routineRepository->findByIdAndOwner($routineId, $ownerId) ?? throw new RoutineNotFoundException();
            $routine->update($name, $entries);
            $this->routineRepository->save($routine);
            $this->transactionManager->commit();
        } catch (\Throwable $e) {
            $this->transactionManager->rollback();
            throw $e;
        }

        return RoutineResponseDTO::of($routine, $exercises);
    }
}
