<?php

declare(strict_types=1);

namespace Tests\Doubles\Training\Domain\Repository;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\Exception\WorkoutInProgressConflictException;
use App\Training\Domain\Repository\WorkoutInProgressRepositoryInterface;
use App\Training\Domain\ValueObject\OwnerId;

/**
 * Fake: las sesiones en curso en memoria. Guarda y devuelve copias rehechas con reconstitute(), y copia las dos reglas
 * de la base que un caso de uso puede chocar: una por dueño (el índice único) y el id único entre todos los dueños (la
 * clave primaria). update() compara la versión como el UPDATE … WHERE version del adaptador.
 *
 * No copia las claves foráneas (borrar la rutina o la cuenta se lleva la sesión en curso): eso lo prueba
 * WorkoutInProgressRepositoryTest contra MySQL.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryWorkoutInProgressRepository implements WorkoutInProgressRepositoryInterface
{
    /** @var array<string, WorkoutInProgress> por workoutId */
    private array $workouts = [];

    public function findByOwner(OwnerId $ownerId): ?WorkoutInProgress
    {
        foreach ($this->workouts as $workout) {
            if ($workout->ownerId()->equals($ownerId)) return self::copy($workout);
        }
        return null;
    }

    public function add(WorkoutInProgress $workout): void
    {
        if ($this->findByOwner($workout->ownerId()) !== null) {
            throw new WorkoutInProgressConflictException('El dueño ya tiene una sesión en curso (índice único de ownerId)');
        }
        if (isset($this->workouts[$workout->id()->value()])) {
            throw new InvalidInputException('Ya hay una sesión en curso con ese id (clave primaria)');
        }
        $this->workouts[$workout->id()->value()] = self::copy($workout);
    }

    public function update(WorkoutInProgress $workout, int $expectedVersion): bool
    {
        if ($workout->version() === $expectedVersion) {
            throw new \LogicException('La versión nueva tiene que ser distinta de la esperada: falta replaceMarks()');
        }
        $stored = $this->workouts[$workout->id()->value()] ?? null;
        if ($stored === null || !$stored->ownerId()->equals($workout->ownerId()) || $stored->version() !== $expectedVersion) {
            return false;
        }
        $this->workouts[$workout->id()->value()] = self::copy($workout);
        return true;
    }

    public function delete(WorkoutInProgress $workout): void
    {
        $stored = $this->workouts[$workout->id()->value()] ?? null;
        if ($stored !== null && $stored->ownerId()->equals($workout->ownerId())) {
            unset($this->workouts[$workout->id()->value()]);
        }
    }

    /** Solo para los tests: cuántas sesiones en curso hay, de cualquier dueño. */
    public function count(): int
    {
        return count($this->workouts);
    }

    private static function copy(WorkoutInProgress $workout): WorkoutInProgress
    {
        // Las casillas son value objects que no cambian: la lista se puede compartir.
        return WorkoutInProgress::reconstitute($workout->id(), $workout->ownerId(), $workout->routineId(), $workout->startedAt(), $workout->marked(), $workout->version());
    }
}
