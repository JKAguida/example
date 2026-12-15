<?php

declare(strict_types=1);

namespace Tests\Support\Database;

use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Infrastructure\Persistence\Migration\MigrationDirectory;
use App\Shared\Infrastructure\Persistence\Migration\MigrationFile;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use PDO;
use PDOException;
use RuntimeException;

/**
 * La base de MySQL de los tests de integración.
 *
 * - Es otra base del mismo servidor: <DB_NAME>_test, con las credenciales del .env. Para usar otro nombre
 *   (dos ejecuciones a la vez, por ejemplo) está la variable de entorno DB_TEST_NAME. El nombre pasa
 *   siempre por TestDatabaseName, que se niega si no es claramente una base de tests.
 * - Una base, una ejecución: la que llega mientras otra la usa falla con el motivo, sin tocar nada.
 * - La primera vez que un test la pide se borra y se crea de nuevo con database/migrations/*.sql, en orden
 *   numérico. Así el esquema de los tests es siempre el de las migraciones. Es una vez por ejecución de
 *   PHPUnit, no por test.
 * - Cada test empieza con las tablas vacías (withEmptyTables()).
 * - La conexión se abre igual que en SharedContainerConfig: mismo DSN y sin opciones, para que los
 *   adaptadores se prueben con lo que tienen en la app (errores como excepciones, utf8mb4, la zona horaria
 *   que traiga la sesión). Es una sola por ejecución: los repositorios y el TransactionManager de un test
 *   reciben la misma instancia, como en la app.
 *
 * Si MySQL no responde, los tests fallan con el motivo. No se saltan: un test saltado no avisa de nada.
 */
final class TestDatabase
{
    private static ?PDO $connection = null;

    /** La conexión que tiene el turno de la base de tests (ver serverWithTheTurn()). */
    private static ?PDO $turn = null;

    /** Resuelto una sola vez: todas las conexiones de una ejecución van a la misma base. */
    private static ?TestDatabaseName $name = null;

    /** DB_TEST_NAME tal como venía en el proceso, antes de que el .env pudiera pisarla. */
    private static ?string $requestedOnTheCommandLine = null;

    /** @var list<string> las tablas que crearon las migraciones */
    private static array $tables = [];

    private function __construct()
    {
    }

    /** La conexión compartida, con todas las tablas vacías y sin transacción abierta. */
    public static function withEmptyTables(): PDO
    {
        $pdo = self::connection();

        // Un test que falló a media transacción no debe dejarla abierta para el siguiente.
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        // Sin comprobar claves foráneas mientras se vacía: así no importa el orden de las tablas.
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (self::$tables as $table) {
                $pdo->exec('DELETE FROM `' . $table . '`');
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }

        return $pdo;
    }

    /**
     * Otra conexión a la misma base, nueva en cada llamada. Sirve para mirar "desde fuera": lo que no se ha
     * confirmado con commit no se ve desde aquí.
     */
    public static function secondConnection(): PDO
    {
        // Primero la compartida: es la que se asegura de que la base existe.
        self::connection();

        $second = self::open(self::name());
        // Si un test hace que esta conexión espere un bloqueo de la compartida, que falle en dos segundos
        // y no en los cincuenta que espera MySQL por defecto. La compartida no se toca: va como en la app.
        $second->exec('SET SESSION innodb_lock_wait_timeout = 2');

        return $second;
    }

    /** El nombre de la base de tests que usa esta ejecución, para pasárselo a un proceso hijo. */
    public static function nameInUse(): string
    {
        self::connection();

        return self::name()->value();
    }

    /**
     * Para un proceso hijo que lanza un test (dos peticiones a la vez): una conexión a la base de tests que
     * ya preparó el proceso de PHPUnit. El nombre le llega en DB_TEST_NAME y pasa el mismo seguro que
     * siempre, pero no pide el turno (lo tiene el padre) ni reconstruye la base.
     */
    public static function connectionForAChildProcess(): PDO
    {
        return self::open(self::name());
    }

