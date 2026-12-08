<?php

namespace App\Shared\Infrastructure\Persistence;

use PDO;

/**
 * La conexión a MySQL de la app (SharedContainerConfig) y de los tests (TestDatabase): un solo sitio, para
 * que un cambio en ella llegue a los dos.
 */
final class MySqlConnection {
    private function __construct(){}

    /**
     * La sesión va en UTC, como la app: los adaptadores mandan las fechas como texto sin zona y las columnas
     * son TIMESTAMP, que MySQL guarda como un instante convertido desde la zona de la sesión. Sin esto vale la
     * del servidor y "12:00" (UTC para la app) se guardaba como 12:00 hora local. Se fija con un SET después
     * de conectar y no con la opción de PDO para el comando inicial, que cambia de nombre en PHP 8.4.
     *
     * @param ?string $database null: sin base elegida (para crearla)
     */
    public static function open(string $host, ?string $database, string $user, string $password):PDO {
        $dsn = 'mysql:host='.$host.($database === null ? '' : ';dbname='.$database).';charset=utf8mb4';
        $pdo = new PDO($dsn, $user, $password);
        $pdo->exec("SET time_zone = '+00:00'");
        return $pdo;
    }
}
