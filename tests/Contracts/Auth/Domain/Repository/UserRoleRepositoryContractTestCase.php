<?php

declare(strict_types=1);

namespace Tests\Contracts\Auth\Domain\Repository;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Repository\UserRoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\UserId;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;
use Throwable;

/**
 * Contrato de UserRoleRepositoryInterface: los mismos casos contra el adaptador de MySQL
 * (UserRoleRepositoryTest) y contra el fake (InMemoryUserRoleRepositoryTest). Ver
 * UserRepositoryContractTestCase.
 *
 * Este repositorio guarda parejas (usuario, rol) de cosas que viven en otro sitio. En MySQL el usuario y
 * el rol tienen que existir antes (claves foráneas), y cómo se dejan puestos depende de cada lado: por eso
 * el contrato los pide con givenUser() y givenRole() en vez de crearlos él.
 */
abstract class UserRoleRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const RAMON = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BEGONA = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    protected const ADMIN_ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a1';
    protected const USER_ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a2';

    protected UserRoleRepositoryInterface $userRoles;

    protected Role $adminRole;
    protected Role $userRole;
    protected UserId $ramon;
    protected UserId $begona;

    /** Los dos roles del sistema guardados, como después de `seed-roles`, y dos usuarios sin ningún rol. */
    protected function setUp(): void
    {
        $this->userRoles = $this->createRepository();
        $this->adminRole = $this->givenRole(self::ADMIN_ROLE_ID, RoleType::Admin);
        $this->userRole = $this->givenRole(self::USER_ROLE_ID, RoleType::User);
        $this->ramon = $this->givenUser(self::RAMON);
        $this->begona = $this->givenUser(self::BEGONA);
    }

    /** Un repositorio sin ninguna asignación. Se llama antes que givenRole() y givenUser(). */
    abstract protected function createRepository(): UserRoleRepositoryInterface;

    /** Deja guardado un rol y lo devuelve. */
    abstract protected function givenRole(string $roleId, RoleType $type): Role;

    /** Deja al usuario en condiciones de recibir roles y devuelve su id. */
    abstract protected function givenUser(string $userId): UserId;

    /** @return class-string<Throwable> lo que lanza este repositorio cuando se le repite una pareja */
    abstract protected function rejectionOfARepeatedRow(): string;

    #[Test]
    public function a_user_without_roles_has_none(): void
    {
        self::assertSame([], $this->userRoles->findByUserId($this->ramon));
        self::assertFalse($this->userRoles->hasRole($this->ramon, RoleType::User));
        self::assertFalse($this->userRoles->hasRole($this->ramon, RoleType::Admin));
    }

    /** Lo que devuelve es el rol entero (id y tipo), no solo la pareja guardada. */
    #[Test]
    public function an_assigned_role_comes_back_as_the_stored_role(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());

        self::assertSame([[self::USER_ROLE_ID, RoleType::User]], $this->rolesOf($this->ramon));
        self::assertTrue($this->userRoles->hasRole($this->ramon, RoleType::User));
        self::assertFalse($this->userRoles->hasRole($this->ramon, RoleType::Admin), 'tener un rol no es tener el otro');
    }

    /** Un admin lleva también el rol de usuario: los dos tienen que salir. */
    #[Test]
    public function a_user_can_have_both_roles(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());
        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());

        self::assertSame(
            [[self::ADMIN_ROLE_ID, RoleType::Admin], [self::USER_ROLE_ID, RoleType::User]],
            $this->rolesOf($this->ramon),
        );
        self::assertTrue($this->userRoles->hasRole($this->ramon, RoleType::User));
        self::assertTrue($this->userRoles->hasRole($this->ramon, RoleType::Admin));
    }

    /** De esto depende la autorización: que Ramón sea admin no hace admin a Begoña. */
    #[Test]
    public function the_roles_of_one_user_are_not_the_roles_of_another(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());
        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());
        $this->userRoles->assignRoleToUser($this->begona, $this->userRole->roleId());

        self::assertSame([[self::USER_ROLE_ID, RoleType::User]], $this->rolesOf($this->begona));
        self::assertFalse($this->userRoles->hasRole($this->begona, RoleType::Admin));
        self::assertTrue($this->userRoles->hasRole($this->begona, RoleType::User));
    }

    #[Test]
    public function removing_a_role_takes_away_only_that_role_from_only_that_user(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());
        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());
        $this->userRoles->assignRoleToUser($this->begona, $this->userRole->roleId());
        $this->userRoles->assignRoleToUser($this->begona, $this->adminRole->roleId());

        $this->userRoles->removeRole($this->ramon, $this->adminRole->roleId());

        self::assertSame([[self::USER_ROLE_ID, RoleType::User]], $this->rolesOf($this->ramon));
        self::assertFalse($this->userRoles->hasRole($this->ramon, RoleType::Admin));
        self::assertSame(
            [[self::ADMIN_ROLE_ID, RoleType::Admin], [self::USER_ROLE_ID, RoleType::User]],
            $this->rolesOf($this->begona),
            'Begoña conserva los suyos',
        );
    }

    #[Test]
    public function removing_a_role_the_user_does_not_have_changes_nothing(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());

        $this->userRoles->removeRole($this->ramon, $this->adminRole->roleId());
        $this->userRoles->removeRole($this->begona, $this->userRole->roleId());

        self::assertSame([[self::USER_ROLE_ID, RoleType::User]], $this->rolesOf($this->ramon));
        self::assertSame([], $this->rolesOf($this->begona));
    }

    /**
     * Asignar un rol que el usuario ya tiene es un error de quien llama (ver CLAUDE.md, Decisiones →
     * Aplicación): quien pueda repetir pregunta antes con hasRole(). El fake copia aquí la clave primaria
     * de `user_roles`, porque aceptarlo en silencio escondió un bug real en RegisterUserWithRole.
     */
    #[Test]
    public function assigning_a_role_the_user_already_has_is_rejected(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());

        $rejection = $this->catchFrom(fn() => $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId()));

        self::assertInstanceOf($this->rejectionOfARepeatedRow(), $rejection, 'repetir la pareja debe fallar');
        self::assertSame([[self::USER_ROLE_ID, RoleType::User]], $this->rolesOf($this->ramon), 'el rol sigue asignado, una vez');
    }

    #[Test]
    public function a_removed_role_can_be_assigned_again(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());
        $this->userRoles->removeRole($this->ramon, $this->adminRole->roleId());

        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());

        self::assertTrue($this->userRoles->hasRole($this->ramon, RoleType::Admin));
    }

    protected static function role(string $roleId, RoleType $type): Role
    {
        return Role::reconstitute(RoleId::fromString($roleId), $type);
    }

    /**
     * Los roles de un usuario como parejas [id, tipo], ordenadas por id: el puerto no promete ningún orden.
     *
     * @return list<array{string, RoleType}>
     */
    protected function rolesOf(UserId $userId): array
    {
        $roles = [];
        foreach ($this->userRoles->findByUserId($userId) as $role) {
            $roles[] = [$role->roleId()->value(), $role->roleType()];
        }
        usort($roles, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

        return $roles;
    }
}
