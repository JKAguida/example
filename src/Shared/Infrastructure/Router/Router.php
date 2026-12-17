<?php

namespace App\Shared\Infrastructure\Router;
use App\Shared\Infrastructure\Http\Exception\InvalidPathException;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;

/** 
 * @phpstan-type RouteEntry array{controller: class-string<HandlerInterface>, middlewares?: list<class-string<HandlerInterface>>} 
 * */

final class Router {
    /** @var array<string,string> */
    private static array $routers = [
        "auth" => "App\Auth\Infrastructure\Router\AuthRouter",
        "training" => "App\Training\Infrastructure\Router\TrainingRouter",
        "planning" => "App\Planning\Infrastructure\Router\PlanningRouter"
    ];

    private function __construct(){}
    /** @return RouteEntry */
    public static function resolve(string $method, string $path): array {
        $uri_parts = explode('/',$path);
        // Una ruta sin barra no tiene segundo segmento: es un contexto desconocido (404), no un aviso de PHP.
        $bounded_context = $uri_parts[1] ?? '';
        if(!isset(self::$routers[$bounded_context])) throw new InvalidPathException("El bounded context no está definido.");
        return self::$routers[$bounded_context]::router($method,$path) ?? throw new InvalidPathException("Ruta no econtrada: ".$path." Método: ".$method);
    }

}