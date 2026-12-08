<?php

declare(strict_types=1);

namespace Tests\Contracts\Auth\Domain\Repository;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Repository\RoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;
use Throwable;

/**
 * Contrato de RoleRepositoryInterface: los mismos casos contra el adaptador de MySQL (RoleRepositoryTest)
 * y contra el fake (InMemoryRoleRepositoryTest). Ver UserRepositoryContractTestCase.
 *
 * Un rol no cambia después de creado, así que save() solo crea: repetir el id o el tipo es un error de
 * quien llama, y los dos repositorios lo rechazan (cada uno con su excepción).
 */
abstract class RoleRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const ADMIN_ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a1';
    protected const USER_ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a2';
    protected const UNKNOWN_ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a3';

    protected RoleRepositoryInterface $roles;

    protected function setUp(): void
    {
        $this->roles = $this->createRepository();
    }

    /** Un repositorio sin ningún rol guardado, como la tabla antes de `seed-roles`. */
    abstract protected function createRepository(): RoleRepositoryInterface;

    /** @return class-string<Throwable> lo que lanza este repositorio cuando se le repite una fila que no admite repetidos */
    abstract protected function rejectionOfARepeatedRow(): string;

    #[Test]
    public function it_finds_no_role_for_an_id_that_was_not_saved(): void
    {
        $this->roles->save(self::role(self::ADMIN_ROLE_ID, RoleType::Admin));

        self::assertNull($this->roles->findByRoleId(RoleId::fromString(self::UNKNOWN_ROLE_ID)));
    }

    /** Antes de `seed-roles` no hay roles: los casos de uso que buscan uno reciben null y lo tratan ellos. */
    #[Test]
    #[DataProvider('roleTypes')]
    public function it_finds_no_role_of_a_type_before_it_is_saved(RoleType $type): void
    {
        self::assertNull($this->roles->findByRoleType($type));
    }

    #[Test]
    #[DataProvider('roleTypes')]
    public function a_saved_role_comes_back_by_id_and_by_type(RoleType $type): void
    {
        $role = self::role(self::ADMIN_ROLE_ID, $type);

        $this->roles->save($role);

        self::assertSameRole($role, $this->roles->findByRoleId($role->roleId()));
        self::assertSameRole($role, $this->roles->findByRoleType($type));
    }

    /** @return array<string, array{RoleType}> */
    public static function roleTypes(): array
    {
        return [
            'rol de usuario' => [RoleType::User],
            'rol de administrador' => [RoleType::Admin],
        ];
    }

    #[Test]
    public function it_keeps_the_roles_apart(): void
    {
        $admin = self::role(self::ADMIN_ROLE_ID, RoleType::Admin);
        $user = self::role(self::USER_ROLE_ID, RoleType::User);
        $this->roles->save($admin);
        $this->roles->save($user);

        self::assertSameRole($admin, $this->roles->findByRoleType(RoleType::Admin));
        self::assertSameRole($admin, $this->roles->findByRoleId($admin->roleId()));
        self::assertSameRole($user, $this->roles->findByRoleType(RoleType::User));
        self::assertSameRole($user, $this->roles->findByRoleId($user->roleId()));
    }

    #[Test]
    public function saving_one_type_does_not_make_the_other_exist(): void
    {
        $this->roles->save(self::role(self::USER_ROLE_ID, RoleType::User));

        self::assertNull($this->roles->findByRoleType(RoleType::Admin));
    }

    #[Test]
    public function saving_the_same_role_twice_is_rejected(): void
    {
        $role = self::role(self::ADMIN_ROLE_ID, RoleType::Admin);
        $this->roles->save($role);

        $rejection = $this->catchFrom(fn() => $this->roles->save($role));

        self::assertInstanceOf($this->rejectionOfARepeatedRow(), $rejection, 'guardar dos veces el mismo rol debe fallar');
        self::assertSameRole($role, $this->roles->findByRoleId($role->roleId()));
    }

    /** El id basta para que sea "el mismo rol": con otro tipo tampoco entra, ni cambia el tipo del guardado. */
    #[Test]
    public function a_stored_id_cannot_be_saved_again_with_another_type(): void
    {
        $role = self::role(self::ADMIN_ROLE_ID, RoleType::Admin);
        $this->roles->save($role);

        $rejection = $this->catchFrom(fn() => $this->roles->save(self::role(self::ADMIN_ROLE_ID, RoleType::User)));

        self::assertInstanceOf($this->rejectionOfARepeatedRow(), $rejection, 'repetir el id de un rol debe fallar');
        self::assertSameRole($role, $this->roles->findByRoleId($role->roleId()));
        self::assertNull($this->roles->findByRoleType(RoleType::User), 'el tipo del segundo intento no quedó guardado');
    }

    /**
     * Solo hay un rol de cada tipo. Con dos, cada usuario podría tener "el rol de admin" con un id distinto
     * y findByRoleType() devolvería uno cualquiera. Es lo que para a un segundo `seed-roles`, que crea los
     * dos roles otra vez con ids nuevos.
     */
    #[Test]
    public function a_second_role_of_a_type_that_already_exists_is_rejected(): void
    {
        $first = self::role(self::ADMIN_ROLE_ID, RoleType::Admin);
        $second = self::role(self::USER_ROLE_ID, RoleType::Admin);
        $this->roles->save($first);

        $rejection = $this->catchFrom(fn() => $this->roles->save($second));

        self::assertInstanceOf($this->rejectionOfARepeatedRow(), $rejection, 'un segundo rol del mismo tipo debe fallar');
        self::assertSameRole($first, $this->roles->findByRoleType(RoleType::Admin));
        self::assertNull($this->roles->findByRoleId($second->roleId()), 'el segundo no quedó guardado');
    }

    protected static function role(string $roleId, RoleType $type): Role
    {
        return Role::reconstitute(RoleId::fromString($roleId), $type);
    }

    protected static function assertSameRole(Role $expected, ?Role $actual): void
    {
        self::assertNotNull($actual, 'el rol debería estar guardado');
        self::assertSame(
            [$expected->roleId()->value(), $expected->roleType()],
            [$actual->roleId()->value(), $actual->roleType()],
        );
    }
}
