<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\Entity;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Los roles del sistema (usuario y administrador). Se crean una vez con `php bin/cli.php seed-roles`.
 */
#[CoversClass(Role::class)]
#[UsesClass(RoleId::class)]
#[UsesClass(UUIDv7::class)]
final class RoleTest extends TestCase
{
    #[Test]
    #[DataProvider('roleTypes')]
    public function a_new_role_has_the_type_it_was_created_with(RoleType $type): void
    {
        self::assertSame($type, Role::create($type)->roleType());
    }

    /** @return array<string, array{RoleType}> */
    public static function roleTypes(): array
    {
        return [
            'usuario'        => [RoleType::User],
            'administrador'  => [RoleType::Admin],
        ];
    }

    #[Test]
    public function each_new_role_has_its_own_id(): void
    {
        self::assertFalse(Role::create(RoleType::User)->roleId()->equals(Role::create(RoleType::Admin)->roleId()));
    }

    #[Test]
    public function reconstitute_keeps_what_was_stored(): void
    {
        $roleId = RoleId::fromString('019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f');

        $role = Role::reconstitute($roleId, RoleType::Admin);

        self::assertTrue($role->roleId()->equals($roleId));
        self::assertSame(RoleType::Admin, $role->roleType());
    }
}
