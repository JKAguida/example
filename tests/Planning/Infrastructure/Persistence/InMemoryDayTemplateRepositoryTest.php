<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Persistence;

use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Planning\Domain\Repository\DayTemplateRepositoryContractTestCase;
use Tests\Doubles\Planning\Domain\Repository\InMemoryDayTemplateRepository;

/**
 * El fake de plantillas cumple el mismo contrato que el adaptador de MySQL: DayTemplateRepositoryTest ejecuta estos
 * mismos casos contra la base. No cubre código de producción: lo que prueba es un doble de tests.
 */
#[CoversNothing]
final class InMemoryDayTemplateRepositoryTest extends DayTemplateRepositoryContractTestCase
{
    protected function createRepository(): DayTemplateRepositoryInterface
    {
        return new InMemoryDayTemplateRepository();
    }

    /** El fake no tiene tabla de usuarios. */
    protected function registerOwner(string $ownerId): void
    {
    }
}
