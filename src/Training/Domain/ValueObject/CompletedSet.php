<?php

namespace App\Training\Domain\ValueObject;

/**
 * Una serie marcada como hecha en una sesión: cuál (desde 0), de qué lado y, si se escribieron, cuántas
 * repeticiones y con cuánto peso. El peso es el que se levantó de verdad, que puede no ser el de la rutina; sin
 * peso (null) es peso corporal o que no se anotó. Que la serie exista y el lado cuadre con el ejercicio lo comprueba WorkoutEntry, que sabe
 * cuántas series había y si el ejercicio era unilateral.
 */
final class CompletedSet {
    public function __construct(
        private readonly int $setIndex,
        private readonly Side $side,
        private readonly ?RepCount $reps,
        private readonly ?Weight $weight,
    ){}

    /** Desde 0: la primera serie es la 0 */
    public function setIndex() : int { return $this->setIndex; }
    public function side() : Side { return $this->side; }
    /** null si no se escribieron */
    public function reps() : ?RepCount { return $this->reps; }
    /** null si no se escribió */
    public function weight() : ?Weight { return $this->weight; }
}
