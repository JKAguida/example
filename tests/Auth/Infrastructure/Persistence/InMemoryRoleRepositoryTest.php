<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Repository\RoleRepositoryInterface;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Auth\Domain\Repository\RoleRepositoryContractTestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRoleRepository;

/**
 * El fake de roles cumple el mismo contrato que el adaptador de MySQL: RoleRepositoryTest ejecuta estos
 * mismos casos contra la base.
 *
 * No cubre código de producción (#[CoversNothing]): lo que prueba es un doble de tests.
 */
#[CoversNothing]
final class InMemoryRoleRepositoryTest extends RoleRepositoryContractTestCase
{
    protected function createRepository(): RoleRepositoryInterface
    {
        return new InMemoryRoleRepository();
    }

    protected function rejectionOfARepeatedRow(): string
    {
        return LogicException::class;
    }
}
