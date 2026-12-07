<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Repository;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Repository\RoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;

/**
 * Fake: un repositorio de roles que funciona de verdad, pero en memoria.
 * Guarda y devuelve copias rehechas con reconstitute(): ver InMemoryUserRepository.
 *
 * Nace vacío, como la tabla antes de `seed-roles`: cada test guarda los roles que necesita. No hace cumplir
 * lo que hace la base (un solo rol de cada tipo).
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryRoleRepository implements RoleRepositoryInterface
{
    /** @var array<string, Role> por roleId */
    private array $roles = [];

    public function save(Role $role): void
    {
        $this->roles[$role->roleId()->value()] = self::copy($role);
    }

    public function findByRoleId(RoleId $roleId): ?Role
    {
        $stored = $this->roles[$roleId->value()] ?? null;

        return $stored === null ? null : self::copy($stored);
    }

    public function findByRoleType(RoleType $roleType): ?Role
    {
        foreach ($this->roles as $stored) {
            if ($stored->roleType() === $roleType) {
                return self::copy($stored);
            }
        }

        return null;
    }

    private static function copy(Role $role): Role
    {
        return Role::reconstitute($role->roleId(), $role->roleType());
    }
}
