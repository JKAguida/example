<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Entity\Role;
use App\Auth\Domain\Repository\RoleRepositoryInterface;
use App\Auth\Domain\ValueObject\RoleId;
use App\Auth\Domain\ValueObject\RoleType;
use App\Auth\Infrastructure\Persistence\RoleRepository;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Auth\Domain\Repository\RoleRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de los roles, contra una base de verdad (la de tests: ver TestDatabase).
 *
 * Hereda los casos del contrato, que son los mismos que pasa el fake (InMemoryRoleRepositoryTest), y añade
 * lo que solo se ve en MySQL: la fila que queda escrita y por qué regla de la tabla se rechaza cada
 * repetición.
 */
#[CoversClass(RoleRepository::class)]
#[UsesClass(Role::class)]
#[UsesClass(RoleId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(EnvironmentLoader::class)]
final class RoleRepositoryTest extends RoleRepositoryContractTestCase
{
    /** Código de MySQL para "esa clave ya existe" (clave primaria o índice único). */
    private const DUPLICATE_ENTRY = 1062;

    private PDO $pdo;

    protected function createRepository(): RoleRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new RoleRepository($this->pdo);
    }

    protected function rejectionOfARepeatedRow(): string
    {
        return PDOException::class;
    }

    /**
     * El tipo se guarda con el valor del enum ('admin_role'), no con su nombre ('Admin'). Es el formato de
     * las filas que `seed-roles` ya dejó en la base real: si cambiara, esas filas dejarían de leerse.
     */
    #[Test]
    public function it_writes_the_id_and_the_value_of_the_type(): void
    {
        $this->roles->save(self::role(self::ADMIN_ROLE_ID, RoleType::Admin));
        $this->roles->save(self::role(self::USER_ROLE_ID, RoleType::User));

        self::assertSame(
            [
                ['roleId' => self::ADMIN_ROLE_ID, 'roleType' => 'admin_role'],
                ['roleId' => self::USER_ROLE_ID, 'roleType' => 'user_role'],
            ],
            Rows::read($this->pdo, 'SELECT roleId, roleType FROM roles ORDER BY roleId'),
        );
    }

    /** Las filas que ya existen (las de `seed-roles`) se leen aunque no las haya escrito este adaptador. */
    #[Test]
    public function it_reads_the_rows_that_seed_roles_left(): void
    {
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'admin_role');

        self::assertSameRole(self::role(self::ADMIN_ROLE_ID, RoleType::Admin), $this->roles->findByRoleType(RoleType::Admin));
    }

    /** Lo que el contrato llama "rechazo" es, en MySQL, la clave primaria: no se añade una segunda fila. */
    #[Test]
    public function a_repeated_id_is_stopped_by_the_primary_key(): void
    {
        $this->roles->save(self::role(self::ADMIN_ROLE_ID, RoleType::Admin));

        $rejection = $this->catchFrom(fn() => $this->roles->save(self::role(self::ADMIN_ROLE_ID, RoleType::User)));

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::DUPLICATE_ENTRY, $rejection->errorInfo[1] ?? null);
        self::assertStringContainsString('PRIMARY', $rejection->getMessage());
        self::assertSame(
            [['roleId' => self::ADMIN_ROLE_ID, 'roleType' => 'admin_role']],
            Rows::read($this->pdo, 'SELECT roleId, roleType FROM roles'),
            'el rol guardado sigue siendo el primero',
        );
    }

    /** Y el segundo rol de un tipo lo para el índice único UK_role_type. */
    #[Test]
    public function a_repeated_type_is_stopped_by_the_unique_key(): void
    {
        $this->roles->save(self::role(self::ADMIN_ROLE_ID, RoleType::Admin));

        $rejection = $this->catchFrom(fn() => $this->roles->save(self::role(self::USER_ROLE_ID, RoleType::Admin)));

        self::assertInstanceOf(PDOException::class, $rejection);
        self::assertSame(self::DUPLICATE_ENTRY, $rejection->errorInfo[1] ?? null);
        self::assertStringContainsString('UK_role_type', $rejection->getMessage());
        self::assertSame(1, Rows::count($this->pdo, 'roles'));
    }

    #[Test]
    public function a_stored_id_that_is_not_a_uuid_v7_is_corrupted_data(): void
    {
        Rows::role($this->pdo, '019aff3e-5a1b-4c2d-8e3f-0000000000a1', 'admin_role');

        $this->expectException(CorruptedPersistedDataException::class);

        $this->roles->findByRoleType(RoleType::Admin);
    }

    /** Un tipo que el código no conoce es un dato corrupto (500 CORRUPTED_DATA), no un ValueError (ver RoleTypeTest). */
    #[Test]
    public function a_stored_role_type_the_code_does_not_know_is_corrupted_data(): void
    {
        Rows::role($this->pdo, self::ADMIN_ROLE_ID, 'jefe_role');

        $this->expectException(CorruptedPersistedDataException::class);

        $this->roles->findByRoleId(RoleId::fromString(self::ADMIN_ROLE_ID));
    }
}
