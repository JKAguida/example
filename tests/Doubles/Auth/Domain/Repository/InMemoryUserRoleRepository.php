<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Repository;

use App\Auth\Domain\Repository\RoleRepositoryInterface;
use App\Auth\Domain\Repository\UserRoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\UserId;

/**
 * Fake: qué roles tiene cada usuario, en memoria.
 *
 * La tabla real solo guarda parejas (usuario, rol) y saca el rol con un JOIN a `roles`. Aquí el JOIN es
 * preguntarle al repositorio de roles, y por eso lo recibe. Igual que con el JOIN, un rol asignado que no
 * está en `roles` no aparece.
 *
 * No hace cumplir lo que hace la base: asignar dos veces el mismo rol (clave primaria), o asignarlo a un
 * usuario o un rol que no existe (claves foráneas), aquí no falla.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryUserRoleRepository implements UserRoleRepositoryInterface
{
    /** @var array<string, array<string, RoleId>> por userId y, dentro, por roleId */
    private array $assigned = [];

    public function __construct(private readonly RoleRepositoryInterface $roles)
    {
    }

    public function assignRoleToUser(UserId $userId, RoleId $roleId): void
    {
        $this->assigned[$userId->value()][$roleId->value()] = $roleId;
    }

    public function findByUserId(UserId $userId): array
    {
        $found = [];
        foreach ($this->assigned[$userId->value()] ?? [] as $roleId) {
            $role = $this->roles->findByRoleId($roleId);
            if ($role !== null) {
                $found[] = $role;
            }
        }

        return $found;
    }

    public function removeRole(UserId $userId, RoleId $roleId): void
    {
        unset($this->assigned[$userId->value()][$roleId->value()]);
    }

    public function hasRole(UserId $userId, RoleType $roleType): bool
    {
        foreach ($this->findByUserId($userId) as $role) {
            if ($role->roleType() === $roleType) {
                return true;
            }
        }

        return false;
    }
}
