<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Persistence;

use App\Training\Domain\Repository\WorkoutInProgressRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Training\Domain\Repository\WorkoutInProgressRepositoryContractTestCase;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutInProgressRepository;

/**
 * El fake de sesiones en curso cumple el mismo contrato que el adaptador de MySQL: WorkoutInProgressRepositoryTest
 * ejecuta estos mismos casos contra la base. No cubre código de producción: lo que prueba es un doble de tests.
 */
#[CoversNothing]
final class InMemoryWorkoutInProgressRepositoryTest extends WorkoutInProgressRepositoryContractTestCase
{
    protected function createRepository(): WorkoutInProgressRepositoryInterface
    {
        return new InMemoryWorkoutInProgressRepository();
    }

    /** El fake no tiene tabla de usuarios. */
    protected function registerOwner(string $ownerId): void
    {
    }

    /** Ni de rutinas: la sesión en curso solo guarda el id. */
    protected function registerRoutine(string $routineId, string $ownerId, string $name): void
    {
    }
}
