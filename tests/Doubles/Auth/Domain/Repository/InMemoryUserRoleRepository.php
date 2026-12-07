<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Repository;

use App\Auth\Domain\Repository\RoleRepositoryInterface;
use App\Auth\Domain\Repository\UserRoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\UserId;
use LogicException;

/**
 * Fake: qué roles tiene cada usuario, en memoria.
 *
 * La tabla real solo guarda parejas (usuario, rol) y saca el rol con un JOIN a `roles`. Aquí el JOIN es
 * preguntarle al repositorio de roles, y por eso lo recibe. Igual que con el JOIN, un rol asignado que no
 * está en `roles` no aparece.
 *
 * Asignar un rol que el usuario ya tiene falla, como en la tabla real, que tiene la clave primaria
 * (roleId, userId). Es un error de quien llama: si puede repetir, pregunta antes con hasRole(). Lo que no
 * hace cumplir son las claves foráneas: asignar a un usuario o un rol que no existe aquí no falla.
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
        if (isset($this->assigned[$userId->value()][$roleId->value()])) {
            throw new LogicException('El usuario ya tiene ese rol: la tabla real rechaza la pareja repetida.');
        }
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
