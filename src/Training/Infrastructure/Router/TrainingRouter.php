<?php

namespace App\Training\Infrastructure\Router;
use App\Auth\Infrastructure\Middleware\CheckAuthMiddleware;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Router\Router;
use App\Training\Infrastructure\Controllers\CreateExerciseController;
use App\Training\Infrastructure\Controllers\DeleteExerciseController;
use App\Training\Infrastructure\Controllers\ListExercisesController;
use App\Training\Infrastructure\Controllers\UpdateExerciseController;

/**
 * Todo en Training es de un usuario: todas las rutas llevan CheckAuthMiddleware. Las rutas son fijas; el id
 * de un ejercicio va en el cuerpo del POST, no en la URL.
 *
 * Usa el middleware de Auth: la infraestructura de un contexto puede apoyarse en la de otro (el dominio de
 * Training no sabe nada de Auth).
 *
 * @phpstan-type RouterSchema array{GET:array<string,array{controller:class-string<HandlerInterface>,middlewares?:list<class-string<HandlerInterface>>}>,POST:array<string,array{controller:class-string<HandlerInterface>,middlewares?:list<class-string<HandlerInterface>>}>}
 * @phpstan-import-type RouteEntry from Router
 */
final class TrainingRouter {
    /** @var RouterSchema */
    private static array $routes = [
        'GET' => [
            "/training/exercises" => [
                "controller" => ListExercisesController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
        ],
        'POST' => [
            "/training/exercises/create" => [
                "controller" => CreateExerciseController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/exercises/update" => [
                "controller" => UpdateExerciseController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/exercises/delete" => [
                "controller" => DeleteExerciseController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
        ]
    ];

    private function __construct(){}

    /** @return ?RouteEntry */
    public static function router(string $method, string $path):?array {
        return self::$routes[$method][$path] ?? null;
    }
}
