<?php

namespace App\Training\Domain\Repository;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\WorkoutId;

/** Las sesiones de entrenamiento. Solo se guardan y se leen: una sesión guardada no cambia. */
interface WorkoutRepositoryInterface {
    /**
     * Guarda una sesión nueva. Va dentro de la transacción de quien llama.
     *
     * @throws InvalidInputException si ya hay una sesión guardada con ese id, de cualquier dueño (el id lo genera el
     *                               navegador)
     */
    public function save(Workout $workout):void;

    /** La sesión con ese id si es del dueño; la de otro dueño no se encuentra. */
    public function findByIdAndOwner(WorkoutId $id, OwnerId $ownerId):?Workout;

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
