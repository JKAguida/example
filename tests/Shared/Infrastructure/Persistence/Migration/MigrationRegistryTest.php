<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence\Migration;

use App\Shared\Infrastructure\Persistence\Migration\MigrationRegistry;
use App\Shared\Infrastructure\Persistence\Migration\MigrationState;
use App\Shared\Infrastructure\Persistence\MySqlConnection;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Database\MigrationRows;
use Tests\Support\Database\TestDatabase;

/** La lectura de schema_migrations, contra MySQL y en una base aparte (ver TestDatabase). */
#[CoversClass(MigrationRegistry::class)]
#[UsesClass(MySqlConnection::class)]
final class MigrationRegistryTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::emptySeparateDatabase();
    }

    protected function tearDown(): void
    {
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
        MigrationRows::createTable($this->pdo);

        self::assertSame([], (new MigrationRegistry($this->pdo))->records());
    }

    #[Test]
    public function it_reads_what_is_registered_in_numeric_order(): void
    {
        MigrationRows::createTable($this->pdo);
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
}
