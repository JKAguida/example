<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence\Migration;

use App\Shared\Infrastructure\Persistence\Migration\MigrationDirectory;
use App\Shared\Infrastructure\Persistence\Migration\MigrationException;
use App\Shared\Infrastructure\Persistence\Migration\MigrationFile;
use App\Shared\Infrastructure\Persistence\Migration\MigrationRegistry;
use App\Shared\Infrastructure\Persistence\Migration\MigrationState;
use App\Shared\Infrastructure\Persistence\Migration\MigrationStatus;
use App\Shared\Infrastructure\Persistence\Migration\Migrator;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\MigrationFolder;
use Tests\Support\Database\MigrationRows;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/** Contra MySQL, con migraciones de mentira en una carpeta temporal y en una base aparte (ver TestDatabase). */
#[CoversClass(Migrator::class)]
#[CoversClass(MigrationStatus::class)]
#[UsesClass(MigrationDirectory::class)]
#[UsesClass(MigrationFile::class)]
#[UsesClass(MigrationRegistry::class)]
#[UsesClass(MySqlConnection::class)]
final class MigratorTest extends TestCase
{
    private PDO $pdo;
    private MigrationFolder $folder;

    protected function setUp(): void
    {
        $this->folder = MigrationFolder::create();
        $this->pdo = TestDatabase::emptySeparateDatabase();
    }

    protected function tearDown(): void
    {
        $this->folder->delete();
        TestDatabase::dropSeparateDatabase();
    }

    #[Test]
    public function in_an_empty_database_every_migration_is_pending(): void
    {
        $this->folder->add('002_b.sql');
        $this->folder->add('001_a.sql');

        self::assertEquals(
            [
                new MigrationStatus('001', '001_a.sql', MigrationState::Pending),
                new MigrationStatus('002', '002_b.sql', MigrationState::Pending),
            ],
            $this->migrator()->status(),
        );
        self::assertFalse(MigrationRows::tableExists($this->pdo), 'consultar no crea la tabla');
    }

    #[Test]
    public function each_migration_has_the_state_that_is_registered(): void
    {
        $this->addRegistered('001_a.sql', 'applied');
        $this->addRegistered('002_b.sql', 'incomplete');
        $this->folder->add('003_c.sql');

        self::assertEquals(
            [
                new MigrationStatus('001', '001_a.sql', MigrationState::Applied),
                new MigrationStatus('002', '002_b.sql', MigrationState::Incomplete),
                new MigrationStatus('003', '003_c.sql', MigrationState::Pending),
            ],
            $this->migrator()->status(),
        );
    }

    /** Una que se saltó: lo registrado no tiene por qué ser seguido. */
    #[Test]
    public function a_migration_without_a_row_is_pending_even_if_later_ones_are_applied(): void
    {
        $this->folder->add('001_a.sql');
        $this->addRegistered('002_b.sql', 'applied');

        self::assertSame(
            [MigrationState::Pending, MigrationState::Applied],
            array_map(static fn(MigrationStatus $status): MigrationState => $status->state(), $this->migrator()->status()),
        );
    }

    #[Test]
    public function a_file_that_changed_after_being_registered_is_marked_and_keeps_its_state(): void
    {
        $this->addRegistered('001_a.sql', 'applied');
        $this->folder->add('001_a.sql', 'SELECT 2;');

        self::assertEquals(
            [new MigrationStatus('001', '001_a.sql', MigrationState::Applied, modified: true)],
            $this->migrator()->status(),
        );
    }

    /** Sale en su sitio por número, con el nombre que se registró. */
    #[Test]
    public function a_registered_migration_without_a_file_is_listed_and_marked(): void
    {
        $this->folder->add('001_a.sql');
        $this->folder->add('100_c.sql');
        (new MigrationRegistry($this->pdo))->createTable();
        MigrationRows::add($this->pdo, '020', '020_gone.sql', 'applied', str_repeat('a', 64));

        self::assertEquals(
            [
                new MigrationStatus('001', '001_a.sql', MigrationState::Pending),
                new MigrationStatus('020', '020_gone.sql', MigrationState::Applied, fileMissing: true),
                new MigrationStatus('100', '100_c.sql', MigrationState::Pending),
            ],
            $this->migrator()->status(),
        );
    }

    #[Test]
    public function a_database_with_tables_and_without_the_registry_table_lacks_registry(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');

        self::assertTrue($this->migrator()->lacksRegistry());
        self::assertFalse(MigrationRows::tableExists($this->pdo), 'consultar no crea la tabla');
    }

    #[Test]
    public function a_database_with_tables_and_nothing_registered_lacks_registry(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        (new MigrationRegistry($this->pdo))->createTable();

        self::assertTrue($this->migrator()->lacksRegistry());
    }

