<?php

declare(strict_types=1);

namespace Tests\Doubles\Training\Domain\Repository;

use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * Fake: un repositorio de ejercicios que funciona de verdad, pero en memoria.
 *
 * Guarda y devuelve copias rehechas con reconstitute(), como el adaptador al leer de MySQL: así un caso de
 * uso que cambia un ejercicio y olvida save() no pasa los tests.
 *
 * Copia la regla del índice único (dueño, nombre): mismo dueño y mismo nombre sin distinguir mayúsculas, en
 * otro id, lanza ExerciseNameAlreadyExistsException y no cambia nada. Que se comporta como el adaptador lo
 * comprueba ExerciseRepositoryContractTestCase.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryExerciseRepository implements ExerciseRepositoryInterface
{
    /** @var array<string, Exercise> por exerciseId */
    private array $exercises = [];

    public function findByIdAndOwner(ExerciseId $id, OwnerId $ownerId): ?Exercise
    {
        $stored = $this->exercises[$id->value()] ?? null;

        return $stored === null || !$stored->ownerId()->equals($ownerId) ? null : self::copy($stored);
    }

    public function findAllByOwner(OwnerId $ownerId): array
    {
        $mine = [];
        foreach ($this->exercises as $stored) {
            if ($stored->ownerId()->equals($ownerId)) {
                $mine[] = self::copy($stored);
            }
        }
        usort($mine, static fn(Exercise $a, Exercise $b): int => self::key($a) <=> self::key($b));

        return $mine;
    }

    public function findByIdsAndOwner(array $ids, OwnerId $ownerId): array
    {
        $found = [];
        foreach ($ids as $id) {
            $exercise = $this->findByIdAndOwner($id, $ownerId);
            if ($exercise !== null) {
                $found[$id->value()] = $exercise;
            }
        }

        return array_values($found);
    }

    public function save(Exercise $exercise): void
    {
        $id = $exercise->id()->value();
        // Como el UPDATE del adaptador, que no toca el dueño: un id guardado conserva el suyo.
        $owner = isset($this->exercises[$id]) ? $this->exercises[$id]->ownerId() : $exercise->ownerId();

        foreach ($this->exercises as $storedId => $stored) {
            if ($storedId !== $id && $stored->ownerId()->equals($owner) && self::key($stored) === self::key($exercise)) {
                throw new ExerciseNameAlreadyExistsException('Ya hay un ejercicio del usuario con ese nombre (índice único de training_exercises)');
            }
        }

        $this->exercises[$id] = Exercise::reconstitute($exercise->id(), $owner, $exercise->name(), $exercise->notes(), $exercise->videoUrl(), $exercise->isUnilateral());
    }

    public function delete(Exercise $exercise): void
    {
        // Como el DELETE del adaptador, que filtra también por dueño.
        $stored = $this->exercises[$exercise->id()->value()] ?? null;
        if ($stored !== null && $stored->ownerId()->equals($exercise->ownerId())) {
            unset($this->exercises[$exercise->id()->value()]);
        }
    }

    /** Solo para los tests: cuántos ejercicios hay guardados, de cualquier dueño. */
    public function count(): int
    {
        return count($this->exercises);
    }

    private static function key(Exercise $exercise): string
    {
        return mb_strtolower($exercise->name()->value(), 'UTF-8');
    }

    private static function copy(Exercise $exercise): Exercise
    {
        return Exercise::reconstitute($exercise->id(), $exercise->ownerId(), $exercise->name(), $exercise->notes(), $exercise->videoUrl(), $exercise->isUnilateral());
    }
}