    /**
     * Una base aparte y sin ninguna tabla, recién creada en cada llamada: para los tests de las migraciones, que
     * crean y rompen su propio esquema sin tocar el que comparten los demás. Lleva el nombre de la base de tests
     * con "_migrations" detrás, que pasa el mismo seguro, y la protege el mismo turno. Al terminar hay que
     * borrarla con dropSeparateDatabase().
     */
    public static function emptySeparateDatabase(): PDO
    {
        self::dropSeparateDatabase();
        $name = self::separateName();
        self::serverWithTheTurn(self::name())->exec('CREATE DATABASE ' . $name->quoted());

        return self::open($name);
    }

    public static function dropSeparateDatabase(): void
    {
        self::serverWithTheTurn(self::name())->exec('DROP DATABASE IF EXISTS ' . self::separateName()->quoted());
    }

    private static function separateName(): TestDatabaseName
    {
        $shared = self::name()->value();

        return TestDatabaseName::resolve(EnvironmentLoader::envOrFail('DB_NAME'), $shared . '_migrations');
    }

    private static function connection(): PDO
    {
        if (self::$connection === null) {
            // El nombre se resuelve antes de abrir ninguna conexión: si no pasa el seguro, la excepción
            // sale de aquí y no se llega a ejecutar nada.
            $name = self::name();

            self::rebuild(self::serverWithTheTurn($name), $name);

            $pdo = self::open($name);
            self::$tables = self::tablesOf($pdo);
            self::$connection = $pdo;
        }

        return self::$connection;
    }

    /** Lee el .env y resuelve el nombre de la base de tests. No abre ninguna conexión. */
    private static function name(): TestDatabaseName
    {
        if (self::$name !== null) {
            return self::$name;
        }

        // EnvironmentLoader pisa las variables del proceso con las del .env, así que DB_TEST_NAME se lee
        // antes, y una sola vez: la que se pasa por la línea de comandos manda sobre la del archivo.
        self::$requestedOnTheCommandLine ??= (string) getenv('DB_TEST_NAME');

        if (!is_file(self::projectRoot() . '/.env')) {
            throw new RuntimeException(
                'Falta el archivo .env: los tests de integración sacan de él las credenciales de MySQL (cp .env.template .env).',
            );
        }
        EnvironmentLoader::load();

        $requested = self::$requestedOnTheCommandLine !== '' ? self::$requestedOnTheCommandLine : (string) getenv('DB_TEST_NAME');

        return self::$name = TestDatabaseName::resolve(EnvironmentLoader::envOrFail('DB_NAME'), $requested);
    }

    /**
     * Pide el turno para usar la base de tests: un bloqueo con nombre de MySQL (GET_LOCK) que lleva el nombre
     * de la base. Dos ejecuciones a la vez sobre la misma base se estropearían una a la otra (la segunda
     * borra la base a media ejecución de la primera, o le vacía las tablas), así que la segunda se detiene
     * aquí, antes de borrar nada. No espera: falla y dice cómo usar otra base.
     *
     * El turno es de la conexión que lo pidió y MySQL lo suelta cuando se cierra. Por eso se guarda hasta
     * que acabe el proceso, y es la que se devuelve: una conexión al servidor sin base elegida.
     */
    private static function serverWithTheTurn(TestDatabaseName $name): PDO
    {
        if (self::$turn !== null) {
            return self::$turn;
        }

        $server = self::open(null);
        $statement = $server->prepare('SELECT GET_LOCK(?, 0)');
        $statement->execute([$name->value()]);
        $taken = $statement->fetchColumn();

        // 1: el turno es nuestro. 0: lo tiene otra conexión. NULL: MySQL no pudo comprobarlo.
        if ($taken !== 1 && $taken !== '1') {
            throw new RuntimeException(sprintf(
                'Otra ejecución de los tests está usando la base "%1$s" ahora mismo. Espera a que termine o usa otra base: DB_TEST_NAME=%1$s_2 composer test',
                $name->value(),
            ));
        }

        return self::$turn = $server;
    }

