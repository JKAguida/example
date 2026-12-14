<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Router;

use App\Auth\Infrastructure\Middleware\CheckAuthMiddleware;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use App\Training\Infrastructure\Controllers\CreateExerciseController;
use App\Training\Infrastructure\Controllers\DeleteExerciseController;
use App\Training\Infrastructure\Controllers\ListExercisesController;
use App\Training\Infrastructure\Controllers\UpdateExerciseController;
use App\Training\Infrastructure\Controllers\CreateRoutineController;
use App\Training\Infrastructure\Controllers\DeleteRoutineController;
use App\Training\Infrastructure\Controllers\ListRoutinesController;
use App\Training\Infrastructure\Controllers\CreateWorkoutController;
use App\Training\Infrastructure\Controllers\ListWorkoutsController;
use App\Training\Infrastructure\Controllers\GetTrainingStatsController;
use App\Training\Infrastructure\Controllers\GetExerciseProgressController;
use App\Training\Infrastructure\Controllers\GetWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\SaveWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\DiscardWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\UpdateRoutineController;
use App\Training\Infrastructure\Router\TrainingRouter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * La tabla de rutas de Training. Todo en Training es de un usuario, así que **todas** las rutas piden
 * sesión: se recorre la tabla entera, también las rutas que se añadan después, porque las rutas son opt-in
 * y una sin la llave `middlewares` quedaría pública.
 *
 * Las rutas son fijas, sin parámetros en la URL: el id de un ejercicio va en el cuerpo de un POST
 * (decidido por el usuario el 2026-12-07).
 */
#[CoversClass(TrainingRouter::class)]
final class TrainingRouterTest extends TestCase
{
    /** @param list<class-string> $middlewares */
    #[Test]
    #[DataProvider('routes')]
    public function a_route_is_served_by_its_controller_with_its_middlewares(string $method, string $path, string $controller, array $middlewares): void
    {
        $entry = TrainingRouter::router($method, $path);

        self::assertNotNull($entry);
        self::assertSame($controller, $entry['controller']);
        self::assertSame($middlewares, $entry['middlewares'] ?? []);
    }

    /** @return array<string, array{string, string, class-string, list<class-string>}> */
    public static function routes(): array
    {
        $withSession = [CheckAuthMiddleware::class];

        return [
            'GET /training/exercises'         => ['GET', '/training/exercises', ListExercisesController::class, $withSession],
            'POST /training/exercises/create' => ['POST', '/training/exercises/create', CreateExerciseController::class, $withSession],
            'POST /training/exercises/update' => ['POST', '/training/exercises/update', UpdateExerciseController::class, $withSession],
            'POST /training/exercises/delete' => ['POST', '/training/exercises/delete', DeleteExerciseController::class, $withSession],
            'GET /training/routines'          => ['GET', '/training/routines', ListRoutinesController::class, $withSession],
            'POST /training/routines/create'  => ['POST', '/training/routines/create', CreateRoutineController::class, $withSession],
            'POST /training/routines/update'  => ['POST', '/training/routines/update', UpdateRoutineController::class, $withSession],
            'POST /training/routines/delete'  => ['POST', '/training/routines/delete', DeleteRoutineController::class, $withSession],
            'GET /training/workouts'          => ['GET', '/training/workouts', ListWorkoutsController::class, $withSession],
            'POST /training/workouts/create'  => ['POST', '/training/workouts/create', CreateWorkoutController::class, $withSession],
            'GET /training/workouts/in-progress'           => ['GET', '/training/workouts/in-progress', GetWorkoutInProgressController::class, $withSession],
            'POST /training/workouts/in-progress/save'     => ['POST', '/training/workouts/in-progress/save', SaveWorkoutInProgressController::class, $withSession],
            'POST /training/workouts/in-progress/discard'  => ['POST', '/training/workouts/in-progress/discard', DiscardWorkoutInProgressController::class, $withSession],
            'GET /training/stats'             => ['GET', '/training/stats', GetTrainingStatsController::class, $withSession],
            'GET /training/exercise-progress' => ['GET', '/training/exercise-progress', GetExerciseProgressController::class, $withSession],
        ];
    }

    #[Test]
    #[DataProvider('unknownRoutes')]
    public function an_unknown_method_or_path_gives_no_route(string $method, string $path): void
    {
        self::assertNull(TrainingRouter::router($method, $path));
    }

    /** @return array<string, array{string, string}> */
    public static function unknownRoutes(): array
    {
        return [
            'listar por POST'           => ['POST', '/training/exercises'],
            'borrar por GET'            => ['GET', '/training/exercises/delete'],
            'id en la ruta'             => ['GET', '/training/exercises/019aff3e-7c3d-7e4f-8a51-000000000001'],
            'barra al final'            => ['GET', '/training/exercises/'],
            'DELETE de REST'            => ['DELETE', '/training/exercises'],
            'sin el prefijo'            => ['GET', '/exercises'],
            'listar rutinas por POST'   => ['POST', '/training/routines'],
            'id de rutina en la ruta'   => ['GET', '/training/routines/019aff3e-7c3d-7e4f-8a51-000000000001'],
            'listar sesiones por POST'  => ['POST', '/training/workouts'],
            'crear una sesión por GET'  => ['GET', '/training/workouts/create'],
            'estadísticas por POST'     => ['POST', '/training/stats'],
            'progreso por POST'         => ['POST', '/training/exercise-progress'],
            'sesión en curso por POST'  => ['POST', '/training/workouts/in-progress'],
            'guardarla por GET'         => ['GET', '/training/workouts/in-progress/save'],
            'descartarla por GET'       => ['GET', '/training/workouts/in-progress/discard'],
        ];
    }

    #[Test]
    public function every_route_asks_for_a_session(): void
    {
        $public = [];
        foreach (self::allRoutes() as $name => $route) {
            if (!in_array(CheckAuthMiddleware::class, $route['middlewares'], true)) {
                $public[] = $name;
            }
        }

        self::assertSame([], $public, 'Rutas de Training sin CheckAuthMiddleware');
    }

    /** Y todo controller de Training lo declara: si un día una ruta pierde el middleware, el bootstrap lo para. */
    #[Test]
    public function every_controller_requires_authentication_and_is_a_handler(): void
    {
        $wrong = [];
        foreach (self::allRoutes() as $name => $route) {
            if (!is_subclass_of($route['controller'], RequiresAuthenticationInterface::class) || !is_subclass_of($route['controller'], HandlerInterface::class)) {
                $wrong[] = $name;
            }
        }

        self::assertSame([], $wrong);
    }

    #[Test]
    public function every_path_of_the_table_starts_with_the_prefix_of_the_context(): void
    {
        $unreachable = [];
        foreach (self::allRoutes() as $name => $route) {
            if (!str_starts_with($route['path'], '/training/')) {
                $unreachable[] = $name;
            }
        }

        self::assertSame([], $unreachable);
    }

    /** @return array<string, array{path: string, controller: class-string, middlewares: list<class-string>}> */
    private static function allRoutes(): array
    {
        /** @var array<string, array<string, array{controller: class-string, middlewares?: list<class-string>}>> $table */
        $table = (new ReflectionClass(TrainingRouter::class))->getStaticPropertyValue('routes');

        $routes = [];
        foreach ($table as $method => $paths) {
            foreach ($paths as $path => $entry) {
                $routes["$method $path"] = ['path' => $path, 'controller' => $entry['controller'], 'middlewares' => $entry['middlewares'] ?? []];
            }
        }
        self::assertCount(15, $routes, 'La tabla de TrainingRouter cambió: añade la ruta nueva a routes()');

        return $routes;
    }
}
