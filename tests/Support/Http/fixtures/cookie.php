<?php

declare(strict_types=1);

use App\Shared\Infrastructure\Http\CookieManager;

require __DIR__ . '/bootstrap.php';

// El test manda en el cuerpo qué hacer con el CookieManager real: {"do": "set" | "delete" | "get", ...}.
// set y delete se ven en las cabeceras de la respuesta; get devuelve lo que leyó de la cabecera Cookie.
$order = json_decode((string) file_get_contents('php://input'), true);
$cookies = new CookieManager();

if ($order['do'] === 'set') {
    $cookies->set($order['key'], $order['value'], $order['options']);
}
if ($order['do'] === 'delete') {
    $cookies->delete($order['key']);
}
if ($order['do'] === 'get') {
    $value = $cookies->get($order['key']);

    header('Content-Type: application/json');
    echo json_encode(['value' => $value]);
}
