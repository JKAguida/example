<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence;

use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\TestDatabase;

/**
 * La conexión a MySQL que usan la app (SharedContainerConfig) y los tests (TestDatabase): la misma, para que
 * un cambio en ella llegue a los dos. Se prueba contra la base de tests, nunca la de DB_NAME.
 */
#[CoversClass(MySqlConnection::class)]
#[UsesClass(EnvironmentLoader::class)]
final class MySqlConnectionTest extends TestCase
{
    /**
     * La app trabaja en UTC y manda las fechas como texto sin zona: la sesión tiene que estar en UTC para
     * que MySQL guarde en las columnas TIMESTAMP el instante que la app quiso decir (ver StoredDatesTest).
     */
    #[Test]
    public function the_session_works_in_utc_whatever_the_zone_of_the_server(): void
    {
        $pdo = self::open(TestDatabase::nameInUse());

        self::assertSame('+00:00', self::valueOf($pdo, 'SELECT @@session.time_zone'));
        self::assertSame(0, (int) self::valueOf($pdo, 'SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())'));
    }

    /**
     * En MySQL 8 el juego de caracteres por defecto ya es utf8mb4: en este servidor, quitar el charset del
     * DSN no hace fallar el test. Queda como guarda para un servidor con otro por defecto.
     */
    #[Test]
    public function it_talks_utf8mb4_with_the_server(): void
    {
        $pdo = self::open(TestDatabase::nameInUse());

        self::assertSame('utf8mb4', self::valueOf($pdo, 'SELECT @@session.character_set_client'));
    }

    #[Test]
    public function it_uses_the_database_it_is_given(): void
    {
        $pdo = self::open(TestDatabase::nameInUse());

        self::assertSame(TestDatabase::nameInUse(), self::valueOf($pdo, 'SELECT DATABASE()'));
    }

    /** Sin base: para crearla (TestDatabase la borra y la crea de nuevo). La sesión también va en UTC. */
    #[Test]
    public function without_a_database_it_connects_to_the_server_only(): void
    {
        $pdo = self::open(null);

        self::assertNull(self::valueOf($pdo, 'SELECT DATABASE()'));
        self::assertSame('+00:00', self::valueOf($pdo, 'SELECT @@session.time_zone'));
    }

    private static function valueOf(\PDO $pdo, string $sql): mixed
    {
        $statement = $pdo->query($sql);
        self::assertInstanceOf(\PDOStatement::class, $statement, $sql);

        return $statement->fetchColumn();
    }

    private static function open(?string $database): \PDO
    {
        TestDatabase::withEmptyTables(); // se asegura de que la base de tests existe y es la de los tests

        return MySqlConnection::open(
            EnvironmentLoader::envOrFail('DB_HOST'),
            $database,
            EnvironmentLoader::envOrFail('DB_USER'),
            EnvironmentLoader::envOrFail('DB_PASSWORD'),
        );
    }
}
