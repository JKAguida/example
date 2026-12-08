<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Middleware;

use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Shared\Infrastructure\Exception\BadConfigurationException;
use App\Shared\Infrastructure\Middleware\CORSMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Support\Http\HttpClient;
use Tests\Support\Http\HttpResponse;
use Tests\Support\Http\LocalServer;

/**
 * El front y la API viven en orígenes distintos (localhost:3000 y localhost:8000), así que el navegador
 * solo deja al front leer las respuestas si la API lo autoriza con estas cabeceras. El middleware escribe
 * cabeceras y hace `exit` en OPTIONS: nada de eso se puede observar dentro del proceso de PHPUnit.
 *
 * Un servidor real ejecuta el middleware y después sigue con el script
 * (tests/Support/Http/fixtures/cors.php). El origen permitido le llega por su entorno, como a la app.
 */
#[CoversClass(CORSMiddleware::class)]
#[UsesClass(EnvironmentLoader::class)]
#[UsesClass(BadConfigurationException::class)]
final class CORSMiddlewareTest extends TestCase
{
    private const FRONT = 'http://localhost:3000';
    private const ALLOW_ORIGIN = 'Access-Control-Allow-Origin';
    private const SCRIPT_WENT_ON = 'el script siguió';

    /** Con ORIGIN_ONE = FRONT. */
    private static LocalServer $server;

    /** Sin ORIGIN_ONE: un `.env` copiado del template y sin rellenar. */
    private static LocalServer $serverWithoutOrigin;

    /** Con `ORIGIN_ONE=` en el `.env`, sin valor. */
    private static LocalServer $serverWithEmptyOrigin;

    public static function setUpBeforeClass(): void
    {
        self::$server = LocalServer::start(['ORIGIN_ONE' => self::FRONT]);
        self::$serverWithoutOrigin = LocalServer::start();
        self::$serverWithEmptyOrigin = LocalServer::start(['ORIGIN_ONE' => '']);
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
        self::$serverWithoutOrigin->stop();
        self::$serverWithEmptyOrigin->stop();
    }

    /**
     * `Allow-Credentials` es lo que deja viajar la cookie del refresh token en las peticiones del front.
     */
    #[Test]
    public function it_allows_the_configured_origin_with_credentials(): void
    {
        $response = self::request(self::$server, 'GET', self::FRONT);

        self::assertSame(self::FRONT, $response->header(self::ALLOW_ORIGIN));
        self::assertSame('true', $response->header('Access-Control-Allow-Credentials'));
    }

    /**
     * La comparación es exacta: un origen que se parece al permitido no es el permitido.
     */
    #[Test]
    #[DataProvider('originsThatAreNotTheFront')]
    public function it_does_not_allow_any_other_origin(string $origin): void
    {
        $response = self::request(self::$server, 'GET', $origin);

        self::assertNull($response->header(self::ALLOW_ORIGIN));
    }

    /** @return array<string, array{string}> */
    public static function originsThatAreNotTheFront(): array
    {
        return [
            'otro sitio'                   => ['https://sitio-ajeno.example'],
            'la ip en vez de localhost'    => ['http://127.0.0.1:3000'],
            'con barra final'              => ['http://localhost:3000/'],
            'otro puerto'                  => ['http://localhost:8000'],
            'https en vez de http'         => ['https://localhost:3000'],
            'en mayúsculas'                => ['HTTP://LOCALHOST:3000'],
            'el permitido como comienzo'   => ['http://localhost:3000.sitio-ajeno.example'],
            'el permitido como final'      => ['http://sitio-ajeno.example/http://localhost:3000'],
            'el origen opaco null'         => ['null'],
        ];
    }

    /**
     * Sin cabecera `Origin` no es una petición entre orígenes (curl, el propio servidor): no hay a quién autorizar.
     */
    #[Test]
    public function without_an_origin_header_it_allows_nobody(): void
    {
        $response = self::request(self::$server, 'GET', null);

        self::assertNull($response->header(self::ALLOW_ORIGIN));
    }

    /**
     * `Content-Type` y `Authorization` son las dos cabeceras que el front añade a cada petición.
     */
    #[Test]
    public function it_announces_the_methods_and_headers_it_accepts(): void
    {
        $response = self::request(self::$server, 'GET', self::FRONT);

        self::assertSame('GET, POST, OPTIONS, PUT, DELETE', $response->header('Access-Control-Allow-Methods'));
        self::assertSame('Content-Type, Authorization', $response->header('Access-Control-Allow-Headers'));
    }

