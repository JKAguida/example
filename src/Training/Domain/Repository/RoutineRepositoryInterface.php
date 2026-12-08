<?php

namespace App\Training\Domain\Repository;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;

/**
 * Como el de ejercicios: toda lectura es "de este dueño", y una rutina ajena y una que no existe son lo mismo.
 * La rutina se guarda y se lee entera, con sus entradas en orden.
 */
interface RoutineRepositoryInterface {
    public function findByIdAndOwner(RoutineId $id, OwnerId $ownerId):?Routine;

    /** @return list<Routine> todas las del dueño, por nombre (sin distinguir mayúsculas) */
    public function findAllByOwner(OwnerId $ownerId):array;

    /**
     * Crea la rutina o, si su id ya está guardado, cambia su nombre y sustituye todas sus entradas (sin
     * cambiar su dueño). Va dentro de la transacción de quien llama: entradas y rutina se guardan juntas.
     *
     * @throws \App\Training\Domain\Exception\RoutineNameAlreadyExistsException si el dueño ya tiene otra
     *         rutina con ese nombre, sin distinguir mayúsculas
     */
    public function save(Routine $routine):void;

    /** Borra la rutina con sus entradas. */
    public function delete(Routine $routine):void;

    /**
     * Los nombres de las rutinas del dueño que usan ese ejercicio, por nombre y cada una una vez (aunque lo
     * repita). Lista vacía si ninguna. Para DeleteExercise.
     *
     * @return list<string>
     */
    public function routineNamesUsing(ExerciseId $exerciseId, OwnerId $ownerId):array;
}