    #[Test]
    public function an_empty_database_does_not_lack_registry(): void
    {
        self::assertFalse($this->migrator()->lacksRegistry());
    }

    /** Queda así si falla la primera migración y se devuelve a pendiente: sigue siendo una base vacía. */
    #[Test]
    public function the_registry_table_alone_does_not_count_as_having_tables(): void
    {
        (new MigrationRegistry($this->pdo))->createTable();

        self::assertFalse($this->migrator()->lacksRegistry());
    }

    #[Test]
    public function a_database_with_something_registered_does_not_lack_registry(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        $this->addRegistered('001_a.sql', 'applied');

        self::assertFalse($this->migrator()->lacksRegistry());
    }

    #[Test]
    public function the_baseline_registers_as_applied_up_to_that_number_and_runs_nothing(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        $this->folder->add('001_a.sql', 'CREATE TABLE from_001 (id INT);');
        $this->folder->add('002_b.sql', 'CREATE TABLE from_002 (id INT);');
        $this->folder->add('003_c.sql', 'CREATE TABLE from_003 (id INT);');

        self::assertSame(2, $this->migrator()->baseline('002'));

        self::assertEquals(
            [
                new MigrationStatus('001', '001_a.sql', MigrationState::Applied),
                new MigrationStatus('002', '002_b.sql', MigrationState::Applied),
                new MigrationStatus('003', '003_c.sql', MigrationState::Pending),
            ],
            $this->migrator()->status(),
        );
        self::assertSame([], Rows::read($this->pdo, "SHOW TABLES LIKE 'from%'"), 'no se ejecutó el SQL de ninguna');
    }

    /** schema_migrations puede existir sin filas: sigue siendo una base sin registro. */
    #[Test]
    public function the_baseline_works_if_the_registry_table_is_there_but_empty(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        (new MigrationRegistry($this->pdo))->createTable();
        $this->folder->add('001_a.sql');

        self::assertSame(1, $this->migrator()->baseline('001'));
    }

    #[Test]
    public function a_second_baseline_is_refused_and_changes_nothing(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        $this->folder->add('001_a.sql');
        $this->folder->add('002_b.sql');
        $this->migrator()->baseline('001');

        $this->assertBaselineIsRefused('002', 'ya tiene migraciones registradas');

        self::assertSame(1, Rows::count($this->pdo, 'schema_migrations'));
    }

    #[Test]
    public function the_baseline_is_refused_in_an_empty_database(): void
    {
        $this->folder->add('001_a.sql');

        $this->assertBaselineIsRefused('001', 'está vacía');

        self::assertFalse(MigrationRows::tableExists($this->pdo));
    }

    /** "1" tampoco vale: el número son las tres cifras del archivo. */
    #[Test]
    public function the_baseline_is_refused_if_no_file_has_that_number(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        $this->folder->add('001_a.sql');

        foreach (['999', '1', ''] as $number) {
            $this->assertBaselineIsRefused($number, 'Ningún archivo de migración tiene el número "' . $number . '"');
        }

        self::assertFalse(MigrationRows::tableExists($this->pdo));
    }

    /** Con solo algunas registradas, repetirlo se negaría. El fallo lo provoca un CHECK que no admite la segunda. */
    #[Test]
    public function if_the_baseline_fails_halfway_nothing_is_registered(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        (new MigrationRegistry($this->pdo))->createTable();
        $this->pdo->exec("ALTER TABLE schema_migrations ADD CONSTRAINT CK_test CHECK (number <> '002')");
        $this->folder->add('001_a.sql');
        $this->folder->add('002_b.sql');

        try {
            $this->migrator()->baseline('002');
            self::fail('el baseline tenía que fallar');
        } catch (PDOException) {
            self::assertSame(0, Rows::count($this->pdo, 'schema_migrations'));
            self::assertFalse($this->pdo->inTransaction());
        }
    }

    #[Test]
    public function applying_a_migration_runs_all_its_statements_and_registers_it(): void
    {
        $this->folder->add('001_a.sql', "CREATE TABLE a (id INT);\nINSERT INTO a VALUES (7);\n");
        $this->folder->add('002_b.sql');

        $this->migrator()->apply('001');

        self::assertSame([['id' => '7']], Rows::read($this->pdo, 'SELECT id FROM a'));
        self::assertEquals(
            [
                new MigrationStatus('001', '001_a.sql', MigrationState::Applied),
                new MigrationStatus('002', '002_b.sql', MigrationState::Pending),
            ],
            $this->migrator()->status(),
        );
    }

