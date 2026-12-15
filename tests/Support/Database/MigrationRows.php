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
