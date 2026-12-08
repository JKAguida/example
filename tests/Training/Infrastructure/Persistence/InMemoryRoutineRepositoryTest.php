<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Persistence;

use App\Training\Domain\Repository\RoutineRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Training\Domain\Repository\RoutineRepositoryContractTestCase;
use Tests\Doubles\Training\Domain\Repository\InMemoryRoutineRepository;

/**
 * El fake de rutinas cumple el mismo contrato que el adaptador de MySQL: RoutineRepositoryTest ejecuta estos
 * mismos casos contra la base. No cubre código de producción: lo que prueba es un doble de tests.
 */
#[CoversNothing]
final class InMemoryRoutineRepositoryTest extends RoutineRepositoryContractTestCase
{
    protected function createRepository(): RoutineRepositoryInterface
    {
        return new InMemoryRoutineRepository();
    }

    /** El fake no tiene tabla de usuarios. */
    protected function registerOwner(string $ownerId): void
    {
    }

    /** Ni de ejercicios: las entradas solo guardan el id. */
    protected function registerExercise(string $exerciseId, string $ownerId): void
    {
    }
}
