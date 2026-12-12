<?php

namespace App\Training\Domain\Repository;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\OwnerId;

/** Las sesiones de entrenamiento. Solo se guardan y se listan: una sesión guardada no cambia. */
interface WorkoutRepositoryInterface {
    /** Guarda una sesión nueva. Va dentro de la transacción de quien llama. */
    public function save(Workout $workout):void;

    /**
     * Las últimas sesiones del dueño, de la más reciente a la más antigua (por inicio).
     *
     * @param positive-int $limit
     * @return list<Workout>
     */
    public function latestByOwner(OwnerId $ownerId, int $limit):array;

    /**
     * Todas las sesiones del dueño, en el mismo orden que latestByOwner(): para las estadísticas, que cuentan todo el
     * historial. Una persona guarda unos cientos al año, así que caben en memoria.
     *
     * @return list<Workout>
     */
    public function allByOwner(OwnerId $ownerId):array;
}
