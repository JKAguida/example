<?php

namespace App\Training\Application\UseCase;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Training\Application\DTO\WorkoutInProgressResponseDTO;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\Repository\WorkoutInProgressRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * La sesión en curso de quien pregunta, para continuarla en este dispositivo, con el nombre de su rutina. Solo lee:
 * sin transacción.
 */
final class GetWorkoutInProgress {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly WorkoutInProgressRepositoryInterface $inProgressRepository,
    ){}

    /**
     * @return ?WorkoutInProgressResponseDTO null si no tiene ninguna
     * @throws CorruptedPersistedDataException si su rutina no está (la clave foránea se la habría llevado)
     */
    public function execute(string $strOwnerId): ?WorkoutInProgressResponseDTO {
        $ownerId = OwnerId::fromString($strOwnerId);
        $workout = $this->inProgressRepository->findByOwner($ownerId);
        if ($workout === null) return null;

        $routine = $this->routineRepository->findByIdAndOwner($workout->routineId(), $ownerId)
            ?? throw new CorruptedPersistedDataException("Una sesión en curso guardada es de una rutina que no está entre las de su dueño");

        return WorkoutInProgressResponseDTO::of($workout, $routine->name());
    }
}
