<?php

namespace App\Training\Domain\Repository;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * Toda lectura es "de este dueño": un ejercicio ajeno nunca se carga, así que un caso de uso no puede
 * olvidarse de comprobar de quién es. Para quien pregunta, uno ajeno y uno que no existe son lo mismo.
 */
interface ExerciseRepositoryInterface {
    public function findByIdAndOwner(ExerciseId $id, OwnerId $ownerId):?Exercise;

    /** @return list<Exercise> todos los del dueño, por nombre (sin distinguir mayúsculas) */
    public function findAllByOwner(OwnerId $ownerId):array;

    /**
     * Los de esa lista que son del dueño, en cualquier orden; los ajenos y los que no existen no vienen. Para
     * comprobar las entradas de una rutina con una sola consulta.
     *
     * @param list<ExerciseId> $ids
     * @return list<Exercise>
     */
    public function findByIdsAndOwner(array $ids, OwnerId $ownerId):array;

    /**
     * Crea el ejercicio o, si su id ya está guardado, lo actualiza (sin cambiar su dueño).
     *
     * @throws \App\Training\Domain\Exception\ExerciseNameAlreadyExistsException si el dueño ya tiene otro
     *         ejercicio con ese nombre, sin distinguir mayúsculas ("press" y "Press" son el mismo)
     */
    public function save(Exercise $exercise):void;

    /**
     * @throws \App\Training\Domain\Exception\ExerciseInUseException si alguna rutina lo usa (en MySQL, la clave
     *         foránea; quien borra pregunta antes a RoutineRepositoryInterface::routineNamesUsing())
     */
    public function delete(Exercise $exercise):void;
}
