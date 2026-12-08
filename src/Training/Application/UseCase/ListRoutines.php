<?php

namespace App\Training\Application\UseCase;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;

/** Todas las rutinas de quien pregunta, con sus entradas y, en cada una, el nombre y el enlace del ejercicio. */
final class ListRoutines {
    public function __construct(
        private readonly RoutineRepositoryInterface $routineRepository,
        private readonly ExerciseRepositoryInterface $exerciseRepository,
    ){}

    /**
     * @return list<RoutineResponseDTO> por nombre
     * @throws \App\Shared\Domain\Exception\CorruptedPersistedDataException si una entrada nombra un ejercicio ajeno
     */
    public function execute(string $strOwnerId): array {
        $ownerId = OwnerId::fromString($strOwnerId);
        $routines = $this->routineRepository->findAllByOwner($ownerId);
        if ($routines === []) return [];

        // Dos consultas en total, no una por rutina: los ejercicios del dueño se leen una vez.
        $exercisesById = [];
        foreach ($this->exerciseRepository->findAllByOwner($ownerId) as $exercise) {
            $exercisesById[$exercise->id()->value()] = $exercise;
        }

        return array_map(static fn($routine) => RoutineResponseDTO::of($routine, $exercisesById), $routines);
    }
}
