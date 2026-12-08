<?php

namespace App\Training\Application\UseCase;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;

final class ListExercises {
    public function __construct(
        private readonly ExerciseRepositoryInterface $exerciseRepository,
    ){}

    /** @return list<ExerciseResponseDTO> los ejercicios de quien pregunta, por nombre */
    public function execute(string $strOwnerId): array {
        return array_map(
            static fn($exercise) => ExerciseResponseDTO::of($exercise),
            $this->exerciseRepository->findAllByOwner(OwnerId::fromString($strOwnerId)),
        );
    }
}
