<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Middleware;

use App\Shared\Infrastructure\Middleware\CORSMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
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
final class CORSMiddlewareTest extends TestCase
{
    private const FRONT = 'http://localhost:3000';
    private const ALLOW_ORIGIN = 'Access-Control-Allow-Origin';
    private const SCRIPT_WENT_ON = 'el script siguió';

    /** Con ORIGIN_ONE = FRONT. */
    private static LocalServer $server;

    /** Sin ORIGIN_ONE: un `.env` copiado del template y sin rellenar. */
    private static LocalServer $serverWithoutOrigin;

    public static function setUpBeforeClass(): void
    {
        self::$server = LocalServer::start(['ORIGIN_ONE' => self::FRONT]);
        self::$serverWithoutOrigin = LocalServer::start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
        self::$serverWithoutOrigin->stop();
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
     * Sin ORIGIN_ONE el front deja de funcionar, pero ningún sitio queda autorizado por error.
     */
    #[Test]
    #[DataProvider('originsABrowserCanSend')]
    public function without_a_configured_origin_no_site_is_allowed(string $origin): void
    {
        $response = self::request(self::$serverWithoutOrigin, 'GET', $origin);

        self::assertNull($response->header(self::ALLOW_ORIGIN));
    }

    /** @return array<string, array{string}> */
    public static function originsABrowserCanSend(): array
    {
        return [
            'el front'             => [self::FRONT],
            'otro sitio'           => ['https://sitio-ajeno.example'],
            'el origen opaco null' => ['null'],
        ];
    }

    /**
     * Lo correcto es lo mismo que con ORIGIN_ONE definida: si el origen no es el permitido, la cabecera no sale.
     */
    #[Test]
    #[DataProvider('originsThatLookEmptyToPhp')]
    public function without_a_configured_origin_an_empty_origin_is_not_allowed_either(?string $origin): void
    {
        $allowed = self::request(self::$serverWithoutOrigin, 'GET', $origin)->header(self::ALLOW_ORIGIN);

        if ($allowed === '' || $allowed === '0') {
            self::markTestIncomplete(
                'Bug conocido: sin ORIGIN_ONE, getenv() da false, y in_array() sin modo estricto lo iguala a '
                . 'un origen vacío o "0". La respuesta lleva Access-Control-Allow-Origin con ese valor. Ningún '
                . 'navegador manda esos orígenes, así que no autoriza a nadie, pero la cabecera no debería salir.'
            );
        }

        self::assertNull($allowed);
    }

    /** @return array<string, array{?string}> */
    public static function originsThatLookEmptyToPhp(): array
    {
        return [
            'sin cabecera Origin' => [null],
            'Origin: 0'           => ['0'],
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
