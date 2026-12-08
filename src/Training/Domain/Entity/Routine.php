<?php

namespace App\Training\Domain\Entity;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;

/**
 * Una rutina: agregado dueño de sus entradas (ejercicio + series + repeticiones + peso, en orden). Las
 * entradas no tienen vida propia: se cambian editando la rutina, que se manda entera. El id y el dueño no
 * cambian nunca.
 *
 * Lo que abarca más de una rutina o de un agregado no vive aquí: el nombre único entre las rutinas de un
 * dueño (índice único en la base) y que cada ejercicio sea de ese mismo dueño (lo comprueba el caso de uso).
 */
final class Routine {
    private function __construct(
        private readonly RoutineId $id,
        private readonly OwnerId $ownerId,
        private RoutineName $name,
        private RoutineEntries $entries,
    ){}

    /** El id lo genera quien llama (el caso de uso), como Exercise::create(). */
    public static function create(RoutineId $id, OwnerId $ownerId, RoutineName $name, RoutineEntries $entries) : self {
        return new self($id, $ownerId, $name, $entries);
    }

    public static function reconstitute(RoutineId $id, OwnerId $ownerId, RoutineName $name, RoutineEntries $entries) : self {
        return new self($id, $ownerId, $name, $entries);
    }

    /** Sustituye el nombre y la lista entera de una vez: el formulario manda la rutina completa. */
    public function update(RoutineName $name, RoutineEntries $entries) : void {
        $this->name = $name;
        $this->entries = $entries;
    }

    public function id(): RoutineId { return $this->id; }
    public function ownerId(): OwnerId { return $this->ownerId; }
    public function name(): RoutineName { return $this->name; }
    public function entries(): RoutineEntries { return $this->entries; }
}
