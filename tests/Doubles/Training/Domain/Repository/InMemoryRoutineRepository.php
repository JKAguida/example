<?php

declare(strict_types=1);

namespace Tests\Doubles\Training\Domain\Repository;

use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Exception\RoutineNameAlreadyExistsException;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;

/**
 * Fake: un repositorio de rutinas que funciona de verdad, en memoria. Como el de ejercicios: guarda y devuelve
 * copias rehechas con reconstitute(), copia el índice único (dueño, nombre sin distinguir mayúsculas) y no
 * cambia el dueño de una rutina guardada. Las entradas son value objects inmutables: se comparten sin copiar.
 *
 * No copia las claves foráneas (que el ejercicio de una entrada exista, que no se borre uno en uso): eso lo
 * prueba RoutineRepositoryTest contra MySQL, y en los casos de uso lo hace cumplir el propio caso de uso.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryRoutineRepository implements RoutineRepositoryInterface
{
    /** @var array<string, Routine> por routineId */
    private array $routines = [];

    public function findByIdAndOwner(RoutineId $id, OwnerId $ownerId): ?Routine
    {
        $stored = $this->routines[$id->value()] ?? null;

        return $stored === null || !$stored->ownerId()->equals($ownerId) ? null : self::copy($stored);
    }

    public function findAllByOwner(OwnerId $ownerId): array
    {
        $mine = array_values(array_filter($this->routines, static fn(Routine $r) => $r->ownerId()->equals($ownerId)));
        usort($mine, static fn(Routine $a, Routine $b): int => self::key($a) <=> self::key($b));

        return array_map(self::copy(...), $mine);
    }

    public function save(Routine $routine): void
    {
        $id = $routine->id()->value();
        $owner = isset($this->routines[$id]) ? $this->routines[$id]->ownerId() : $routine->ownerId();

        foreach ($this->routines as $storedId => $stored) {
            if ($storedId !== $id && $stored->ownerId()->equals($owner) && self::key($stored) === self::key($routine)) {
                throw new RoutineNameAlreadyExistsException('Ya hay una rutina del usuario con ese nombre (índice único de training_routines)');
            }
        }

        $this->routines[$id] = Routine::reconstitute($routine->id(), $owner, $routine->name(), $routine->entries());
    }

    public function delete(Routine $routine): void
    {
        $stored = $this->routines[$routine->id()->value()] ?? null;
        if ($stored !== null && $stored->ownerId()->equals($routine->ownerId())) {
            unset($this->routines[$routine->id()->value()]);
        }
    }

    public function routineNamesUsing(ExerciseId $exerciseId, OwnerId $ownerId): array
    {
        $names = [];
        foreach ($this->findAllByOwner($ownerId) as $routine) {
            foreach ($routine->entries()->all() as $entry) {
                if ($entry->exerciseId()->equals($exerciseId)) {
                    $names[] = $routine->name()->value();
                    break;
                }
            }
        }

        return $names;
    }

    /** Solo para los tests: cuántas rutinas hay guardadas, de cualquier dueño. */
    public function count(): int
    {
        return count($this->routines);
    }

    private static function key(Routine $routine): string
    {
        return mb_strtolower($routine->name()->value(), 'UTF-8');
    }

    private static function copy(Routine $routine): Routine
    {
        return Routine::reconstitute($routine->id(), $routine->ownerId(), $routine->name(), $routine->entries());
    }
}
