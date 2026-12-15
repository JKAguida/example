<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence\Migration;

use App\Shared\Infrastructure\Persistence\Migration\MigrationDirectory;
use App\Shared\Infrastructure\Persistence\Migration\MigrationFile;
use App\Shared\Infrastructure\Persistence\Migration\MigrationRegistry;
use App\Shared\Infrastructure\Persistence\Migration\MigrationState;
use App\Shared\Infrastructure\Persistence\Migration\MigrationStatus;
use App\Shared\Infrastructure\Persistence\Migration\Migrator;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\MigrationFolder;
use Tests\Support\Database\MigrationRows;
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
        MigrationRows::createTable($this->pdo);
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
        MigrationRows::createTable($this->pdo);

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
        MigrationRows::createTable($this->pdo);

        self::assertFalse($this->migrator()->lacksRegistry());
    }

    #[Test]
    public function a_database_with_something_registered_does_not_lack_registry(): void
    {
        $this->pdo->exec('CREATE TABLE things (id INT)');
        $this->addRegistered('001_a.sql', 'applied');

        self::assertFalse($this->migrator()->lacksRegistry());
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
            MigrationRows::createTable($this->pdo);
        }
        MigrationRows::add($this->pdo, $file->number(), $file->name(), $status, $file->checksum());
    }
}
