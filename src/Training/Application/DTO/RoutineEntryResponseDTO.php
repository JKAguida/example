<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\ValueObject\RoutineEntry;

/**
 * Una entrada tal como sale hacia fuera: con el nombre, el enlace y si es unilateral el ejercicio, para pintarla
 * sin otra petición.
 */
final class RoutineEntryResponseDTO {
    private function __construct(
        private readonly string $exerciseId,
        private readonly string $exerciseName,
        private readonly ?string $exerciseVideoUrl,
        private readonly bool $exerciseUnilateral,
        private readonly int $sets,
        private readonly int $repsMin,
        private readonly int $repsMax,
        private readonly ?float $weightKg,
    ){}

    /** @param Exercise $exercise el de la entrada (quien llama ya comprobó que es ese y del mismo dueño) */
    public static function of(RoutineEntry $entry, Exercise $exercise):self {
        return new self(
            $exercise->id()->value(),
            $exercise->name()->value(),
            $exercise->videoUrl()?->value(),
            $exercise->isUnilateral(),
            $entry->sets()->value(),
            $entry->reps()->min(),
            $entry->reps()->max(),
            $entry->weight()?->kg(),
        );
    }

    public function exerciseId():string { return $this->exerciseId; }
    public function exerciseName():string { return $this->exerciseName; }
    public function exerciseVideoUrl():?string { return $this->exerciseVideoUrl; }
    /** Si lo es, las series de la entrada son por lado */
    public function exerciseUnilateral():bool { return $this->exerciseUnilateral; }
    public function sets():int { return $this->sets; }
    public function repsMin():int { return $this->repsMin; }
    public function repsMax():int { return $this->repsMax; }
    public function weightKg():?float { return $this->weightKg; }
}
