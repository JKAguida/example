<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\Side;

/**
 * Una casilla de una sesión en curso tal como sale hacia fuera: la misma forma que la manda el navegador (posiciones
 * desde 0, el lado "left", "right" o null), para que otro dispositivo la pinte sin traducirla.
 */
final class MarkedSetResponseDTO {
    private function __construct(
        private readonly int $entry,
        private readonly int $set,
        private readonly ?string $side,
        private readonly string $exerciseId,
        private readonly ?int $reps,
        private readonly ?float $weightKg,
    ){}

    public static function of(MarkedSet $mark):self {
        $set = $mark->set();
        return new self(
            $mark->entry(), $set->setIndex(), $set->side() === Side::Both ? null : $set->side()->value,
            $mark->exerciseId()->value(), $set->reps()?->value(), $set->weight()?->kg(),
        );
    }

    public function entry():int { return $this->entry; }
    public function set():int { return $this->set; }
    public function side():?string { return $this->side; }
    public function exerciseId():string { return $this->exerciseId; }
    public function reps():?int { return $this->reps; }
    public function weightKg():?float { return $this->weightKg; }
}