    /** Las filas de un SELECT sin leer no dejaban registrarla: quedaba incompleta después de haber terminado. */
    #[Test]
    #[DataProvider('migrationsWithASelect')]
    public function a_migration_that_returns_rows_is_also_registered_as_applied(string $sql): void
    {
        $this->folder->add('001_a.sql', $sql);

        $this->migrator()->apply('001');

        self::assertSame(MigrationState::Applied, $this->migrator()->status()[0]->state());
        self::assertCount(1, Rows::read($this->pdo, "SHOW TABLES LIKE 'a'"));
    }

    /** @return array<string, array{string}> */
    public static function migrationsWithASelect(): array
    {
        return [
            'al final' => ['CREATE TABLE a (id INT); SELECT 1 UNION SELECT 2;'],
            'al principio' => ['SELECT 1 UNION SELECT 2; CREATE TABLE a (id INT);'],
        ];
    }

    #[Test]
    public function a_statement_that_fails_after_a_select_is_not_missed(): void
    {
        $this->folder->add('001_a.sql', 'SELECT 1; INSERT INTO missing VALUES (1);');

        self::assertStringContainsString('quedó incompleta', $this->refusal(fn() => $this->migrator()->apply('001')));
        self::assertSame(MigrationState::Incomplete, $this->migrator()->status()[0]->state());
    }

    /** Las del proyecto, comparadas con la base que TestDatabase crea ejecutando los archivos por su cuenta. */
    #[Test]
    public function applying_every_migration_of_the_project_gives_the_same_schema_as_running_the_files(): void
    {
        $migrator = new Migrator(
            $this->pdo,
            new MigrationDirectory(dirname(__DIR__, 5) . '/database/migrations'),
            new MigrationRegistry($this->pdo),
        );

        foreach ($migrator->status() as $migration) {
            $migrator->apply($migration->number());
        }

        $expected = self::schemaOf(TestDatabase::withEmptyTables());
        self::assertNotSame([], $expected);
        $actual = self::schemaOf($this->pdo);
        unset($actual['schema_migrations']);
        self::assertSame($expected, $actual);
    }

    #[Test]
    public function if_the_second_statement_fails_the_migration_is_left_incomplete(): void
    {
        $this->folder->add('001_a.sql', 'CREATE TABLE a (id INT); INSERT INTO missing VALUES (1); CREATE TABLE c (id INT);');

        $message = $this->refusal(fn() => $this->migrator()->apply('001'));

        self::assertStringContainsString('001_a.sql', $message);
        self::assertStringContainsString("missing' doesn't exist", $message, 'el error de MySQL');
        self::assertStringContainsString('--mark-applied=001', $message);
        self::assertStringContainsString('--mark-pending=001', $message);
        self::assertSame(MigrationState::Incomplete, $this->migrator()->status()[0]->state());
        self::assertCount(1, Rows::read($this->pdo, "SHOW TABLES LIKE 'a'"), 'MySQL no deshace la primera');
        self::assertSame([], Rows::read($this->pdo, "SHOW TABLES LIKE 'c'"), 'la tercera no se ejecuta');
    }

    /** PHP lo rechaza antes de llegar a MySQL, con otra excepción: tiene que quedar igual de claro. */
    #[Test]
    public function an_empty_file_also_leaves_the_migration_incomplete(): void
    {
        $this->folder->add('001_a.sql', '');

        self::assertStringContainsString('quedó incompleta', $this->refusal(fn() => $this->migrator()->apply('001')));
        self::assertSame(MigrationState::Incomplete, $this->migrator()->status()[0]->state());
    }

    #[Test]
    public function with_an_incomplete_migration_no_other_is_applied(): void
    {
        $this->addRegistered('001_a.sql', 'incomplete');
        $this->folder->add('002_b.sql', 'CREATE TABLE b (id INT);');

        $message = $this->refusal(fn() => $this->migrator()->apply('002'));

        self::assertStringContainsString('"001_a.sql" está incompleta', $message);
        self::assertStringContainsString('--mark-applied=001', $message);
        self::assertStringContainsString('--mark-pending=001', $message);
        self::assertSame([], Rows::read($this->pdo, "SHOW TABLES LIKE 'b'"));
    }

    #[Test]
    public function without_incomplete_migrations_there_is_nothing_to_resolve(): void
    {
        $this->addRegistered('001_a.sql', 'applied');
        $this->folder->add('002_b.sql');

        $this->expectNotToPerformAssertions();

        $this->migrator()->ensureNoneIsIncomplete();
    }

    #[Test]
    public function nothing_is_applied_in_a_database_that_lacks_registry(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        $this->folder->add('001_a.sql', 'CREATE TABLE a (id INT);');

        self::assertStringContainsString('--baseline', $this->refusal(fn() => $this->migrator()->apply('001')));
        self::assertSame([], Rows::read($this->pdo, "SHOW TABLES LIKE 'a'"));
        self::assertFalse(MigrationRows::tableExists($this->pdo));
    }

