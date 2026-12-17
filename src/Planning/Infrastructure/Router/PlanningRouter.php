<?php

namespace App\Planning\Infrastructure\Router;
use App\Auth\Infrastructure\Middleware\CheckAuthMiddleware;
use App\Planning\Infrastructure\Controllers\ApplyTemplateToDayController;
use App\Planning\Infrastructure\Controllers\CreateDayTemplateController;
use App\Planning\Infrastructure\Controllers\CreatePlannedActivityController;
use App\Planning\Infrastructure\Controllers\DeleteDayTemplateController;
use App\Planning\Infrastructure\Controllers\DeletePlannedActivityController;
use App\Planning\Infrastructure\Controllers\GetPlannedWeekController;
use App\Planning\Infrastructure\Controllers\ListDayTemplatesController;
use App\Planning\Infrastructure\Controllers\MarkPlannedActivityController;
use App\Planning\Infrastructure\Controllers\RemoveTemplateFromDayController;
use App\Planning\Infrastructure\Controllers\UpdateDayTemplateController;
use App\Planning\Infrastructure\Controllers\UpdatePlannedActivityController;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Router\Router;

/**
 * Todo en Planning es de un usuario: todas las rutas llevan CheckAuthMiddleware. Las rutas son fijas; los ids van en el
 * cuerpo del POST, no en la URL.
 *
 * Usa el middleware de Auth, como Training: la infraestructura de un contexto puede apoyarse en la de otro (el dominio de
 * Planning no sabe nada de Auth).
 *
 * @phpstan-type RouterSchema array{GET:array<string,array{controller:class-string<HandlerInterface>,middlewares?:list<class-string<HandlerInterface>>}>,POST:array<string,array{controller:class-string<HandlerInterface>,middlewares?:list<class-string<HandlerInterface>>}>}
 * @phpstan-import-type RouteEntry from Router
 */
final class PlanningRouter {
    /** @var RouterSchema */
    private static array $routes = [
        'GET' => [
            "/planning/templates" => [
                "controller" => ListDayTemplatesController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/week" => [
                "controller" => GetPlannedWeekController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
        ],
        'POST' => [
            "/planning/templates/create" => [
                "controller" => CreateDayTemplateController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/templates/update" => [
                "controller" => UpdateDayTemplateController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/templates/delete" => [
                "controller" => DeleteDayTemplateController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/days/templates/apply" => [
                "controller" => ApplyTemplateToDayController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/days/templates/remove" => [
                "controller" => RemoveTemplateFromDayController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/activities/create" => [
                "controller" => CreatePlannedActivityController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/activities/update" => [
                "controller" => UpdatePlannedActivityController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/activities/done" => [
                "controller" => MarkPlannedActivityController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/planning/activities/delete" => [
                "controller" => DeletePlannedActivityController::class,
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
