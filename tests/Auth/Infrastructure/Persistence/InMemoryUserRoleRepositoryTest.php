<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Repository\UserRoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\UserId;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Auth\Domain\Repository\UserRoleRepositoryContractTestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRoleRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRoleRepository;

/**
 * El fake de los roles de cada usuario cumple el mismo contrato que el adaptador de MySQL:
 * UserRoleRepositoryTest ejecuta estos mismos casos contra la base.
 *
 * No cubre código de producción (#[CoversNothing]): lo que prueba es un doble de tests.
 *
 * Diferencia conocida con el adaptador, fuera del contrato (comprobada en UserRoleRepositoryTest): el fake
 * no tiene claves foráneas. Acepta asignar un rol a un usuario que no existe, o un rol que no está
 * guardado (ese no aparece después, igual que con el JOIN); MySQL rechaza las dos cosas.
 */
#[CoversNothing]
final class InMemoryUserRoleRepositoryTest extends UserRoleRepositoryContractTestCase
{
    private InMemoryRoleRepository $roles;

    protected function createRepository(): UserRoleRepositoryInterface
    {
        $this->roles = new InMemoryRoleRepository();

        return new InMemoryUserRoleRepository($this->roles);
    }

    protected function givenRole(string $roleId, RoleType $type): Role
    {
        $role = self::role($roleId, $type);
        $this->roles->save($role);

        return $role;
    }

    /** El fake no guarda usuarios: le basta el id. */
    protected function givenUser(string $userId): UserId
    {
        return UserId::fromString($userId);
    }

    protected function rejectionOfARepeatedRow(): string
    {
        return LogicException::class;
    }
}
