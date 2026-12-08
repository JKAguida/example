<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Router;

use App\Auth\Infrastructure\Router\AuthRouter;
use App\Shared\Infrastructure\Http\Exception\InvalidPathException;
use App\Shared\Infrastructure\Router\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * El orquestador de rutas: el primer segmento de la URL (`/auth/...`) elige el router del bounded
 * context, y ese router devuelve la ruta. Lo que no se encuentra sale siempre como InvalidPathException
 * (404 NOT_FOUND), falle el contexto, la ruta o el método.
 *
 * Se prueba con el router real de Auth. Qué controller atiende cada ruta lo fija AuthRouterTest.
 */
#[CoversClass(Router::class)]
#[UsesClass(AuthRouter::class)]
final class RouterTest extends TestCase
{
    /**
     * El orquestador no añade ni quita nada: devuelve la entrada del router del contexto, con su lista
     * de middlewares solo si la ruta la tiene.
     */
    #[Test]
    #[DataProvider('knownRoutes')]
    public function a_known_route_returns_what_the_router_of_its_context_gives(
        string $method,
        string $path,
        bool $hasMiddlewares,
    ): void {
        $entry = Router::resolve($method, $path);

        self::assertSame(AuthRouter::router($method, $path), $entry);
        self::assertSame($hasMiddlewares, isset($entry['middlewares']));
    }

    /**
     * Pendiente para el segundo contexto: un caso con una ruta suya, resuelta por su router. Mientras
     * solo exista Auth, que el primer segmento elija el router no se ve desde fuera: las rutas de Auth
     * ya llevan `/auth/` entero, así que mandarle también las de otro contexto acabaría en el mismo
     * "no encontrado".
     *
     * @return array<string, array{string, string, bool}>
     */
    public static function knownRoutes(): array
    {
        return [
            'ruta pública, sin middlewares'  => ['POST', '/auth/login', false],
            'ruta protegida, con middleware' => ['GET', '/auth/me', true],
        ];
    }

    #[Test]
    #[DataProvider('pathsOfAnUnknownContext')]
    public function a_path_of_an_unknown_context_is_not_found(string $path): void
    {
        $this->expectException(InvalidPathException::class);

        Router::resolve('GET', $path);
    }

    /** @return array<string, array{string}> */
    public static function pathsOfAnUnknownContext(): array
    {
        return [
            'contexto que no existe'   => ['/otro/me'],
            'contexto en mayúsculas'   => ['/AUTH/me'],
            'sin primer segmento'      => ['/'],
            'barra doble al principio' => ['//auth/me'],
            'sin la barra inicial'     => ['auth/me'],
        ];
    }

    /** `GET /auth/me` existe: lo que falla en cada caso es la ruta, que se compara letra por letra. */
    #[Test]
    #[DataProvider('unknownPathsOfAKnownContext')]
    public function an_unknown_path_of_a_known_context_is_not_found(string $path): void
    {
        $this->expectException(InvalidPathException::class);

        Router::resolve('GET', $path);
    }

    /** @return array<string, array{string}> */
    public static function unknownPathsOfAKnownContext(): array
    {
        return [
            'ruta que no existe'       => ['/auth/no-existe'],
            'solo el contexto'         => ['/auth'],
            'el contexto y una barra'  => ['/auth/'],
            'barra al final'           => ['/auth/me/'],
            'ruta en mayúsculas'       => ['/auth/ME'],
            'con la query sin separar' => ['/auth/me?x=1'],
        ];
    }

    /** No hay 405: una ruta que existe, pedida con otro método, es una ruta que no existe. */
    #[Test]
    #[DataProvider('knownPathsWithAnotherMethod')]
    public function a_known_path_with_another_method_is_not_found(string $method, string $path): void
    {
        $this->expectException(InvalidPathException::class);

        Router::resolve($method, $path);
    }

    /** @return array<string, array{string, string}> */
    public static function knownPathsWithAnotherMethod(): array
    {
        return [
            'GET en una ruta POST'             => ['GET', '/auth/login'],
            'POST en una ruta GET'             => ['POST', '/auth/me'],
            'el método en minúsculas'          => ['get', '/auth/me'],
            'HEAD en una ruta GET'             => ['HEAD', '/auth/me'],
            'un método que ninguna ruta tiene' => ['DELETE', '/auth/me'],
        ];
    }

    /**
     * La tabla guarda el router de cada contexto como texto y no como `::class`, así que ni PHP ni
     * PHPStan avisan de un nombre mal escrito: saldría como un error fatal (500) en la primera petición
     * a ese contexto. Recorre la tabla entera, también los contextos que se añadan después.
     */
    #[Test]
    public function every_registered_context_points_to_a_router_that_can_be_called(): void
    {
        $routers = (new ReflectionClass(Router::class))->getStaticPropertyValue('routers');
        self::assertIsArray($routers);
        self::assertNotEmpty($routers);

        $broken = [];
        foreach ($routers as $context => $class) {
            if (!is_callable([$class, 'router'])) {
                $broken[] = $context;
            }
        }

        self::assertSame([], $broken, 'Contextos cuyo router no existe o no tiene un router() estático');
    }

    /**
     * Una ruta sin ninguna barra no tiene segundo segmento: es un 404 como cualquier contexto desconocido, sin
     * el aviso "Undefined array key 1" que PHP lanzaba antes (con la configuración estricta de phpunit.xml un
     * aviso cuenta como fallo). Por HTTP no llega: `php -S` corta la conexión o da un PATH_INFO con barra, y
     * `OPTIONS *` lo corta CORS antes. Se arregló igual, para que el router no dependa de eso (2026-12-07).
     */
    #[Test]
    #[DataProvider('pathsWithoutASlash')]
    public function a_path_without_a_slash_is_not_found_and_raises_no_php_warning(string $path): void
    {
        $this->expectException(InvalidPathException::class);

        Router::resolve('GET', $path);
    }

    /** @return array<string, array{string}> */
    public static function pathsWithoutASlash(): array
    {
        return [
            'ruta vacía'               => [''],
            'el contexto sin su barra' => ['auth'],
            'un asterisco'             => ['*'],
        ];
    }
}
