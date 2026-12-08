<?php

declare(strict_types=1);

use App\Shared\Infrastructure\Middleware\CORSMiddleware;

require __DIR__ . '/bootstrap.php';

// Como public/index.php: el middleware va primero y, si no corta, el script sigue. El cuerpo solo sale
// cuando siguió. El origen permitido (ORIGIN_ONE) llega por el entorno del servidor.
CORSMiddleware::handle();

echo 'el script siguió';
