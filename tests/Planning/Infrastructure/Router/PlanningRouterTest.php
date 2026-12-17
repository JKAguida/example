<?php

declare(strict_types=1);

namespace Tests\Planning\Infrastructure\Router;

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
use App\Planning\Infrastructure\Router\PlanningRouter;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * La tabla de rutas de Planning. Todo en Planning es de un usuario, así que **todas** las rutas piden
 * sesión: se recorre la tabla entera, también las rutas que se añadan después, porque las rutas son opt-in
 * y una sin la llave `middlewares` quedaría pública.
 *
 * Las rutas son fijas, sin parámetros en la URL: los ids van en el cuerpo de un POST, como en
 * Training.
 */
#[CoversClass(PlanningRouter::class)]
final class PlanningRouterTest extends TestCase
{
    /** @param list<class-string> $middlewares */
    #[Test]
    #[DataProvider('routes')]
    public function a_route_is_served_by_its_controller_with_its_middlewares(string $method, string $path, string $controller, array $middlewares): void
    {
        $entry = PlanningRouter::router($method, $path);

        self::assertNotNull($entry);
        self::assertSame($controller, $entry['controller']);
        self::assertSame($middlewares, $entry['middlewares'] ?? []);
    }

    /** @return array<string, array{string, string, class-string, list<class-string>}> */
    public static function routes(): array
    {
        $withSession = [CheckAuthMiddleware::class];

        return [
            'GET /planning/templates'         => ['GET', '/planning/templates', ListDayTemplatesController::class, $withSession],
            'POST /planning/templates/create' => ['POST', '/planning/templates/create', CreateDayTemplateController::class, $withSession],
            'POST /planning/templates/update' => ['POST', '/planning/templates/update', UpdateDayTemplateController::class, $withSession],
            'POST /planning/templates/delete' => ['POST', '/planning/templates/delete', DeleteDayTemplateController::class, $withSession],
            'GET /planning/week' => ['GET', '/planning/week', GetPlannedWeekController::class, $withSession],
            'POST /planning/days/templates/apply' => ['POST', '/planning/days/templates/apply', ApplyTemplateToDayController::class, $withSession],
            'POST /planning/days/templates/remove' => ['POST', '/planning/days/templates/remove', RemoveTemplateFromDayController::class, $withSession],
            'POST /planning/activities/create' => ['POST', '/planning/activities/create', CreatePlannedActivityController::class, $withSession],
            'POST /planning/activities/update' => ['POST', '/planning/activities/update', UpdatePlannedActivityController::class, $withSession],
            'POST /planning/activities/done' => ['POST', '/planning/activities/done', MarkPlannedActivityController::class, $withSession],
            'POST /planning/activities/delete' => ['POST', '/planning/activities/delete', DeletePlannedActivityController::class, $withSession],
        ];
    }

    #[Test]
    #[DataProvider('unknownRoutes')]
    public function an_unknown_method_or_path_gives_no_route(string $method, string $path): void
    {
        self::assertNull(PlanningRouter::router($method, $path));
    }

    /** @return array<string, array{string, string}> */
    public static function unknownRoutes(): array
    {
        return [
            'listar por POST'  => ['POST', '/planning/templates'],
            'borrar por GET'   => ['GET', '/planning/templates/delete'],
            'id en la ruta'    => ['GET', '/planning/templates/019aff3e-7c3d-7e4f-8a51-000000000001'],
            'barra al final'   => ['GET', '/planning/templates/'],
            'DELETE de REST'   => ['DELETE', '/planning/templates'],
            'marcar por GET'   => ['GET', '/planning/activities/done'],
            'sin el prefijo'   => ['GET', '/templates'],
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

        self::assertSame([], $public, 'Rutas de Planning sin CheckAuthMiddleware');
    }

    /** Y todo controller de Planning lo declara: si un día una ruta pierde el middleware, el bootstrap lo para. */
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
            if (!str_starts_with($route['path'], '/planning/')) {
                $unreachable[] = $name;
            }
        }

        self::assertSame([], $unreachable);
    }

    /** @return array<string, array{path: string, controller: class-string, middlewares: list<class-string>}> */
    private static function allRoutes(): array
    {
        /** @var array<string, array<string, array{controller: class-string, middlewares?: list<class-string>}>> $table */
        $table = (new ReflectionClass(PlanningRouter::class))->getStaticPropertyValue('routes');

        $routes = [];
        foreach ($table as $method => $paths) {
            foreach ($paths as $path => $entry) {
                $routes["$method $path"] = ['path' => $path, 'controller' => $entry['controller'], 'middlewares' => $entry['middlewares'] ?? []];
            }
        }
        self::assertCount(11, $routes, 'La tabla de PlanningRouter cambió: añade la ruta nueva a routes()');

        return $routes;
    }
}
