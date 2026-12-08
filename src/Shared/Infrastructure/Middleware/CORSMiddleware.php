<?php

namespace App\Shared\Infrastructure\Middleware;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;

final class CORSMiddleware {
    public static function handle():void{
        // Sin ORIGIN_ONE (o vacía) la configuración está mal: 500 BAD_CONFIGURATION en cada petición. Antes
        // getenv() daba false, e in_array() sin modo estricto lo igualaba a un origen vacío o "0".
        $allowedOrigins = [EnvironmentLoader::envOrFail('ORIGIN_ONE')];
        error_log("[DEBUG_ORIGIN]: ".$allowedOrigins[0]);
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if (in_array($origin, $allowedOrigins, true)) {
            header("Access-Control-Allow-Origin: $origin");
        }
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE');
        header('Access-Control-Allow-Headers: Content-Type, Authorization');
        header('Access-Control-Allow-Credentials: true');
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit;  // ← Responde 200 y termina
        }
    }
}