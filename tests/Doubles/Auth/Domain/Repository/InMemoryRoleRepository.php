<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Repository;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Repository\RoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use LogicException;

/**
 * Fake: un repositorio de roles que funciona de verdad, pero en memoria.
 * Guarda y devuelve copias rehechas con reconstitute(): ver InMemoryUserRepository.
 *
 * Nace vacío, como la tabla antes de `seed-roles`: cada test guarda los roles que necesita.
 *
 * Un rol no cambia después de creado, así que save() solo crea. Repetir el id o el tipo falla, como en la
 * tabla real (clave primaria y UK_role_type): es un error de quien llama. Que el fake y el adaptador de
 * MySQL coinciden en esto lo comprueba RoleRepositoryContractTestCase.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryRoleRepository implements RoleRepositoryInterface
{
    /** @var array<string, Role> por roleId */
    private array $roles = [];

    public function save(Role $role): void
    {
        if (isset($this->roles[$role->roleId()->value()])) {
            throw new LogicException('Ese rol ya está guardado: la tabla real rechaza el id repetido.');
        }
        // Se mira en lo guardado y no con findByRoleType(): una subclase anónima que lo sobrescriba para
        // provocar un fallo no debe cambiar también lo que hace save().
        foreach ($this->roles as $stored) {
            if ($stored->roleType() === $role->roleType()) {
                throw new LogicException('Ya hay un rol de ese tipo: la tabla real solo admite uno.');
            }
        }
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