    /** Borra la base de tests, la crea y le aplica las migraciones. */
    private static function rebuild(PDO $server, TestDatabaseName $name): void
    {
        $server->exec('DROP DATABASE IF EXISTS ' . $name->quoted());
        $server->exec('CREATE DATABASE ' . $name->quoted());
        $server->exec('USE ' . $name->quoted());

        foreach (self::migrations() as $file) {
            try {
                // Un archivo puede traer varias sentencias: exec() las ejecuta todas y falla si falla
                // cualquiera, no solo la primera (comprobado con PHP 8.3).
                $server->exec($file->sql());
            } catch (PDOException $e) {
                throw new RuntimeException(
                    sprintf('La migración %s falló al crear la base de tests: %s', $file->name(), $e->getMessage()),
                    0,
                    $e,
                );
            }
        }
    }

    /**
     * El mismo listado que usa el comando `migrate`. Solo se comparte eso: el SQL se ejecuta aquí, para que un
     * fallo al registrar o aplicar migraciones no tumbe los demás tests de integración.
     *
     * @return non-empty-list<MigrationFile>
     */
    private static function migrations(): array
    {
        return (new MigrationDirectory(self::projectRoot() . '/database/migrations'))->files();
    }

    /**
     * Abre la misma conexión que la app (MySqlConnection): un cambio en ella, como la sesión en UTC, llega
     * también a los tests.
     *
     * @param ?TestDatabaseName $database null: sin base elegida, solo para crearla
     */
    private static function open(?TestDatabaseName $database): PDO
    {
        $host = EnvironmentLoader::envOrFail('DB_HOST');

        try {
            $pdo = MySqlConnection::open($host, $database?->value(), EnvironmentLoader::envOrFail('DB_USER'), EnvironmentLoader::envOrFail('DB_PASSWORD'));
        } catch (PDOException $e) {
            throw new RuntimeException(
                sprintf(
                    'Los tests de integración necesitan MySQL y no se pudo conectar (DB_HOST=%s, con el usuario y la contraseña del .env): %s',
                    $host,
                    $e->getMessage(),
                ),
                0,
                $e,
            );
        }

        if ($database !== null) {
            self::ensureItUses($pdo, $database);
        }

        return $pdo;
    }

    /**
     * Segunda mitad del seguro: el nombre ya pasó su comprobación, y aquí se le pregunta a MySQL si la
     * conexión está de verdad en esa base antes de entregarla. No se conoce un camino que la lleve a otra
     * (si DB_HOST trajera su propio "dbname=", PDO usa el último, que es el de tests), pero comprobarlo
     * cuesta una consulta y deja de depender de cómo se arma el DSN.
     */
    private static function ensureItUses(PDO $pdo, TestDatabaseName $database): void
    {
        $statement = $pdo->query('SELECT DATABASE()');
        $inUse = $statement === false ? null : $statement->fetchColumn();

        if (!is_string($inUse) || strcasecmp($inUse, $database->value()) !== 0) {
            throw new UnsafeTestDatabaseException(sprintf(
                'La conexión de los tests no quedó en la base de tests "%s": no se ejecuta nada en ella. Revisa DB_HOST en el .env.',
                $database->value(),
            ));
        }
    }

    /** @return list<string> */
    private static function tablesOf(PDO $pdo): array
    {
        $statement = $pdo->query(
            "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'",
        );

        $tables = [];
        if ($statement !== false) {
            foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $table) {
                if (is_string($table)) {
                    $tables[] = $table;
                }
            }
        }
        if ($tables === []) {
            throw new RuntimeException('La base de tests quedó sin tablas: las migraciones no crearon ninguna.');
        }

        return $tables;
    }

    private static function projectRoot(): string
    {
        return dirname(__DIR__, 3);
    }
}
