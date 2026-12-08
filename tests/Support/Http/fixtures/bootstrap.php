<?php

declare(strict_types=1);

// Lo común a todos los scripts: cargar las clases y, como el try/catch único de public/index.php, no
// dejar escapar nada. Si la clase probada lanza, la respuesta es un 500 que dice qué se lanzó, y el test
// lo ve en vez de recibir una página de error de PHP.
require __DIR__ . '/../../../../vendor/autoload.php';

set_exception_handler(static function (Throwable $thrown): void {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['threw' => $thrown::class, 'message' => $thrown->getMessage()]);
});
