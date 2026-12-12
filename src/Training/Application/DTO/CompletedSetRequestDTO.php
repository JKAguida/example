<?php

namespace App\Training\Application\DTO;

/** Una casilla marcada, tal como la manda el navegador. Posiciones desde 0. */
final class CompletedSetRequestDTO {
    public function __construct(
        private readonly int $entry,
        private readonly int $set,
        private readonly ?string $side,
        private readonly string $exerciseId,
        private readonly ?int $reps,
        private readonly int|float|null $weightKg,
    ){}

    /** La posición de la entrada en la rutina */
    public function entry():int { return $this->entry; }
    public function set():int { return $this->set; }
    /** "left", "right" o null (ejercicio bilateral) */
    public function side():?string { return $this->side; }
    /** El ejercicio que el navegador tiene en esa entrada */
    public function exerciseId():string { return $this->exerciseId; }
    /** null si no se escribieron */
    public function reps():?int { return $this->reps; }
    /** En kilos; null si no se escribió */
    public function weightKg():int|float|null { return $this->weightKg; }
}
