<?php

declare(strict_types=1);

use App\Shared\Infrastructure\Http\Response;

require __DIR__ . '/bootstrap.php';

// El test manda en el cuerpo los argumentos del constructor de Response, por su nombre, y recibe lo que
// envía send().
$arguments = json_decode((string) file_get_contents('php://input'), true);

(new Response(...$arguments))->send();
