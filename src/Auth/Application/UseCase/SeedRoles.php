<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Repository\RoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleType;

// Guarda los roles del sistema que todavía no están (php bin/cli.php seed-roles). Se puede repetir: los que
// ya existen se quedan como están, con su id, porque user_roles apunta a él. Un rol nuevo en RoleType se
// guarda con solo volver a ejecutarlo.
//
// Sin transacción, igual que antes de ser caso de uso: cada rol vale por sí solo, y si uno falla, la
// siguiente ejecución guarda el que faltó.
final class SeedRoles {
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ){}

    /** @return list<RoleType> los que guardó en esta ejecución, en el orden de RoleType::cases() */
    public function execute(): array {
        $created = [];
        foreach (RoleType::cases() as $roleType) {
            if ($this->roleRepository->findByRoleType($roleType) !== null) continue;
            $this->roleRepository->save(Role::create($roleType));
            $created[] = $roleType;
        }
        return $created;
    }
}