    /**
     * Antes de un POST con JSON el navegador pregunta con OPTIONS. La respuesta son solo las cabeceras: el
     * middleware corta ahí y la petición no llega al router ni a ningún controller.
     */
    #[Test]
    public function a_preflight_gets_200_with_the_permission_and_the_script_stops_there(): void
    {
        $response = self::request(self::$server, 'OPTIONS', self::FRONT);

        self::assertSame(200, $response->status);
        self::assertSame(self::FRONT, $response->header(self::ALLOW_ORIGIN));
        self::assertSame('true', $response->header('Access-Control-Allow-Credentials'));
        self::assertSame('', $response->body);
    }

    /**
     * También corta, pero sin el permiso: el navegador no llega a mandar la petición de verdad.
     */
    #[Test]
    public function a_preflight_from_another_origin_stops_too_and_gets_no_permission(): void
    {
        $response = self::request(self::$server, 'OPTIONS', 'https://sitio-ajeno.example');

        self::assertNull($response->header(self::ALLOW_ORIGIN));
        self::assertSame('', $response->body);
    }

    /**
     * El middleware no rechaza nada: quien bloquea es el navegador, al no ver el permiso. La petición de
     * otro origen (o de curl) se atiende igual.
     */
    #[Test]
    #[DataProvider('requestsThatAreNotAPreflight')]
    public function any_other_method_goes_on_to_the_rest_of_the_script(string $method, ?string $origin): void
    {
        $response = self::request(self::$server, $method, $origin);

        self::assertSame(self::SCRIPT_WENT_ON, $response->body);
    }

    /** @return array<string, array{string, ?string}> */
    public static function requestsThatAreNotAPreflight(): array
    {
        return [
            'GET del front'      => ['GET', self::FRONT],
            'POST del front'     => ['POST', self::FRONT],
            'GET de otro origen' => ['GET', 'https://sitio-ajeno.example'],
            'GET sin origen'     => ['GET', null],
        ];
    }

    /**
     * Sin ORIGIN_ONE (o vacía) la configuración está mal: el middleware lanza BadConfigurationException, que
     * el bootstrap responde como 500 BAD_CONFIGURATION, y ninguna cabecera de permiso sale. Antes seguía:
     * getenv() daba false, e in_array() sin modo estricto lo igualaba a un origen vacío o "0" y mandaba
     * Access-Control-Allow-Origin con ese valor (decidido el 2026-12-07).
     */
    #[Test]
    #[DataProvider('requestsWithoutAConfiguredOrigin')]
    public function without_a_configured_origin_every_request_fails_as_bad_configuration(
        string $server,
        string $method,
        ?string $origin,
    ): void {
        $response = HttpClient::request(
            $method,
            ($server === 'vacía' ? self::$serverWithEmptyOrigin : self::$serverWithoutOrigin)->url('/cors.php'),
            $origin === null ? [] : ['Origin: ' . $origin],
        );

        self::assertSame(500, $response->status, $response->body);
        $thrown = $response->json();
        self::assertSame(BadConfigurationException::class, $thrown['threw'] ?? null);
        self::assertStringContainsString('ORIGIN_ONE', (string) ($thrown['message'] ?? ''));
        self::assertNull($response->header(self::ALLOW_ORIGIN));
        self::assertStringNotContainsString(self::SCRIPT_WENT_ON, $response->body);
    }

    /** @return array<string, array{string, string, ?string}> */
    public static function requestsWithoutAConfiguredOrigin(): array
    {
        return [
            'el front'                  => ['sin definir', 'GET', self::FRONT],
            'otro sitio'                => ['sin definir', 'GET', 'https://sitio-ajeno.example'],
            'el origen opaco null'      => ['sin definir', 'GET', 'null'],
            'sin cabecera Origin'       => ['sin definir', 'GET', null],
            'Origin: 0'                 => ['sin definir', 'GET', '0'],
            'la consulta previa OPTIONS' => ['sin definir', 'OPTIONS', self::FRONT],
            'definida pero vacía'       => ['vacía', 'GET', self::FRONT],
            'vacía, sin cabecera Origin' => ['vacía', 'GET', null],
        ];
    }

    /**
     * Falla si el middleware lanzó (el script responde 500) o escribió algo que no debía, como un aviso de
     * PHP: así un `assertNull` sobre una cabecera nunca pasa porque el script se rompió antes de mandarla.
     */
    private static function request(LocalServer $server, string $method, ?string $origin): HttpResponse
    {
        $response = HttpClient::request($method, $server->url('/cors.php'), $origin === null ? [] : ['Origin: ' . $origin]);

        self::assertSame(200, $response->status, $response->body);
        self::assertContains($response->body, ['', self::SCRIPT_WENT_ON]);

        return $response;
    }
}
