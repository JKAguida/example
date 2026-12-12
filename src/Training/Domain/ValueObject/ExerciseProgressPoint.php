<?php

namespace App\Training\Domain\ValueObject;
use App\Training\Domain\Entity\Workout;
use DateTimeImmutable;

/**
 * Lo que se hizo de un ejercicio en una sesión, calculado en el momento (no se guarda):
 * - las series hechas: las casillas marcadas, y cada lado de un unilateral cuenta;
 * - las repeticiones: la suma de las anotadas (una serie sin repeticiones suma 0);
 * - el peso máximo: el mayor de las series marcadas, o null si ninguna lleva peso;
 * - el volumen: la suma de repeticiones × peso de las series que tienen las dos cosas, en centésimas de kilo (un
 *   entero, como Weight: 10 × 0,1 kg tres veces son 300 centésimas justas). null si ninguna serie tiene las dos.
 *
 * Si el ejercicio sale varias veces en la rutina de esa sesión, todas sus entradas se suman en este punto.
 */
final class ExerciseProgressPoint {
    private function __construct(
        private readonly WorkoutId $workoutId,
        private readonly DateTimeImmutable $startedAt,
        private readonly int $setsDone,
        private readonly int $totalReps,
        private readonly ?Weight $maxWeight,
        private readonly ?int $volumeHundredths,
    ){}

    /** @param list<WorkoutEntry> $entries las entradas de ese ejercicio en esa sesión */
    public static function of(Workout $workout, array $entries) : self {
        $done = 0;
        $reps = 0;
        $max = null;
        $volume = null;
        foreach ($entries as $entry) {
            foreach ($entry->completedSets() as $set) {
                $done++;
                $setReps = $set->reps()?->value();
                $weight = $set->weight();
                $reps += $setReps ?? 0;
                if ($weight !== null && ($max === null || $weight->hundredths() > $max->hundredths())) $max = $weight;
                if ($setReps !== null && $weight !== null) $volume = ($volume ?? 0) + $setReps * $weight->hundredths();
            }
        }

        return new self($workout->id(), $workout->period()->startedAt(), $done, $reps, $max, $volume);
    }

    public function workoutId() : WorkoutId { return $this->workoutId; }
    public function startedAt() : DateTimeImmutable { return $this->startedAt; }
    /** Las casillas marcadas: cada lado de un unilateral cuenta */
    public function setsDone() : int { return $this->setsDone; }
    /** Las repeticiones anotadas; las series sin repeticiones suman 0 */
    public function totalReps() : int { return $this->totalReps; }
    /** null si ninguna serie marcada lleva peso */
    public function maxWeight() : ?Weight { return $this->maxWeight; }
    /** Repeticiones × peso en centésimas de kilo; null si ninguna serie tiene repeticiones y peso a la vez */
    public function volumeHundredths() : ?int { return $this->volumeHundredths; }
}
