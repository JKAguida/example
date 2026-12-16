<?php

declare(strict_types=1);

// Proceso hijo de AttemptLimiterTest: una de las peticiones simultáneas. Recibe la hora (microtime) a la que
// tienen que empezar todas y el modo; la base, en DB_TEST_NAME. Con "una-vez" escribe "pasa" o "rechazado"; con
// "contar-y-borrar" repite hit() y clear() y escribe "sin errores". Si algo falla, la clase y el mensaje.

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
    if ($argv[2] === 'contar-y-borrar') {
        for ($i = 0; $i < 300; $i++) {
            try {
                $limiter->hit($limit);
            } catch (TooManyAttemptsException) {
                // Los demás procesos llenaron el contador: aquí solo importan los errores de MySQL.
            }
            $limiter->clear($limit);
        }
        echo 'sin errores';
        exit;
    }
    $limiter->hit($limit);
    echo 'pasa';
} catch (TooManyAttemptsException) {
    echo 'rechazado';
} catch (Throwable $e) {
    echo $e::class . ': ' . $e->getMessage();
}
