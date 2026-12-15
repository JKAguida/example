<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence\Migration;

use App\Shared\Infrastructure\Persistence\Migration\MigrationFile;
use App\Shared\Infrastructure\Persistence\Migration\MigrationRegistry;
use App\Shared\Infrastructure\Persistence\Migration\MigrationState;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\MigrationFolder;
use Tests\Support\Database\MigrationRows;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/** La tabla schema_migrations, contra MySQL y en una base aparte (ver TestDatabase). */
#[CoversClass(MigrationRegistry::class)]
#[UsesClass(MigrationFile::class)]
#[UsesClass(MySqlConnection::class)]
final class MigrationRegistryTest extends TestCase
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

    /** Es lo que permite que `migrate-status` no escriba nada en la base. */
    #[Test]
    public function without_the_table_there_is_nothing_registered_and_it_is_not_created(): void
    {
        self::assertSame([], (new MigrationRegistry($this->pdo))->records());
        self::assertFalse(MigrationRows::tableExists($this->pdo));
    }

    #[Test]
    public function an_empty_table_has_nothing_registered(): void
    {
        (new MigrationRegistry($this->pdo))->createTable();

        self::assertSame([], (new MigrationRegistry($this->pdo))->records());
    }

    #[Test]
    public function it_reads_what_is_registered_in_numeric_order(): void
    {
        (new MigrationRegistry($this->pdo))->createTable();
        MigrationRows::add($this->pdo, '002', '002_b.sql', 'incomplete', str_repeat('b', 64));
        MigrationRows::add($this->pdo, '001', '001_a.sql', 'applied', str_repeat('a', 64));

        self::assertSame(
            [
                ['number' => '001', 'fileName' => '001_a.sql', 'state' => MigrationState::Applied, 'checksum' => str_repeat('a', 64)],
                ['number' => '002', 'fileName' => '002_b.sql', 'state' => MigrationState::Incomplete, 'checksum' => str_repeat('b', 64)],
            ],
            (new MigrationRegistry($this->pdo))->records(),
        );
    }

    #[Test]
    public function creating_the_table_again_keeps_what_was_registered(): void
    {
        $registry = new MigrationRegistry($this->pdo);
        $registry->createTable();
        $registry->add($this->file('001_a.sql'), MigrationState::Applied);

        $registry->createTable();

        self::assertCount(1, $registry->records());
    }

    #[Test]
    public function it_registers_the_number_the_name_the_state_the_checksum_and_the_moment(): void
    {
        $registry = new MigrationRegistry($this->pdo);
        $registry->createTable();
        $file = $this->file('001_a.sql');

        $registry->add($file, MigrationState::Incomplete);

        $rows = Rows::read($this->pdo, 'SELECT *, ABS(TIMESTAMPDIFF(SECOND, recordedAt, NOW())) AS age FROM schema_migrations');
        self::assertCount(1, $rows);
        self::assertSame('001', $rows[0]['number']);
        self::assertSame('001_a.sql', $rows[0]['fileName']);
        self::assertSame('incomplete', $rows[0]['status']);
        self::assertSame($file->checksum(), $rows[0]['checksum']);
        self::assertLessThan(60, (int) $rows[0]['age']);
    }

    /** Es lo que detiene al segundo de dos `migrate` a la vez, antes de que ejecute el SQL. */
    #[Test]
    public function the_database_refuses_to_register_the_same_number_twice(): void
    {
        $registry = new MigrationRegistry($this->pdo);
        $registry->createTable();
        $registry->add($this->file('001_a.sql'), MigrationState::Incomplete);

        $this->expectException(PDOException::class);

        $registry->add($this->file('001_a.sql'), MigrationState::Incomplete);
    }

    private function file(string $name): MigrationFile
    {
        return MigrationFile::fromPath($this->folder->add($name));
    }
}
