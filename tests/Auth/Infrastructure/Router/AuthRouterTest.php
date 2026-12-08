<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Router;

use App\Auth\Infrastructure\Controllers\AccountConfirmController;
use App\Auth\Infrastructure\Controllers\GetUserController;
use App\Auth\Infrastructure\Controllers\LoginController;
use App\Auth\Infrastructure\Controllers\LogoutAllController;
use App\Auth\Infrastructure\Controllers\LogoutController;
use App\Auth\Infrastructure\Controllers\PasswordRecoveryController;
use App\Auth\Infrastructure\Controllers\RefreshController;
use App\Auth\Infrastructure\Controllers\RegisterController;
use App\Auth\Infrastructure\Controllers\RegisterUserWithRoleController;
use App\Auth\Infrastructure\Controllers\ResendConfirmationAccountTokenController;
use App\Auth\Infrastructure\Controllers\ResetPasswordController;
use App\Auth\Infrastructure\Controllers\VerifyResetPasswordTokenController;
use App\Auth\Infrastructure\Middleware\CheckAuthMiddleware;
use App\Auth\Infrastructure\Router\AuthRouter;
use App\Shared\Infrastructure\Interfaces\HandlerInterface;
use App\Shared\Infrastructure\Middleware\RequiresAuthenticationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * La tabla de rutas de Auth: qué controller atiende cada método + ruta y qué rutas piden sesión.
 *
 * Las rutas son opt-in: una ruta nueva sin la llave `middlewares` queda pública (deuda aceptada). Por
 * eso, además de fijar las rutas una a una, se recorre la tabla entera, también las rutas que se añadan
 * después: un controller que exige autenticación no puede quedar en una ruta sin el middleware.
 */
#[CoversClass(AuthRouter::class)]
final class AuthRouterTest extends TestCase
{
    /** @param list<class-string> $middlewares */
    #[Test]
    #[DataProvider('routes')]
    public function a_route_is_served_by_its_controller_with_its_middlewares(
        string $method,
        string $path,
        string $controller,
        array $middlewares,
    ): void {
        $entry = AuthRouter::router($method, $path);

        self::assertNotNull($entry);
        self::assertSame($controller, $entry['controller']);
        self::assertSame($middlewares, $entry['middlewares'] ?? []);
    }

    /**
     * Todas las rutas de Auth. Las tres que reciben un token de verificación son POST: por qué no pueden
     * ser GET lo explica TokenRoutesTest.
     *
     * @return array<string, array{string, string, class-string, list<class-string>}>
     */
    public static function routes(): array
    {
        $public = [];
        $withSession = [CheckAuthMiddleware::class];

        return [
            'GET /auth/me'                      => ['GET', '/auth/me', GetUserController::class, $withSession],
            'POST /auth/register'               => ['POST', '/auth/register', RegisterController::class, $public],
            'POST /auth/login'                  => ['POST', '/auth/login', LoginController::class, $public],
            'POST /auth/request-new-password'   => ['POST', '/auth/request-new-password', PasswordRecoveryController::class, $public],
            'POST /auth/logout'                 => ['POST', '/auth/logout', LogoutController::class, $public],
            'POST /auth/logout-all-sessions'    => ['POST', '/auth/logout-all-sessions', LogoutAllController::class, $public],
            'POST /auth/resend-confirm-account' => ['POST', '/auth/resend-confirm-account', ResendConfirmationAccountTokenController::class, $public],
            'POST /auth/refresh'                => ['POST', '/auth/refresh', RefreshController::class, $public],
            'POST /auth/create-user'            => ['POST', '/auth/create-user', RegisterUserWithRoleController::class, $withSession],
            'POST /auth/confirm'                => ['POST', '/auth/confirm', AccountConfirmController::class, $public],
            'POST /auth/verify-reset-token'     => ['POST', '/auth/verify-reset-token', VerifyResetPasswordTokenController::class, $public],
            'POST /auth/reset-password'         => ['POST', '/auth/reset-password', ResetPasswordController::class, $public],
        ];
    }

    #[Test]
    #[DataProvider('routesWithTheOtherMethod')]
    public function a_route_does_not_answer_to_the_other_method(string $method, string $path): void
    {
        self::assertNull(AuthRouter::router($method, $path));
    }

    /**
     * Cada ruta de la lista de arriba, pedida con el método que no es el suyo. Si un día una ruta figura
     * en la lista con los dos métodos, no entra aquí: para ella no hay "otro método".
     *
     * @return array<string, array{string, string}>
     */
    public static function routesWithTheOtherMethod(): array
    {
        $listed = [];
        foreach (self::routes() as [$method, $path]) {
            $listed[] = "$method $path";
        }

        $sets = [];
        foreach (self::routes() as [$method, $path]) {
            $other = $method === 'GET' ? 'POST' : 'GET';
            if (!in_array("$other $path", $listed, true)) {
                $sets["$other $path"] = [$other, $path];
            }
        }

        return $sets;
    }

    #[Test]
    #[DataProvider('unknownRoutes')]
    public function an_unknown_method_or_path_gives_no_route(string $method, string $path): void
    {
        self::assertNull(AuthRouter::router($method, $path));
    }

