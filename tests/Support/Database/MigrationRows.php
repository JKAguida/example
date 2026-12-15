<?php

declare(strict_types=1);

namespace Tests\Support\Database;

use PDO;

/** SQL directo sobre schema_migrations, por lo mismo que Rows: preparar y mirar sin pasar por lo que se prueba. */
final class MigrationRows
{
    private function __construct()
    {
    }

    /** La tabla tal como la define specs/01-migrate-command.md. */
    public static function createTable(PDO $pdo): void
    {
        $pdo->exec(<<<'SQL'
            CREATE TABLE schema_migrations (
                number CHAR(3) NOT NULL,
                fileName VARCHAR(255) NOT NULL,
                status ENUM('incomplete', 'applied') NOT NULL,
                checksum CHAR(64) NOT NULL,
                recordedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT PK_schema_migrations PRIMARY KEY (number)
            ) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
            SQL);
    }

    public static function add(PDO $pdo, string $number, string $fileName, string $status, string $checksum): void
    {
        Rows::write(
            $pdo,
            'INSERT INTO schema_migrations (number, fileName, status, checksum) VALUES (:number, :fileName, :status, :checksum)',
            ['number' => $number, 'fileName' => $fileName, 'status' => $status, 'checksum' => $checksum],
        );
    }

    public static function tableExists(PDO $pdo): bool
    {
        return Rows::read($pdo, "SHOW TABLES LIKE 'schema\\_migrations'") !== [];
    }
}