    /** Lo mismo que pasa si otro `migrate` la registró un momento antes. */
    #[Test]
    public function a_migration_that_is_already_registered_is_not_run_again(): void
    {
        $this->folder->add('001_a.sql', 'CREATE TABLE IF NOT EXISTS a (id INT); INSERT INTO a VALUES (1);');
        $this->migrator()->apply('001');

        self::assertStringContainsString('ya está registrada', $this->refusal(fn() => $this->migrator()->apply('001')));

        self::assertSame(1, Rows::count($this->pdo, 'a'));
        self::assertSame(MigrationState::Applied, $this->migrator()->status()[0]->state());
    }

    /** Suele arreglarse también el archivo: se guarda el checksum de ahora y no sale como modificada. */
    #[Test]
    public function marking_as_applied_keeps_the_current_checksum_and_runs_nothing(): void
    {
        $this->addRegistered('001_a.sql', 'incomplete');
        $this->folder->add('001_a.sql', 'CREATE TABLE a (id INT);');

        $this->migrator()->markApplied('001');

        self::assertEquals([new MigrationStatus('001', '001_a.sql', MigrationState::Applied)], $this->migrator()->status());
        self::assertSame([], Rows::read($this->pdo, "SHOW TABLES LIKE 'a'"));
    }

    #[Test]
    public function marking_as_applied_is_refused_if_the_file_is_gone(): void
    {
        $this->folder->add('001_a.sql');
        (new MigrationRegistry($this->pdo))->createTable();
        MigrationRows::add($this->pdo, '002', '002_gone.sql', 'incomplete', str_repeat('a', 64));

        self::assertStringContainsString('Ningún archivo', $this->refusal(fn() => $this->migrator()->markApplied('002')));
        self::assertSame(MigrationState::Incomplete, $this->migrator()->status()[1]->state());
    }

    #[Test]
    public function marking_as_pending_lets_it_be_applied_again(): void
    {
        $this->folder->add('001_a.sql', 'INSERT INTO missing VALUES (1);');
        $this->refusal(fn() => $this->migrator()->apply('001'));

        $this->migrator()->markPending('001');
        self::assertSame(MigrationState::Pending, $this->migrator()->status()[0]->state());

        $this->folder->add('001_a.sql', 'CREATE TABLE a (id INT);');
        $this->migrator()->apply('001');
        self::assertSame(MigrationState::Applied, $this->migrator()->status()[0]->state());
    }

    /** Aplicada, pendiente e inexistente: ninguna de las dos opciones las toca. */
    #[Test]
    public function only_an_incomplete_migration_can_be_resolved(): void
    {
        $this->addRegistered('001_a.sql', 'applied');
        $this->folder->add('002_b.sql');
        $before = $this->migrator()->status();

        foreach (['001', '002', '999'] as $number) {
            self::assertStringContainsString('no está incompleta', $this->refusal(fn() => $this->migrator()->markApplied($number)));
            self::assertStringContainsString('no está incompleta', $this->refusal(fn() => $this->migrator()->markPending($number)));
        }

        self::assertEquals($before, $this->migrator()->status());
    }

    /** El mensaje con el que se niega. */
    private function refusal(\Closure $action): string
    {
        try {
            $action();
        } catch (MigrationException $e) {
            return $e->getMessage();
        }
        self::fail('tenía que negarse');
    }

    /** @return array<string, ?string> cada tabla con su definición, sin el contador de AUTO_INCREMENT */
    private static function schemaOf(PDO $pdo): array
    {
        $schema = [];
        foreach (Rows::read($pdo, "SELECT TABLE_NAME AS name FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME") as $table) {
            $name = (string) $table['name'];
            $definition = Rows::read($pdo, 'SHOW CREATE TABLE `' . $name . '`')[0]['Create Table'] ?? null;
            $schema[$name] = preg_replace('/ AUTO_INCREMENT=\d+/', '', (string) $definition);
        }

        return $schema;
    }

    private function assertBaselineIsRefused(string $number, string $reason): void
    {
        try {
            $this->migrator()->baseline($number);
        } catch (MigrationException $e) {
            self::assertStringContainsString($reason, $e->getMessage());

            return;
        }
        self::fail('el baseline tenía que negarse: ' . $reason);
    }

    private function migrator(): Migrator
    {
        return new Migrator($this->pdo, new MigrationDirectory($this->folder->path()), new MigrationRegistry($this->pdo));
    }

    /** Un archivo y su fila, con el checksum que le toca. */
    private function addRegistered(string $name, string $status): void
    {
        $file = MigrationFile::fromPath($this->folder->add($name));
        if (!MigrationRows::tableExists($this->pdo)) {
            (new MigrationRegistry($this->pdo))->createTable();
        }
        MigrationRows::add($this->pdo, $file->number(), $file->name(), $status, $file->checksum());
    }
}
