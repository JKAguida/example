<?php

namespace App\Training\Domain\Repository;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * Las sesiones en curso: una por usuario como mucho. Todo va dentro de la transacción de quien llama. Solo se busca
 * "la del dueño", y update()/delete() no tocan la de otro dueño, aunque el id coincida.
 */
interface WorkoutInProgressRepositoryInterface {
    public function findByOwner(OwnerId $ownerId):?WorkoutInProgress;

    /**
     * Guarda una sesión en curso nueva.
     *
     * @throws WorkoutInProgressConflictException si el dueño ya tiene una (otra petición la creó a la vez)
     * @throws InvalidInputException si su id ya lo usa la sesión en curso de otro usuario (el id lo elige el cliente)
     */
    public function add(WorkoutInProgress $workout):void;

    /**
     * Guarda los cambios solo si lo guardado sigue en $expectedVersion; es atómico, como markAsRotated() de las
     * sesiones de Auth: de dos peticiones a la vez que parten de la misma versión, solo una lo consigue.
     *
     * @return bool si se guardó (false: otra petición la cambió o la borró mientras tanto)
     */
    public function update(WorkoutInProgress $workout, int $expectedVersion):bool;

    /** La borra con sus casillas. Si ya no está, no pasa nada. */
    public function delete(WorkoutInProgress $workout):void;
}
