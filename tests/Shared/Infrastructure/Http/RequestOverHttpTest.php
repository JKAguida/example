<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Http\HttpClient;
use Tests\Support\Http\HttpResponse;
use Tests\Support\Http\LocalServer;

/**
 * Request::create() lee la petición del entorno de PHP: las superglobales y php://input. Eso solo existe
 * en una petición de verdad (en el proceso de PHPUnit el cuerpo llega vacío), así que aquí un servidor real
 * ejecuta create() y devuelve lo que leyó: tests/Support/Http/fixtures/request.php.
 */
#[CoversClass(Request::class)]
final class RequestOverHttpTest extends TestCase
{
    private const JSON = ['Content-Type: application/json'];

    private static LocalServer $server;

    public static function setUpBeforeClass(): void
    {
        self::$server = LocalServer::start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    #[Test]
    public function it_reads_a_json_object_body_as_an_array(): void
    {
        $seen = self::seenIn('POST', headers: self::JSON, body: (string) json_encode([
            'email' => 'ana@example.com',
            'rawPassword' => 'una contraseña de ejemplo',
            'intentos' => 3,
            'extra' => ['lista' => [1, 2]],
        ]));

        self::assertSame(
            [
                'email' => 'ana@example.com',
                'rawPassword' => 'una contraseña de ejemplo',
                'intentos' => 3,
                'extra' => ['lista' => [1, 2]],
            ],
            $seen['body'],
        );
    }

    /**
     * Sin cuerpo que se pueda usar, body() es null y es PayloadValidator quien responde 400 al cliente.
     */
    #[Test]
    #[DataProvider('bodiesItCannotUse')]
    public function a_body_it_cannot_use_is_null(?string $body): void
    {
        $seen = self::seenIn('POST', headers: self::JSON, body: $body);

        self::assertNull($seen['body']);
    }

    /** @return array<string, array{?string}> */
    public static function bodiesItCannotUse(): array
    {
        return [
            'sin cuerpo'           => [null],
            'cuerpo vacío'         => [''],
            'texto que no es JSON' => ['esto no es json'],
            'JSON cortado'         => ['{"email":"ana@example.com"'],
            'el null de JSON'      => ['null'],
        ];
    }

    /**
     * Un número, un texto o un booleano sueltos son JSON válido, pero no son un objeto con campos: se tratan
     * como cualquier otro cuerpo que no sirve. Hasta el 2026-12-07 json_decode() los devolvía tal cual,
     * Request::create() los pasaba a un parámetro ?array y salía un TypeError: un 500 en cualquier ruta.
     */
    #[Test]
    #[DataProvider('jsonBodiesThatAreNotAnObject')]
    public function a_json_body_that_is_not_an_object_is_null_too(string $body): void
    {
        $response = self::send('POST', headers: self::JSON, body: $body);

        self::assertNull(self::seenBy($response)['body']);
    }

    /** @return array<string, array{string}> */
    public static function jsonBodiesThatAreNotAnObject(): array
    {
        return [
            'un número'   => ['5'],
            'un texto'    => ['"hola"'],
            'un booleano' => ['true'],
        ];
    }

    #[Test]
    #[DataProvider('methods')]
    public function it_reads_the_method(string $method): void
    {
        $seen = self::seenIn($method);

        self::assertSame($method, $seen['method']);
    }

    /** @return array<string, array{string}> */
    public static function methods(): array
    {
        return ['GET' => ['GET'], 'POST' => ['POST'], 'PUT' => ['PUT'], 'DELETE' => ['DELETE']];
    }

    /**
     * PATH_INFO es lo que queda de la URL después del script. Así sirve `php -S -t public` la app:
     * /auth/me no es un archivo, PHP ejecuta index.php y le deja la ruta ahí. Aquí request.php hace de
     * index.php.
     */
    #[Test]
    public function it_takes_the_path_from_path_info_when_the_server_gives_it(): void
    {
        $seen = self::seenIn('GET', '/request.php/auth/me?confirmation=abc');

        self::assertSame('/auth/me', $seen['path']);
    }

    /**
     * Sin PATH_INFO queda REQUEST_URI, que trae la query pegada: la ruta es lo que va antes del `?`.
     */
    #[Test]
    public function without_path_info_it_takes_the_request_uri_without_the_query(): void
    {
        $seen = self::seenIn('GET', '/request.php?confirmation=abc');

        self::assertSame('/request.php', $seen['path']);
    }

    #[Test]
    public function it_reads_the_query_parameters_already_decoded(): void
    {
        $seen = self::seenIn('GET', '/request.php?confirmation=abc123&email=ana%40example.com');

        self::assertSame(['confirmation' => 'abc123', 'email' => 'ana@example.com'], $seen['query']);
    }

    #[Test]
    public function without_a_query_the_parameters_are_an_empty_array(): void
    {
        $seen = self::seenIn('GET');

        self::assertSame([], $seen['query']);
    }

    #[Test]
    public function the_ip_is_the_one_of_the_connection(): void
    {
        $seen = self::seenIn('GET');

        self::assertSame('127.0.0.1', $seen['ip']);
    }

    /**
     * La ip se guarda con cada sesión. Si saliera de una cabecera, el cliente podría escribir la que quisiera.
     */
    #[Test]
    public function a_header_cannot_change_the_ip(): void
    {
        $seen = self::seenIn('GET', headers: ['X-Forwarded-For: 203.0.113.9', 'Client-Ip: 203.0.113.9']);

        self::assertSame('127.0.0.1', $seen['ip']);
    }

    #[Test]
    public function it_reads_the_browser_from_the_user_agent_header(): void
    {
        $seen = self::seenIn('GET', headers: ['User-Agent: Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0']);

        self::assertSame('Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0', $seen['userAgent']);
    }

    /**
     * Lo que llega de verdad por la cabecera: largo o con bytes que no son UTF-8. Request lo deja como texto
     * válido de 500 caracteres como mucho (ver RequestTest). Con bytes inválidos el script de prueba ni
     * siquiera podía responder: json_encode() falla con ellos.
     */
    #[Test]
    #[DataProvider('browserHeadersThatNeedCleaning')]
    public function a_browser_header_that_is_too_long_or_not_utf8_arrives_clean(string $header, string $expected): void
    {
        $seen = self::seenIn('GET', headers: ['User-Agent: ' . $header]);

        self::assertSame($expected, $seen['userAgent']);
    }

    /** @return array<string, array{string, string}> */
    public static function browserHeadersThatNeedCleaning(): array
    {
        return [
            '501 caracteres'          => [str_repeat('a', 501), str_repeat('a', 500)],
            'un byte que no es UTF-8' => ["Mozilla \xFF Firefox", 'Mozilla ? Firefox'],
        ];
    }

    #[Test]
    public function without_a_user_agent_header_the_browser_is_unknown(): void
    {
        $seen = self::seenIn('GET');

        self::assertSame('unknown', $seen['userAgent']);
    }

    /**
     * El nombre de una cabecera no distingue mayúsculas, y HTTP/2 las manda todas en minúsculas.
     */
    #[Test]
    #[DataProvider('spellingsOfTheAuthorizationHeader')]
    public function it_reads_the_authorization_header_however_its_name_is_written(string $name): void
    {
        $seen = self::seenIn('GET', headers: [$name . ': Bearer cabecera.contenido.firma']);

        self::assertSame('Bearer cabecera.contenido.firma', $seen['authorization']);
    }

    /** @return array<string, array{string}> */
    public static function spellingsOfTheAuthorizationHeader(): array
    {
        return [
            'como la escribe el front' => ['Authorization'],
            'en minúsculas'            => ['authorization'],
            'en mayúsculas'            => ['AUTHORIZATION'],
        ];
    }

    #[Test]
    public function without_an_authorization_header_there_is_none(): void
    {
        $seen = self::seenIn('GET');

        self::assertNull($seen['authorization']);
    }

    /**
     * Es lo que manda el front cuando no tiene access token: la cabecera, sin valor (`Authorization;` es
     * como se le pide a curl una cabecera vacía). Llega como texto vacío y no como null.
     */
    #[Test]
    public function an_empty_authorization_header_is_an_empty_string(): void
    {
        $seen = self::seenIn('GET', headers: ['Authorization;']);

        self::assertSame('', $seen['authorization']);
    }

    /**
     * Lo que Request::create() leyó de una petición.
     *
     * @param list<string> $headers
     *
     * @return array<string, mixed>
     */
    private static function seenIn(
        string $method,
        string $path = '/request.php',
        array $headers = [],
        ?string $body = null,
    ): array {
        return self::seenBy(self::send($method, $path, $headers, $body));
    }

    /**
     * Lo que el script devolvió, con todos sus datos. Falla si create() lanzó (el script responde 500) o si
     * falta alguno: así un `assertNull` nunca pasa por un dato que no vino.
     *
     * @return array<string, mixed>
     */
    private static function seenBy(HttpResponse $response): array
    {
        self::assertSame(200, $response->status, 'Request::create() lanzó: ' . $response->body);

        $seen = $response->json();
        self::assertSame(['method', 'path', 'body', 'query', 'ip', 'userAgent', 'authorization'], array_keys($seen));

        return $seen;
    }

    /**
     * @param list<string> $headers
     */
    private static function send(
        string $method,
        string $path = '/request.php',
        array $headers = [],
        ?string $body = null,
    ): HttpResponse {
        return HttpClient::request($method, self::$server->url($path), $headers, $body);
    }
}
