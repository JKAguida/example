<?php

declare(strict_types=1);

// Proceso hijo de RefreshTokenRepositoryTest: la "otra petición" que intenta marcar la misma sesión mientras
// el test tiene su transacción abierta. Recibe el id de la sesión y la fecha; la base, en DB_TEST_NAME.
// Escribe {"marked": true|false}, o {"threw": clase, "message": ...} si falla.

use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Infrastructure\Persistence\RefreshTokenRepository;
use Tests\Support\Database\TestDatabase;

require dirname(__DIR__, 4) . '/vendor/autoload.php';
date_default_timezone_set('UTC');

try {
    $pdo = TestDatabase::connectionForAChildProcess();
    // Que espere el bloqueo lo que haga falta en el test, no los 50 segundos de MySQL.
    $pdo->exec('SET SESSION innodb_lock_wait_timeout = 10');
    $marked = (new RefreshTokenRepository($pdo))->markAsRotated(TokenId::fromString($argv[1]), new DateTimeImmutable($argv[2]));
    echo json_encode(['marked' => $marked]);
} catch (Throwable $e) {
    echo json_encode(['threw' => $e::class, 'message' => $e->getMessage()]);
}
