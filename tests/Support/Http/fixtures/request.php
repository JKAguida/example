<?php

declare(strict_types=1);

use App\Shared\Infrastructure\Http\Request;

require __DIR__ . '/bootstrap.php';

// Devuelve lo que Request::create() leyó de esta petición.
$request = Request::create();

header('Content-Type: application/json');
echo json_encode([
    'method' => $request->method(),
    'path' => $request->path(),
    'body' => $request->body(),
    'query' => $request->query(),
    'ip' => $request->ip(),
    'userAgent' => $request->userAgent(),
    'authorization' => $request->authorization(),
]);
