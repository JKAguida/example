<?php

namespace App\Training\Domain\ValueObject;

/**
 * El progreso de un ejercicio: cómo se llama, si es unilateral y un punto por sesión en la que se marcó alguna serie
 * suya, de la más vieja a la más nueva. Un ejercicio borrado no tiene id (null): su grupo es el de su nombre.
 */
final class ExerciseProgressGroup {
    /** @param non-empty-list<ExerciseProgressPoint> $points */
    public function __construct(
        private readonly ?ExerciseId $exerciseId,
        private readonly ExerciseName $name,
        private readonly bool $unilateral,
        private readonly array $points,
    ){}

    /** null si el ejercicio se borró: entonces el grupo es el de su nombre */
    public function exerciseId() : ?ExerciseId { return $this->exerciseId; }
    /** El nombre que tenía en la última sesión en la que se hizo */
    public function name() : ExerciseName { return $this->name; }
    /** Si lo era en la última sesión en la que se hizo */
    public function isUnilateral() : bool { return $this->unilateral; }
    /** @return non-empty-list<ExerciseProgressPoint> de la sesión más vieja a la más nueva */
    public function points() : array { return $this->points; }
}
