<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\ValueObject\CompletedSet;
use App\Training\Domain\ValueObject\Side;

/** Una serie hecha tal como sale hacia fuera: el lado como lo manda el cliente ("left", "right" o null). */
final class CompletedSetResponseDTO {
    private function __construct(
        private readonly int $set,
        private readonly ?string $side,
        private readonly ?int $reps,
        private readonly ?float $weightKg,
    ){}

    public static function of(CompletedSet $set):self {
        return new self($set->setIndex(), $set->side() === Side::Both ? null : $set->side()->value, $set->reps()?->value(), $set->weight()?->kg());
    }

    public function set():int { return $this->set; }
    public function side():?string { return $this->side; }
    public function reps():?int { return $this->reps; }
    public function weightKg():?float { return $this->weightKg; }
}
