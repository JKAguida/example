<?php

declare(strict_types=1);

/**
 * Router del servidor embebido de PHP, solo para desarrollo:
 *
 *     php -S localhost:8000 router-dev.php
 *
 * Reproduce el reparto que hace Apache en el despliegue (deploy/virtualhost.conf), para que el front y la
 * API vivan en el mismo origen también aquí:
 *
 *     /api/...   -> public/index.php, con la ruta sin el prefijo en PATH_INFO
 *     lo demás   -> un archivo de frontend/
 *
 * No se pasa `-t`: de qué carpeta sale cada cosa lo decide este archivo.
 */

// Fuera del servidor embebido no hace nada: si llega a un servidor de verdad por descuido, no deja ahí un
// segundo punto de entrada a la aplicación.
if (PHP_SAPI !== 'cli-server') {
    http_response_code(404);
    exit;
}

const API_PREFIX = '/api';

$frontend = __DIR__ . '/frontend';
$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

// --- La API ---
// Request lee PATH_INFO antes que REQUEST_URI. La regla de Apache le entrega la ruta sin el prefijo
// (/api/auth/login -> /auth/login), y aquí se hace lo mismo: el router de la aplicación no sabe de /api.
if ($path === API_PREFIX || str_starts_with($path, API_PREFIX . '/')) {
    $withoutPrefix = substr($path, strlen(API_PREFIX));
    $_SERVER['PATH_INFO'] = $withoutPrefix === '' ? '/' : $withoutPrefix;
    require __DIR__ . '/public/index.php';
    return true;
}

// --- El front ---
// realpath() resuelve los `..` y los enlaces; lo que no exista o caiga fuera de frontend/ es un 404.
$file = realpath($frontend . $path);
if ($file === false || !is_file($file) || !str_starts_with($file, $frontend . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'No encontrado';
    return true;
}

// Los archivos se sirven a mano: devolver false se los dejaría al servidor embebido, que los buscaría en
// la raíz del proyecto y no en frontend/. El tipo importa: el navegador rechaza un módulo de JavaScript
// que no llegue como text/javascript, y la página se queda en blanco.
$mimeTypes = [
    'html'  => 'text/html; charset=UTF-8',
    'js'    => 'text/javascript; charset=UTF-8',
    'css'   => 'text/css; charset=UTF-8',
    'json'  => 'application/json; charset=UTF-8',
    'svg'   => 'image/svg+xml',
    'png'   => 'image/png',
    'jpg'   => 'image/jpeg',
    'jpeg'  => 'image/jpeg',
    'webp'  => 'image/webp',
    'ico'   => 'image/x-icon',
    'woff2' => 'font/woff2',
    // El juego (frontend/Games/): el motor de física de Babylon, Havok, compila su .wasm en streaming y el navegador
    // solo lo acepta como application/wasm; el personaje es un .glb.
    'wasm'  => 'application/wasm',
    'glb'   => 'model/gltf-binary',
];
$extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

header('Content-Type: ' . ($mimeTypes[$extension] ?? 'application/octet-stream'));
// En desarrollo cada recarga trae el archivo recién editado.
header('Cache-Control: no-store');
readfile($file);
return true;
