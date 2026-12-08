<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence;

use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El apoyo de los tests de integración, comprobado contra MySQL: que la conexión que reparte va a la base
 * de tests y no a la de la app, y que cada test recibe las tablas vacías pase lo que pase en el anterior.
 * TestDatabaseNameTest prueba la regla del nombre sin conexión; aquí se ve que TestDatabase la usa.
 *
 * Es apoyo de tests, no código de producción: #[CoversNothing].
 */
#[CoversNothing]
final class TestDatabaseTest extends TestCase
{
    private const RAMON = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const ROLE_ID = '019aff3e-5a1b-7c2d-8e3f-0000000000a1';

    private const AUTH_TABLES = ['users', 'verification_tokens', 'refresh_tokens', 'roles', 'user_roles'];

    #[Test]
    public function its_connections_use_a_test_database_and_never_the_one_of_the_app(): void
    {
        $shared = TestDatabase::withEmptyTables();
        $second = TestDatabase::secondConnection();

        // TestDatabase ya cargó el .env: DB_NAME es la base de la app.
        $appDatabase = strtolower((string) getenv('DB_NAME'));
        self::assertNotSame('', $appDatabase);

        foreach ([$shared, $second] as $connection) {
            $inUse = (string) Rows::read($connection, 'SELECT DATABASE() AS name')[0]['name'];

            self::assertNotSame($appDatabase, strtolower($inUse));
            self::assertTrue(
                str_ends_with($inUse, '_test') || str_contains($inUse, '_test_'),
                'la base en uso lleva la marca de base de tests',
            );
        }
    }

    /**
     * Dos ejecuciones a la vez sobre la misma base se estropearían una a la otra. Esta ejecución tiene el
     * turno (un bloqueo de MySQL con el nombre de la base), así que otra conexión que lo pida no lo recibe.
     */
    #[Test]
    public function while_it_is_in_use_nobody_else_gets_the_turn_for_the_test_database(): void
    {
        TestDatabase::withEmptyTables();
        $another = TestDatabase::secondConnection();

        $turn = Rows::read($another, 'SELECT GET_LOCK(DATABASE(), 0) AS taken, IS_FREE_LOCK(DATABASE()) AS free')[0];

        self::assertSame('0', $turn['taken'], 'otra conexión no recibe el turno');
        self::assertSame('0', $turn['free'], 'el turno está ocupado');
    }

    /** El esquema sale de database/migrations: están las cinco tablas de Auth. */
    #[Test]
    public function it_has_the_tables_the_migrations_create(): void
    {
        $tables = array_column(
            Rows::read(TestDatabase::withEmptyTables(), "SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()"),
            'name',
        );

        foreach (self::AUTH_TABLES as $expected) {
            self::assertContains($expected, $tables);
        }
    }

    /** Con filas en todas las tablas, incluidas las que dependen de otras por clave foránea. */
    #[Test]
    public function it_hands_over_every_table_empty(): void
    {
        $pdo = TestDatabase::withEmptyTables();
        $this->fillEveryTable($pdo);
        foreach (self::AUTH_TABLES as $table) {
            self::assertSame(1, Rows::count($pdo, $table), $table . ' tenía una fila');
        }

        TestDatabase::withEmptyTables();

        foreach (self::AUTH_TABLES as $table) {
            self::assertSame(0, Rows::count($pdo, $table), $table . ' quedó vacía');
        }
    }

    /** Un test que falla a media transacción no le deja al siguiente ni la transacción ni lo que escribió. */
    #[Test]
    public function it_rolls_back_a_transaction_that_was_left_open(): void
    {
        $pdo = TestDatabase::withEmptyTables();
        $pdo->beginTransaction();
        Rows::role($pdo, self::ROLE_ID, 'admin_role');

        TestDatabase::withEmptyTables();

        self::assertFalse($pdo->inTransaction());
        self::assertSame(0, Rows::count($pdo, 'roles'));
    }

    /** Para vaciar se apagan las claves foráneas un momento; tienen que volver a estar puestas. */
    #[Test]
    public function foreign_keys_are_enforced_again_after_emptying(): void
    {
        $pdo = TestDatabase::withEmptyTables();

        $this->expectException(PDOException::class);

        // Ni el rol ni el usuario existen: con las claves foráneas puestas, esto tiene que fallar.
        Rows::userRole($pdo, self::ROLE_ID, self::RAMON);
    }

    private function fillEveryTable(PDO $pdo): void
    {
        Rows::user($pdo, self::RAMON, 'ramon@example.com');
        Rows::role($pdo, self::ROLE_ID, 'admin_role');
        Rows::userRole($pdo, self::ROLE_ID, self::RAMON);
        Rows::verificationToken($pdo, '019aff3e-5a1b-7c2d-8e3f-0000000000b1', self::RAMON, str_repeat('a', 64));
        Rows::refreshToken($pdo, '019aff3e-5a1b-7c2d-8e3f-0000000000c1', self::RAMON, str_repeat('b', 64));
    }
}
