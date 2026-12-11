<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\Entity\Exercise;

/** Un ejercicio tal como sale hacia fuera: sin el dueño, que es siempre quien pregunta. */
final class ExerciseResponseDTO {
    private function __construct(
        private readonly string $id,
        private readonly string $name,
        private readonly ?string $notes,
        private readonly ?string $videoUrl,
        private readonly bool $unilateral,
    ){}

    public static function of(Exercise $exercise):self {
        return new self(
            $exercise->id()->value(),
            $exercise->name()->value(),
            $exercise->notes()?->value(),
            $exercise->videoUrl()?->value(),
            $exercise->isUnilateral(),
        );
    }

    public function id():string { return $this->id; }
    public function name():string { return $this->name; }
    public function notes():?string { return $this->notes; }
    public function videoUrl():?string { return $this->videoUrl; }
    public function unilateral():bool { return $this->unilateral; }
}
