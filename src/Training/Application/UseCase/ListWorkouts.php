<?php

namespace App\Training\Application\UseCase;
use App\Training\Application\DTO\WorkoutResponseDTO;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * Las últimas sesiones de quien pregunta. Sin paginar: la página de entrenar enseña las últimas de una rutina, y
 * una página de historial completo queda para después.
 */
final class ListWorkouts {
    public const LIMIT = 50;

    public function __construct(
        private readonly WorkoutRepositoryInterface $workoutRepository,
    ){}

    /** @return list<WorkoutResponseDTO> de la más reciente a la más antigua */
    public function execute(string $strOwnerId): array {
        $workouts = $this->workoutRepository->latestByOwner(OwnerId::fromString($strOwnerId), self::LIMIT);

        return array_map(WorkoutResponseDTO::of(...), $workouts);
    }
}
