<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Persistence;

use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Training\Domain\Repository\WorkoutRepositoryContractTestCase;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutRepository;

/**
 * El fake de sesiones cumple el mismo contrato que el adaptador de MySQL: WorkoutRepositoryTest ejecuta estos
 * mismos casos contra la base. No cubre código de producción: lo que prueba es un doble de tests.
 */
#[CoversNothing]
final class InMemoryWorkoutRepositoryTest extends WorkoutRepositoryContractTestCase
{
    protected function createRepository(): WorkoutRepositoryInterface
    {
        return new InMemoryWorkoutRepository();
    }

    /** El fake no tiene tabla de usuarios. */
    protected function registerOwner(string $ownerId): void
    {
    }

    /** Ni de rutinas: la sesión solo guarda el id. */
    protected function registerRoutine(string $routineId, string $ownerId, string $name): void
    {
    }

    /** Ni de ejercicios: la entrada copia el id y el nombre. */
    protected function registerExercise(string $exerciseId, string $ownerId, string $name): void
    {
    }
}
