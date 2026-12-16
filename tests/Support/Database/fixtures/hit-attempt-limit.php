<?php

declare(strict_types=1);

// Proceso hijo de AttemptLimiterTest: una de las peticiones simultáneas. Recibe la hora (microtime) a la que
// tienen que empezar todas; la base, en DB_TEST_NAME. Escribe "pasa", "rechazado" o la clase y el mensaje del fallo.

use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use App\Shared\Infrastructure\Persistence\AttemptLimiter;
use Tests\Support\Database\TestDatabase;

require dirname(__DIR__, 4) . '/vendor/autoload.php';
date_default_timezone_set('UTC');

try {
    $limiter = new AttemptLimiter(TestDatabase::connectionForAChildProcess());
    $limit = new AttemptLimit('login', 'ana', 5, 900);
    while (microtime(true) < (float) $argv[1]) {
        usleep(100);
    }
    $limiter->hit($limit);
    echo 'pasa';
} catch (TooManyAttemptsException) {
    echo 'rechazado';
} catch (Throwable $e) {
    echo $e::class . ': ' . $e->getMessage();
}
