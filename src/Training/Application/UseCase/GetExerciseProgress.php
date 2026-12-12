<?php

namespace App\Training\Application\UseCase;
use App\Training\Application\DTO\ExerciseProgressResponseDTO;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseProgress;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * El progreso de cada ejercicio de quien pregunta, con todo su historial (no las 50 sesiones del listado). Se calcula
 * en cada petición (no se guarda). Solo lee: sin transacción.
 */
final class GetExerciseProgress {
    public function __construct(
        private readonly WorkoutRepositoryInterface $workoutRepository,
    ){}

    /** @return list<ExerciseProgressResponseDTO> por nombre de ejercicio */
    public function execute(string $strOwnerId): array {
        $workouts = $this->workoutRepository->allByOwner(OwnerId::fromString($strOwnerId));

        return array_map(ExerciseProgressResponseDTO::of(...), ExerciseProgress::of($workouts)->groups());
    }
}
