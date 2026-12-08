<?php

namespace App\Training\Domain\ValueObject;

/**
 * Una entrada de rutina: qué ejercicio, cuántas series, qué rango de repeticiones y, si lo hay, qué peso
 * (null es peso corporal). Nombra el ejercicio por su id: el ejercicio es otro agregado. Que sea del mismo
 * dueño que la rutina lo comprueba el caso de uso, que es quien puede preguntar al repositorio.
 */
final class RoutineEntry {
    public function __construct(
        private readonly ExerciseId $exerciseId,
        private readonly Sets $sets,
        private readonly RepRange $reps,
        private readonly ?Weight $weight,
    ){}

    public function exerciseId() : ExerciseId { return $this->exerciseId; }
    public function sets() : Sets { return $this->sets; }
    public function reps() : RepRange { return $this->reps; }
    public function weight() : ?Weight { return $this->weight; }
}
