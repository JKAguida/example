<?php

namespace App\Training\Infrastructure\Router;
use App\Auth\Infrastructure\Middleware\CheckAuthMiddleware;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Router\Router;
use App\Training\Infrastructure\Controllers\CreateExerciseController;
use App\Training\Infrastructure\Controllers\DeleteExerciseController;
use App\Training\Infrastructure\Controllers\ListExercisesController;
use App\Training\Infrastructure\Controllers\UpdateExerciseController;
use App\Training\Infrastructure\Controllers\CreateRoutineController;
use App\Training\Infrastructure\Controllers\DeleteRoutineController;
use App\Training\Infrastructure\Controllers\ListRoutinesController;
use App\Training\Infrastructure\Controllers\UpdateRoutineController;
use App\Training\Infrastructure\Controllers\CreateWorkoutController;
use App\Training\Infrastructure\Controllers\ListWorkoutsController;
use App\Training\Infrastructure\Controllers\GetTrainingStatsController;
use App\Training\Infrastructure\Controllers\GetExerciseProgressController;
use App\Training\Infrastructure\Controllers\GetWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\SaveWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\DiscardWorkoutInProgressController;

/**
 * Todo en Training es de un usuario: todas las rutas llevan CheckAuthMiddleware. Las rutas son fijas; el id
 * de un ejercicio o de una rutina va en el cuerpo del POST, no en la URL. La única con query es la de las
 * estadísticas, que lleva la zona horaria (un GET no tiene cuerpo).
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
            "/training/routines" => [
                "controller" => ListRoutinesController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/workouts" => [
                "controller" => ListWorkoutsController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/workouts/in-progress" => [
                "controller" => GetWorkoutInProgressController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            // La zona horaria va en la query (?timeZone=…): el Router compara la ruta sin ella.
            "/training/stats" => [
                "controller" => GetTrainingStatsController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/exercise-progress" => [
                "controller" => GetExerciseProgressController::class,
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
            "/training/routines/create" => [
                "controller" => CreateRoutineController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/routines/update" => [
                "controller" => UpdateRoutineController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/routines/delete" => [
                "controller" => DeleteRoutineController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/workouts/create" => [
                "controller" => CreateWorkoutController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/workouts/in-progress/save" => [
                "controller" => SaveWorkoutInProgressController::class,
                "middlewares" => [CheckAuthMiddleware::class]
            ],
            "/training/workouts/in-progress/discard" => [
                "controller" => DiscardWorkoutInProgressController::class,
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
