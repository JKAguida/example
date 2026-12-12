<?php

namespace App\Training\Domain\ValueObject;

/**
 * Una casilla que el navegador dice haber marcado: en qué entrada de la rutina (posición, desde 0), de qué
 * ejercicio cree que es esa entrada, y la serie. Workout::record() la contrasta con la rutina guardada: si la
 * rutina cambió mientras se entrenaba, no cuadra.
 */
final class MarkedSet {
    public function __construct(
        private readonly int $entry,
        private readonly ExerciseId $exerciseId,
        private readonly CompletedSet $set,
    ){}

    public function entry() : int { return $this->entry; }
    public function exerciseId() : ExerciseId { return $this->exerciseId; }
    public function set() : CompletedSet { return $this->set; }
}