    /** @return array<string, array{string, string}> */
    public static function unknownRoutes(): array
    {
        return [
            'ruta que no existe'              => ['GET', '/auth/no-existe'],
            'barra al final'                  => ['GET', '/auth/me/'],
            'ruta en mayúsculas'              => ['GET', '/auth/ME'],
            'sin el prefijo del contexto'     => ['GET', '/me'],
            'ruta vacía'                      => ['GET', ''],
            'el método en minúsculas'         => ['get', '/auth/me'],
            'un método que la tabla no tiene' => ['DELETE', '/auth/me'],
            'método vacío'                    => ['', '/auth/me'],
        ];
    }

    /**
     * La lista completa de las rutas que piden sesión, leída de la tabla y no de la lista de este test:
     * con una ruta protegida de más o de menos falla, y quien la cambie tiene que decirlo aquí.
     */
    #[Test]
    public function the_routes_that_ask_for_a_session_are_exactly_me_and_create_user(): void
    {
        $protected = [];
        foreach (self::allRoutes() as $name => $route) {
            if (in_array(CheckAuthMiddleware::class, $route['middlewares'], true)) {
                $protected[] = $name;
            }
        }
        sort($protected);

        self::assertSame(['GET /auth/me', 'POST /auth/create-user'], $protected);
    }

    /**
     * La red de las rutas opt-in. El bootstrap ya responde 500 si un controller marcado con
     * RequiresAuthenticationInterface se ejecuta sin usuario en la petición, pero eso solo se ve al llamar
     * a esa ruta. Aquí se ve antes, sin levantar la app y para todas las rutas a la vez.
     */
    #[Test]
    public function every_controller_that_requires_authentication_is_on_a_route_with_the_auth_middleware(): void
    {
        $requiringAuthentication = [];
        $withoutMiddleware = [];
        foreach (self::allRoutes() as $name => $route) {
            if (!is_subclass_of($route['controller'], RequiresAuthenticationInterface::class)) {
                continue;
            }
            $requiringAuthentication[] = $name;
            if (!in_array(CheckAuthMiddleware::class, $route['middlewares'], true)) {
                $withoutMiddleware[] = $name;
            }
        }

        self::assertNotSame([], $requiringAuthentication, 'Ningún controller exige autenticación: la red no miró nada');
        self::assertSame([], $withoutMiddleware, 'Rutas sin CheckAuthMiddleware cuyo controller exige autenticación');
    }

    /** El bootstrap saca cada controller del contenedor y le llama a execute(): tiene que existir y tenerlo. */
    #[Test]
    public function every_controller_of_the_table_is_a_handler(): void
    {
        $notHandlers = [];
        foreach (self::allRoutes() as $name => $route) {
            if (!is_subclass_of($route['controller'], HandlerInterface::class)) {
                $notHandlers[] = $name;
            }
        }

        self::assertSame([], $notHandlers, 'Rutas cuyo controller no existe o no implementa HandlerInterface');
    }

    /** Con los middlewares el bootstrap hace lo mismo que con el controller: contenedor y execute(). */
    #[Test]
    public function every_middleware_of_the_table_is_a_handler(): void
    {
        $notHandlers = [];
        foreach (self::allRoutes() as $name => $route) {
            foreach ($route['middlewares'] as $middleware) {
                if (!is_subclass_of($middleware, HandlerInterface::class)) {
                    $notHandlers[] = "$name: $middleware";
                }
            }
        }

        self::assertSame([], $notHandlers, 'Middlewares que no existen o no implementan HandlerInterface');
    }

    /**
     * Router elige este router por el primer segmento de la URL y le pasa la ruta entera: a una ruta de
     * la tabla que no empiece por `/auth/` no llegaría ninguna petición.
     */
    #[Test]
    public function every_path_of_the_table_starts_with_the_prefix_of_the_context(): void
    {
        $unreachable = [];
        foreach (self::allRoutes() as $name => $route) {
            if (!str_starts_with($route['path'], '/auth/')) {
                $unreachable[] = $name;
            }
        }

        self::assertSame([], $unreachable, 'Rutas a las que Router nunca llegaría');
    }

    /**
     * Todas las rutas de la tabla, con "MÉTODO ruta" como clave. La tabla es privada y router() solo
     * responde por una ruta que ya se conoce, así que se lee con Reflection: es la única forma de ver
     * también las rutas que no están en la lista de este test.
     *
     * @return array<string, array{path: string, controller: class-string, middlewares: list<class-string>}>
     */
    private static function allRoutes(): array
    {
        /** @var array<string, array<string, array{controller: class-string, middlewares?: list<class-string>}>> $table */
        $table = (new ReflectionClass(AuthRouter::class))->getStaticPropertyValue('routes');

        $routes = [];
        foreach ($table as $method => $paths) {
            foreach ($paths as $path => $entry) {
                $routes["$method $path"] = [
                    'path'        => $path,
                    'controller'  => $entry['controller'],
                    'middlewares' => $entry['middlewares'] ?? [],
                ];
            }
        }
        self::assertNotEmpty($routes, 'No se pudo leer la tabla de rutas de AuthRouter');

        return $routes;
    }
}
