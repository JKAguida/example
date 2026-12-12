<?php

namespace App\Training\Domain\Entity;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\WorkoutEntry;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;

/**
 * Una sesión de entrenamiento: cuándo se entrenó una rutina, de principio a fin, y qué series se hicieron. Es un
 * agregado aparte de la rutina: una rutina se edita y se borra, y su historial no debe cambiar con ella. Por eso
 * copia al crearse el nombre de la rutina y sus entradas (con el nombre del ejercicio y si era unilateral). Si la
 * rutina se borra, la sesión se queda sin rutina (routineId null) pero con su nombre.
 *
 * No cambia después de guardarse: no tiene métodos que la modifiquen.
 */
final class Workout {
    /** @param list<WorkoutEntry> $entries */
    private function __construct(
        private readonly WorkoutId $id,
        private readonly OwnerId $ownerId,
        private readonly ?RoutineId $routineId,
        private readonly RoutineName $routineName,
        private readonly WorkoutPeriod $period,
        private readonly array $entries,
    ){}

    /**
     * Una sesión nueva de esa rutina: el dueño es el de la rutina, así no puede ser de otro. El id lo genera
     * quien llama, como Routine::create().
     *
     * Cada casilla marcada dice en qué entrada está y de qué ejercicio cree el navegador que es: tiene que cuadrar
     * con la rutina guardada. Si no (la rutina se editó mientras se entrenaba, o el ejercicio cambió de tipo), es
     * un error del cliente.
     *
     * @param list<Exercise> $exercises los ejercicios de la rutina (todos), para copiar su nombre y si son unilaterales
     * @param list<MarkedSet> $marked las casillas marcadas, en cualquier orden
     * @throws InvalidInputException si una casilla no cuadra con la rutina
     * @throws \LogicException si falta alguno de los ejercicios de la rutina (un error de quien llama)
     */
    public static function record(WorkoutId $id, Routine $routine, array $exercises, WorkoutPeriod $period, array $marked) : self {
        $routineEntries = $routine->entries()->all();
        $setsByEntry = [];
        foreach ($marked as $i => $mark) {
            $position = $mark->entry();
            $entry = $routineEntries[$position] ?? throw new InvalidInputException("La casilla $i es de la entrada $position, que la rutina no tiene");
            if (!$entry->exerciseId()->equals($mark->exerciseId())) {
                throw new InvalidInputException("La casilla $i no es del ejercicio que la rutina tiene en la entrada $position");
            }
            $setsByEntry[$position][] = $mark->set();
        }

        $byId = [];
        foreach ($exercises as $exercise) $byId[$exercise->id()->value()] = $exercise;
        $entries = [];
        foreach ($routineEntries as $position => $entry) {
            $exercise = $byId[$entry->exerciseId()->value()]
                ?? throw new \LogicException("Falta el ejercicio de la entrada $position: hay que pasar todos los de la rutina");
            try {
                $entries[] = WorkoutEntry::create(
                    $entry->exerciseId(), $exercise->name(), $exercise->isUnilateral(),
                    $entry->sets(), $entry->reps(), $entry->weight(), $setsByEntry[$position] ?? [],
                );
            } catch (InvalidInputException $e) {
                // Sin encadenar la original: el mensaje ya la copia, y en el log saldría dos veces.
                throw new InvalidInputException("Entrada $position: " . $e->getMessage());
            }
        }

        return new self($id, $routine->ownerId(), $routine->id(), $routine->name(), $period, $entries);
    }

    /** @param list<WorkoutEntry> $entries vacía en las sesiones guardadas antes de que se guardaran las series */
    public static function reconstitute(WorkoutId $id, OwnerId $ownerId, ?RoutineId $routineId, RoutineName $routineName, WorkoutPeriod $period, array $entries) : self {
        return new self($id, $ownerId, $routineId, $routineName, $period, $entries);
    }

    public function id(): WorkoutId { return $this->id; }
    public function ownerId(): OwnerId { return $this->ownerId; }
    /** null si la rutina se borró después */
    public function routineId(): ?RoutineId { return $this->routineId; }
    /** El nombre que tenía la rutina al entrenarla */
    public function routineName(): RoutineName { return $this->routineName; }
    public function period(): WorkoutPeriod { return $this->period; }
    /** @return list<WorkoutEntry> en el orden de la rutina ese día */
    public function entries(): array { return $this->entries; }
}
