<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\ValueObject\ExerciseProgressGroup;

/** El progreso de un ejercicio tal como sale hacia fuera: un punto por sesión, de la más vieja a la más nueva. */
final class ExerciseProgressResponseDTO {
    /** @param list<ExerciseProgressPointResponseDTO> $sessions */
    private function __construct(
        private readonly ?string $exerciseId,
        private readonly string $name,
        private readonly bool $unilateral,
        private readonly array $sessions,
    ){}

    public static function of(ExerciseProgressGroup $group):self {
        return new self(
            $group->exerciseId()?->value(),
            $group->name()->value(),
            $group->isUnilateral(),
            array_map(ExerciseProgressPointResponseDTO::of(...), $group->points()),
        );
    }

    /** null si el ejercicio se borró: entonces el grupo es el de su nombre */
    public function exerciseId():?string { return $this->exerciseId; }
    public function name():string { return $this->name; }
    public function unilateral():bool { return $this->unilateral; }
    /** @return list<ExerciseProgressPointResponseDTO> */
    public function sessions():array { return $this->sessions; }
}
