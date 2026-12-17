<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Persistence;

use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Planning\Domain\Repository\PlannedDayRepositoryContractTestCase;
use Tests\Doubles\Planning\Domain\Repository\InMemoryPlannedDayRepository;

/**
 * El fake de días cumple el mismo contrato que el adaptador de MySQL: PlannedDayRepositoryTest ejecuta estos mismos casos
 * contra la base. No cubre código de producción: lo que prueba es un doble de tests.
 */
#[CoversNothing]
final class InMemoryPlannedDayRepositoryTest extends PlannedDayRepositoryContractTestCase
{
    protected function createRepository(): PlannedDayRepositoryInterface
    {
        return new InMemoryPlannedDayRepository();
    }

    /** El fake no tiene tabla de usuarios. */
    protected function registerOwner(string $ownerId): void
    {
    }
}
