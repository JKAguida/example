<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Persistence;

use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Training\Domain\Repository\ExerciseRepositoryContractTestCase;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;

/**
 * El fake de ejercicios cumple el mismo contrato que el adaptador de MySQL: ExerciseRepositoryTest ejecuta
 * estos mismos casos contra la base.
 *
 * No cubre código de producción (#[CoversNothing]): lo que prueba es un doble de tests.
 */
#[CoversNothing]
final class InMemoryExerciseRepositoryTest extends ExerciseRepositoryContractTestCase
{
    protected function createRepository(): ExerciseRepositoryInterface
    {
        return new InMemoryExerciseRepository();
    }

    /** El fake no tiene tabla de usuarios: cualquier dueño vale. */
    protected function registerOwner(string $ownerId): void
    {
    }
}
