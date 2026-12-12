<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\ValueObject\WorkoutEntry;

/** Una entrada de una sesión tal como sale hacia fuera: la copia de ese día y sus series hechas. */
final class WorkoutEntryResponseDTO {
    /** @param list<CompletedSetResponseDTO> $completedSets */
    private function __construct(
        private readonly ?string $exerciseId,
        private readonly string $exerciseName,
        private readonly bool $unilateral,
        private readonly int $sets,
        private readonly int $repsMin,
        private readonly int $repsMax,
        private readonly ?float $weightKg,
        private readonly array $completedSets,
    ){}

    public static function of(WorkoutEntry $entry):self {
        return new self(
            $entry->exerciseId()?->value(),
            $entry->exerciseName()->value(),
            $entry->isUnilateral(),
            $entry->sets()->value(),
            $entry->reps()->min(),
            $entry->reps()->max(),
            $entry->weight()?->kg(),
            array_map(CompletedSetResponseDTO::of(...), $entry->completedSets()),
        );
    }

    /** null si el ejercicio se borró después */
    public function exerciseId():?string { return $this->exerciseId; }
    public function exerciseName():string { return $this->exerciseName; }
    public function unilateral():bool { return $this->unilateral; }
    public function sets():int { return $this->sets; }
    public function repsMin():int { return $this->repsMin; }
    public function repsMax():int { return $this->repsMax; }
    public function weightKg():?float { return $this->weightKg; }
    /** @return list<CompletedSetResponseDTO> */
    public function completedSets():array { return $this->completedSets; }
}
