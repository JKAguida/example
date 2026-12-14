<?php

declare(strict_types=1);

namespace Tests\Doubles\Training\Domain\Repository;

use App\Training\Domain\Entity\Workout;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\WorkoutId;

/**
 * Fake: un repositorio de sesiones que funciona de verdad, en memoria. Guarda y devuelve copias rehechas con
 * reconstitute() y rechaza un id repetido, de cualquier dueño, como el adaptador con la clave primaria: una sesión
 * guardada no se reescribe.
 *
 * No copia las claves foráneas (que la rutina o el ejercicio existan, que se queden en null al borrarlos): eso lo
 * prueba WorkoutRepositoryTest contra MySQL.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryWorkoutRepository implements WorkoutRepositoryInterface
{
    /** @var array<string, Workout> por workoutId */
    private array $workouts = [];

    public function save(Workout $workout): void
    {
        $id = $workout->id()->value();
        if (isset($this->workouts[$id])) {
            throw new InvalidInputException('Ya hay una sesión guardada con ese id (clave primaria de training_workouts)');
        }
        $this->workouts[$id] = self::copy($workout);
    }

    public function findByIdAndOwner(WorkoutId $id, OwnerId $ownerId): ?Workout
    {
        $workout = $this->workouts[$id->value()] ?? null;

        return $workout !== null && $workout->ownerId()->equals($ownerId) ? self::copy($workout) : null;
    }

    public function latestByOwner(OwnerId $ownerId, int $limit): array
    {
        return array_slice($this->allByOwner($ownerId), 0, $limit);
    }

    public function allByOwner(OwnerId $ownerId): array
    {
        $mine = array_values(array_filter($this->workouts, static fn(Workout $w) => $w->ownerId()->equals($ownerId)));
        // Como el ORDER BY del adaptador: el inicio más reciente primero; a igual inicio, el id mayor (UUIDv7
        // crece con el tiempo, así que es el que se guardó después).
        usort($mine, static fn(Workout $a, Workout $b): int =>
            [$b->period()->startedAt(), $b->id()->value()] <=> [$a->period()->startedAt(), $a->id()->value()]);

        return array_map(self::copy(...), $mine);
    }

    /** Solo para los tests: cuántas sesiones hay guardadas, de cualquier dueño. */
    public function count(): int
    {
        return count($this->workouts);
    }

    private static function copy(Workout $workout): Workout
    {
        // Las entradas son value objects que no cambian: la lista se puede compartir.
        return Workout::reconstitute($workout->id(), $workout->ownerId(), $workout->routineId(), $workout->routineName(), $workout->period(), $workout->entries());
    }
}
