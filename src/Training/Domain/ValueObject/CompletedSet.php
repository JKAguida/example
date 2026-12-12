<?php

namespace App\Training\Domain\ValueObject;

/**
 * Una serie marcada como hecha en una sesión: cuál (desde 0), de qué lado y, si se escribieron, cuántas
 * repeticiones. Que la serie exista y el lado cuadre con el ejercicio lo comprueba WorkoutEntry, que sabe
 * cuántas series había y si el ejercicio era unilateral.
 */
final class CompletedSet {
    public function __construct(
        private readonly int $setIndex,
        private readonly Side $side,
        private readonly ?RepCount $reps,
    ){}

    /** Desde 0: la primera serie es la 0 */
    public function setIndex() : int { return $this->setIndex; }
    public function side() : Side { return $this->side; }
    /** null si no se escribieron */
    public function reps() : ?RepCount { return $this->reps; }
}
