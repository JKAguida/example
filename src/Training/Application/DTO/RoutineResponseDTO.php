<?php

namespace App\Training\Application\DTO;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;

/** Una rutina tal como sale hacia fuera: sin el dueño, que es siempre quien pregunta. */
final class RoutineResponseDTO {
    /** @param list<RoutineEntryResponseDTO> $entries */
    private function __construct(
        private readonly string $id,
        private readonly string $name,
        private readonly array $entries,
    ){}

    /**
     * @param array<string, Exercise> $exercisesById los ejercicios del dueño, por id
     * @throws CorruptedPersistedDataException si una entrada nombra un ejercicio que no está entre los del dueño:
     *         los casos de uso no lo permiten, así que solo puede venir de la base (que no comprueba el dueño)
     */
    public static function of(Routine $routine, array $exercisesById):self {
        $entries = [];
        foreach ($routine->entries()->all() as $entry) {
            $exercise = $exercisesById[$entry->exerciseId()->value()]
                ?? throw new CorruptedPersistedDataException("Una entrada de rutina guardada nombra un ejercicio que no es del dueño de la rutina");
            $entries[] = RoutineEntryResponseDTO::of($entry, $exercise);
        }
        return new self($routine->id()->value(), $routine->name()->value(), $entries);
    }

    public function id():string { return $this->id; }
    public function name():string { return $this->name; }
    /** @return list<RoutineEntryResponseDTO> en orden */
    public function entries():array { return $this->entries; }
}
