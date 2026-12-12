<?php

namespace App\Training\Domain\ValueObject;
use App\Training\Domain\Entity\Workout;

/**
 * El progreso de cada ejercicio de una persona, calculado en el momento (no se guarda). Reglas:
 * - Se agrupa por ejercicio (su id). Las entradas sin id (el ejercicio se borró) se agrupan por el nombre que tenían,
 *   y un grupo por nombre nunca se mezcla con uno por id, aunque se llamen igual (se borró "Curl" y se creó otro).
 * - Un punto por sesión en la que se marcó al menos una serie del ejercicio (ExerciseProgressPoint). Si sale dos
 *   veces en la rutina de esa sesión, sus entradas se suman en un solo punto. Las sesiones sin entradas (de antes de
 *   guardar las series) no aportan nada, y un ejercicio sin ningún punto no sale.
 * - El nombre y si es unilateral son los de la última sesión del grupo: la más reciente con un punto. Una sesión
 *   posterior en la que estaba en la rutina pero no se marcó ninguna serie no cuenta.
 * - Orden: los ejercicios por nombre sin distinguir mayúsculas y, a igual nombre, los que tienen id antes que los
 *   borrados; los puntos, de la sesión más vieja a la más nueva (por inicio y, a igual inicio, por id de sesión).
 */
final class ExerciseProgress {
    /** @param list<ExerciseProgressGroup> $groups */
    private function __construct(private readonly array $groups) {}

    /** @param list<Workout> $workouts todas las sesiones de la persona, en cualquier orden */
    public static function of(array $workouts) : self {
        usort($workouts, static fn(Workout $a, Workout $b): int =>
            [$a->period()->startedAt(), $a->id()->value()] <=> [$b->period()->startedAt(), $b->id()->value()]);

        /** @var array<string, array{latest: WorkoutEntry, points: non-empty-list<ExerciseProgressPoint>}> $byKey */
        $byKey = [];
        foreach ($workouts as $workout) {
            /** @var array<string, non-empty-list<WorkoutEntry>> $entriesByKey */
            $entriesByKey = [];
            foreach ($workout->entries() as $entry) {
                if ($entry->completedSets() === []) continue;
                $entriesByKey[self::keyOf($entry)][] = $entry;
            }
            foreach ($entriesByKey as $key => $entries) {
                // De la más vieja a la más nueva: la última que pasa por aquí es la más reciente.
                $byKey[$key] = [
                    'latest' => $entries[0],
                    'points' => [...($byKey[$key]['points'] ?? []), ExerciseProgressPoint::of($workout, $entries)],
                ];
            }
        }

        $sortable = [];
        foreach ($byKey as $key => $group) {
            $latest = $group['latest'];
            $sortable[] = [
                // A igual nombre, los que tienen id primero (false < true). La clave ya lo haría ("id:" < "name:"),
                // pero eso sería una casualidad del alfabeto. Y la clave al final, con el id o el nombre exacto,
                // deja el orden fijo cuando todo lo demás empata.
                'order' => [mb_strtolower($latest->exerciseName()->value(), 'UTF-8'), $latest->exerciseId() === null, (string) $key],
                'group' => new ExerciseProgressGroup($latest->exerciseId(), $latest->exerciseName(), $latest->isUnilateral(), $group['points']),
            ];
        }
        usort($sortable, static fn(array $a, array $b): int => $a['order'] <=> $b['order']);

        return new self(array_column($sortable, 'group'));
    }

    /** El grupo de una entrada: su ejercicio o, si se borró, su nombre. Los prefijos impiden que se mezclen. */
    private static function keyOf(WorkoutEntry $entry) : string {
        $id = $entry->exerciseId();
        return $id === null ? 'name:' . $entry->exerciseName()->value() : 'id:' . $id->value();
    }

    /** @return list<ExerciseProgressGroup> por nombre, sin distinguir mayúsculas */
    public function groups() : array { return $this->groups; }
}
