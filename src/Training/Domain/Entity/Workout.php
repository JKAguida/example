<?php

namespace App\Training\Domain\Entity;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;

/**
 * Una sesión de entrenamiento: cuándo se entrenó una rutina, de principio a fin. Es un agregado aparte de la
 * rutina: una rutina se edita y se borra, y su historial no debe cambiar con ella. Por eso copia el nombre de
 * la rutina al crearse, y si la rutina se borra la sesión se queda sin rutina (routineId null) pero con nombre.
 *
 * No cambia después de guardarse: no tiene métodos que la modifiquen.
 */
final class Workout {
    private function __construct(
        private readonly WorkoutId $id,
        private readonly OwnerId $ownerId,
        private readonly ?RoutineId $routineId,
        private readonly RoutineName $routineName,
        private readonly WorkoutPeriod $period,
    ){}

    /**
     * Una sesión nueva de esa rutina: el dueño es el de la rutina, así no puede ser de otro. El id lo genera
     * quien llama, como Routine::create().
     */
    public static function record(WorkoutId $id, Routine $routine, WorkoutPeriod $period) : self {
        return new self($id, $routine->ownerId(), $routine->id(), $routine->name(), $period);
    }

    public static function reconstitute(WorkoutId $id, OwnerId $ownerId, ?RoutineId $routineId, RoutineName $routineName, WorkoutPeriod $period) : self {
        return new self($id, $ownerId, $routineId, $routineName, $period);
    }

    public function id(): WorkoutId { return $this->id; }
    public function ownerId(): OwnerId { return $this->ownerId; }
    /** null si la rutina se borró después */
    public function routineId(): ?RoutineId { return $this->routineId; }
    /** El nombre que tenía la rutina al entrenarla */
    public function routineName(): RoutineName { return $this->routineName; }
    public function period(): WorkoutPeriod { return $this->period; }
}
