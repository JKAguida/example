<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * Una entrada de una sesión: la copia de la entrada de la rutina tal como era el día que se entrenó (el ejercicio
 * con su nombre y si era unilateral, las series, el rango de repeticiones y el peso planeados) y las series que se
 * marcaron. Es una copia para que el historial no cambie si la rutina o el ejercicio cambian; si el ejercicio se
 * borra, se queda sin id (null) pero con su nombre.
 *
 * Reglas de las series marcadas: la serie existe (de 0 a las planeadas menos una), el lado cuadra con el ejercicio
 * (izquierdo o derecho si es unilateral; Both si no) y ninguna está dos veces. Se guardan ordenadas por serie y, en
 * cada serie, la izquierda antes que la derecha (el orden en que se hacen).
 */
final class WorkoutEntry {
    /** @param list<CompletedSet> $completedSets */
    private function __construct(
        private readonly ?ExerciseId $exerciseId,
        private readonly ExerciseName $exerciseName,
        private readonly bool $unilateral,
        private readonly Sets $sets,
        private readonly RepRange $reps,
        private readonly ?Weight $weight,
        private readonly array $completedSets,
    ){}

    /**
     * @param list<CompletedSet> $completedSets en cualquier orden
     * @throws InvalidInputException si una serie marcada no cuadra con la entrada
     */
    public static function create(?ExerciseId $exerciseId, ExerciseName $exerciseName, bool $unilateral, Sets $sets, RepRange $reps, ?Weight $weight, array $completedSets) : self {
        $seen = [];
        foreach ($completedSets as $set) {
            $index = $set->setIndex();
            if ($index < 0 || $index >= $sets->value()) {
                throw new InvalidInputException("La serie $index no existe: la entrada tiene {$sets->value()}");
            }
            if ($unilateral && $set->side() === Side::Both) {
                throw new InvalidInputException("La serie $index es de un ejercicio unilateral y no dice el lado");
            }
            if (!$unilateral && $set->side() !== Side::Both) {
                throw new InvalidInputException("La serie $index es de un ejercicio bilateral y lleva lado");
            }
            $key = $index . '-' . $set->side()->value;
            if (isset($seen[$key])) throw new InvalidInputException("La serie $index está marcada dos veces");
            $seen[$key] = true;
        }
        usort($completedSets, static fn(CompletedSet $a, CompletedSet $b): int =>
            [$a->setIndex(), $a->side() === Side::Right] <=> [$b->setIndex(), $b->side() === Side::Right]);

        return new self($exerciseId, $exerciseName, $unilateral, $sets, $reps, $weight, $completedSets);
    }

    /**
     * @param list<CompletedSet> $completedSets
     * @throws CorruptedPersistedDataException si lo guardado no cumple las reglas
     */
    public static function fromStored(?ExerciseId $exerciseId, ExerciseName $exerciseName, bool $unilateral, Sets $sets, RepRange $reps, ?Weight $weight, array $completedSets) : self {
        try {
            return self::create($exerciseId, $exerciseName, $unilateral, $sets, $reps, $weight, $completedSets);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Una entrada de sesión guardada no cumple la regla de WorkoutEntry. Motivo: ", previous:$e);
        }
    }

    /** null si el ejercicio se borró después */
    public function exerciseId() : ?ExerciseId { return $this->exerciseId; }
    /** El nombre que tenía el ejercicio ese día */
    public function exerciseName() : ExerciseName { return $this->exerciseName; }
    /** Si lo era ese día: entonces las series eran por lado */
    public function isUnilateral() : bool { return $this->unilateral; }
    public function sets() : Sets { return $this->sets; }
    /** Las casillas que tenía ese día: las series planeadas, por dos si era unilateral (una por lado) */
    public function plannedSets() : int { return $this->sets->value() * ($this->unilateral ? 2 : 1); }
    public function reps() : RepRange { return $this->reps; }
    public function weight() : ?Weight { return $this->weight; }
    /** @return list<CompletedSet> por serie, y la izquierda antes que la derecha */
    public function completedSets() : array { return $this->completedSets; }
}
