<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Repository\UserRoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Infrastructure\Persistence\UserRoleRepository;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Auth\Domain\Repository\UserRoleRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de los roles de cada usuario, contra una base de verdad (la de tests: ver
 * TestDatabase).
 *
 * Hereda los casos del contrato, que son los mismos que pasa el fake (InMemoryUserRoleRepositoryTest), y
 * añade lo que solo hace MySQL: la clave primaria de `user_roles`, las claves foráneas y el borrado en
 * cascada.
 *
 * Los usuarios y los roles que exige cada caso se dejan puestos con SQL directo (Rows), no con sus
 * repositorios: así este test solo depende del adaptador que prueba.
 */
#[CoversClass(UserRoleRepository::class)]
#[UsesClass(Role::class)]
#[UsesClass(RoleId::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
final class UserRoleRepositoryTest extends UserRoleRepositoryContractTestCase
{
    /** Códigos de MySQL: "esa clave ya existe" y "la fila a la que apunta la clave foránea no existe". */
    private const DUPLICATE_ENTRY = 1062;
    private const NO_REFERENCED_ROW = 1452;

    private const NOBODY = '019aff3e-7c3d-7e4f-8a51-6c7d8e9fa0b1';
    private const UNSAVED_ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a3';

    private PDO $pdo;

    protected function createRepository(): UserRoleRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new UserRoleRepository($this->pdo);
    }

    protected function givenRole(string $roleId, RoleType $type): Role
    {
        Rows::role($this->pdo, $roleId, $type->value);

        return self::role($roleId, $type);
    }

    protected function givenUser(string $userId): UserId
    {
        Rows::user($this->pdo, $userId, 'usuario-' . substr($userId, -4) . '@example.com');

        return UserId::fromString($userId);
    }

    protected function rejectionOfARepeatedRow(): string
    {
        return PDOException::class;
    }

    #[Test]
    public function it_writes_one_row_per_assignment_with_the_user_and_the_role(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());
        $this->userRoles->assignRoleToUser($this->begona, $this->userRole->roleId());

        self::assertSame(
            [
                ['userId' => self::RAMON, 'roleId' => self::ADMIN_ROLE_ID],
                ['userId' => self::BEGONA, 'roleId' => self::USER_ROLE_ID],
            ],
            Rows::read($this->pdo, 'SELECT userId, roleId FROM user_roles ORDER BY userId'),
        );
    }

    /**
     * La regla que escondió un bug en RegisterUserWithRole: la pareja (rol, usuario) es la clave primaria.
     * Lo que el contrato llama "rechazo" es aquí ese error de MySQL, y la fila no se duplica.
     */
    #[Test]
    public function a_repeated_assignment_is_stopped_by_the_primary_key(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());

        $rejection = $this->catchFrom(fn() => $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId()));

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::DUPLICATE_ENTRY, $rejection->errorInfo[1] ?? null);
        self::assertSame(1, Rows::count($this->pdo, 'user_roles'));
    }

    /** El fake lo acepta: no tiene claves foráneas. */
    #[Test]
    public function a_role_cannot_be_assigned_to_a_user_that_does_not_exist(): void
    {
        $rejection = $this->catchFrom(
            fn() => $this->userRoles->assignRoleToUser(UserId::fromString(self::NOBODY), $this->userRole->roleId()),
        );

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::NO_REFERENCED_ROW, $rejection->errorInfo[1] ?? null);
        self::assertSame(0, Rows::count($this->pdo, 'user_roles'));
    }

    /** El fake lo acepta y después no lo enseña; MySQL no deja ni guardarlo. */
    #[Test]
    public function a_role_that_is_not_stored_cannot_be_assigned(): void
    {
        $rejection = $this->catchFrom(
            fn() => $this->userRoles->assignRoleToUser($this->ramon, RoleId::fromString(self::UNSAVED_ROLE_ID)),
        );

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::NO_REFERENCED_ROW, $rejection->errorInfo[1] ?? null);
        self::assertSame(0, Rows::count($this->pdo, 'user_roles'));
    }

    /** ON DELETE CASCADE: al borrar un usuario se van sus roles, y solo los suyos. */
    #[Test]
    public function deleting_a_user_takes_its_roles_with_it(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());
        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());
        $this->userRoles->assignRoleToUser($this->begona, $this->userRole->roleId());

        Rows::write($this->pdo, 'DELETE FROM users WHERE userId = :userId', ['userId' => self::RAMON]);

        self::assertSame([], $this->userRoles->findByUserId($this->ramon));
        self::assertSame([[self::USER_ROLE_ID, RoleType::User]], $this->rolesOf($this->begona));
        self::assertSame(1, Rows::count($this->pdo, 'user_roles'));
    }

    /** ON DELETE CASCADE también por el otro lado: si se borra un rol, nadie lo conserva. */
    #[Test]
    public function deleting_a_role_takes_it_away_from_everyone(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->userRole->roleId());
        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());
        $this->userRoles->assignRoleToUser($this->begona, $this->adminRole->roleId());

        Rows::write($this->pdo, 'DELETE FROM roles WHERE roleId = :roleId', ['roleId' => self::ADMIN_ROLE_ID]);

        self::assertSame([[self::USER_ROLE_ID, RoleType::User]], $this->rolesOf($this->ramon));
        self::assertSame([], $this->rolesOf($this->begona));
        self::assertFalse($this->userRoles->hasRole($this->begona, RoleType::Admin));
    }

    /** El tipo llega por el JOIN con `roles`: uno desconocido es un dato corrupto, no un ValueError. */
    #[Test]
    public function a_role_of_the_user_with_a_type_the_code_does_not_know_is_corrupted_data(): void
    {
        $this->userRoles->assignRoleToUser($this->ramon, $this->adminRole->roleId());
        Rows::write($this->pdo, "UPDATE roles SET roleType = 'jefe_role' WHERE roleId = :roleId", ['roleId' => self::ADMIN_ROLE_ID]);

        $this->expectException(CorruptedPersistedDataException::class);

        $this->userRoles->findByUserId($this->ramon);
    }
}
