<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\UseCase\SeedRoles;
use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRoleRepository;

/**
 * `php bin/cli.php seed-roles`: guarda los roles del sistema. Hasta el 2026-12-07 la segunda ejecución
 * fallaba con una PDOException (la tabla solo admite un rol de cada tipo); ahora guarda los que faltan y
 * deja los que ya están, con su id, porque las cuentas apuntan a él.
 */
#[CoversClass(SeedRoles::class)]
#[UsesClass(Role::class)]
#[UsesClass(RoleId::class)]
#[UsesClass(UUIDv7::class)]
final class SeedRolesTest extends TestCase
{
    private InMemoryRoleRepository $roles;

    protected function setUp(): void
    {
        $this->roles = new InMemoryRoleRepository();
    }

    #[Test]
    public function on_an_empty_table_it_saves_every_role_of_the_system(): void
    {
        $created = (new SeedRoles($this->roles))->execute();

        self::assertSame(RoleType::cases(), $created);
        foreach (RoleType::cases() as $type) {
            self::assertNotNull($this->roles->findByRoleType($type), $type->value . ' debería estar guardado');
        }
    }

    #[Test]
    public function running_it_again_saves_nothing_and_does_not_fail(): void
    {
        (new SeedRoles($this->roles))->execute();
        $adminId = $this->roles->findByRoleType(RoleType::Admin)?->roleId()->value();

        $created = (new SeedRoles($this->roles))->execute();

        self::assertSame([], $created);
        self::assertSame($adminId, $this->roles->findByRoleType(RoleType::Admin)?->roleId()->value(), 'el rol guardado conserva su id');
    }

    /** Si solo falta uno (un rol nuevo en el código), guarda ese y no toca los demás. */
    #[Test]
    public function it_saves_only_the_roles_that_are_missing(): void
    {
        $user = Role::create(RoleType::User);
        $this->roles->save($user);

        $created = (new SeedRoles($this->roles))->execute();

        self::assertSame([RoleType::Admin], $created);
        self::assertSame($user->roleId()->value(), $this->roles->findByRoleType(RoleType::User)?->roleId()->value());
    }
}
