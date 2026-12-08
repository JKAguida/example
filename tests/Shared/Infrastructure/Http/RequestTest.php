<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Request es el único sitio que lee el entorno de la petición: ningún controller toca superglobales.
 * Tiene dos constructores, como las entidades: reconstitute() recibe los valores (para pruebas) y create()
 * los saca de $_SERVER, $_GET y el cuerpo.
 *
 * PHPUnit corre en CLI, donde no hay petición: los tests de create() la escriben en las superglobales, y
 * setUp()/tearDown() las guardan y las devuelven como estaban. Dos cosas no se pueden ver desde aquí y
 * necesitan un servidor de verdad: el cuerpo JSON (en CLI `php://input` viene vacío) y la cabecera
 * Authorization leída con apache_request_headers(), que en CLI no existe (con `php -S` sí, y es el primer
 * sitio donde create() la busca).
 */
#[CoversClass(Request::class)]
final class RequestTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    /** @var array<mixed> */
    private array $serverBefore;

    /** @var array<mixed> */
    private array $getBefore;

    /** Una petición mínima (`GET /auth/me`, sin cabeceras ni parámetros); cada test cambia lo suyo. */
    protected function setUp(): void
    {
        $this->serverBefore = $_SERVER;
        $this->getBefore = $_GET;

        unset(
            $_SERVER['PATH_INFO'],
            $_SERVER['HTTP_AUTHORIZATION'],
            $_SERVER['REDIRECT_HTTP_AUTHORIZATION'],
            $_SERVER['HTTP_USER_AGENT'],
        );
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/auth/me';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $_GET = [];
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBefore;
        $_GET = $this->getBefore;
    }

    // ---- reconstitute(): los valores llegan por parámetro ----

    #[Test]
    public function it_is_rebuilt_with_the_values_it_is_given(): void
    {
        $request = Request::reconstitute(
            method: 'POST',
            path: '/auth/login',
            body: ['email' => 'ana@example.com', 'rawPassword' => 'una contraseña'],
            query: ['confirmation' => 'abc123'],
            ip: '198.51.100.24',
            authorization: 'Bearer abc.def.ghi',
            userAgent: 'Mozilla/5.0 (X11; Linux x86_64)',
        );

        self::assertSame('POST', $request->method());
        self::assertSame('/auth/login', $request->path());
        self::assertSame(['email' => 'ana@example.com', 'rawPassword' => 'una contraseña'], $request->body());
        self::assertSame(['confirmation' => 'abc123'], $request->query());
        self::assertSame('198.51.100.24', $request->ip());
        self::assertSame('Bearer abc.def.ghi', $request->authorization());
        self::assertSame('Mozilla/5.0 (X11; Linux x86_64)', $request->userAgent());
    }

    #[Test]
    public function it_can_be_rebuilt_without_body_query_or_authorization(): void
    {
        $request = self::rebuiltRequest();

        self::assertNull($request->body());
        self::assertNull($request->query());
        self::assertNull($request->authorization());
    }

    /**
     * El navegador se guarda con cada sesión (refresh token) en una columna que no admite nulos. Cuando no
     * se conoce, Request lo llama "unknown" en vez de devolver null.
     */
    #[Test]
    public function a_request_rebuilt_without_a_browser_calls_it_unknown(): void
    {
        self::assertSame('unknown', self::rebuiltRequest()->userAgent());
    }

    // ---- create(): los valores salen de las superglobales ----

    #[Test]
    public function it_reads_the_method(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        self::assertSame('POST', Request::create()->method());
    }

    /**
     * PATH_INFO es la ruta que queda después del script y ya viene sin query. Si el servidor la da, manda
     * sobre REQUEST_URI, que puede traer delante el nombre del script.
     */
    #[Test]
    public function it_takes_the_path_from_path_info_when_the_server_gives_it(): void
    {
        $_SERVER['PATH_INFO'] = '/auth/login';
        $_SERVER['REQUEST_URI'] = '/index.php/auth/login?origen=correo';

        self::assertSame('/auth/login', Request::create()->path());
    }

    #[Test]
    public function without_path_info_it_takes_the_path_from_the_request_uri(): void
    {
        $_SERVER['REQUEST_URI'] = '/auth/logout';

        self::assertSame('/auth/logout', Request::create()->path());
    }

    /**
     * REQUEST_URI trae la URL tal como la escribió el cliente, con sus parámetros. El router compara la
     * ruta de forma exacta: si la query se quedara pegada, `/auth/confirm?confirmation=…` daría 404.
     */
    #[Test]
    #[DataProvider('requestUrisWithQuery')]
    public function the_path_never_carries_the_query_string(string $requestUri, string $expectedPath): void
    {
        $_SERVER['REQUEST_URI'] = $requestUri;

        self::assertSame($expectedPath, Request::create()->path());
    }

    /** @return array<string, array{string, string}> */
    public static function requestUrisWithQuery(): array
    {
        return [
            'un parámetro'           => ['/auth/confirm?confirmation=abc123', '/auth/confirm'],
            'varios parámetros'      => ['/auth/reset-password?confirmation=abc123&origen=correo', '/auth/reset-password'],
            'interrogación sin nada' => ['/auth/me?', '/auth/me'],
            'dos interrogaciones'    => ['/auth/confirm?confirmation=abc?123', '/auth/confirm'],
        ];
    }

    #[Test]
    public function it_reads_the_query_parameters(): void
    {
        $_GET = ['confirmation' => 'abc123', 'origen' => 'correo'];

        self::assertSame(['confirmation' => 'abc123', 'origen' => 'correo'], Request::create()->query());
    }

    /**
     * Sin parámetros la query es una lista vacía, no null. A PayloadValidator le da igual: trata las dos
     * como "no vino nada".
     */
    #[Test]
    public function without_parameters_the_query_is_empty(): void
    {
        self::assertSame([], Request::create()->query());
    }

    #[Test]
    public function it_reads_the_ip_of_the_client(): void
    {
        $_SERVER['REMOTE_ADDR'] = '198.51.100.24';

        self::assertSame('198.51.100.24', Request::create()->ip());
    }

    #[Test]
    public function it_reads_the_browser(): void
    {
        $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (X11; Linux x86_64)';

        self::assertSame('Mozilla/5.0 (X11; Linux x86_64)', Request::create()->userAgent());
    }

    /**
     * El navegador se guarda con la sesión en una columna de 500 caracteres en UTF-8, y MySQL en modo estricto
     * rechaza lo que no cabe o no es UTF-8 válido: el login y el refresh daban 500. Request lo deja listo a la
     * entrada: los bytes inválidos se cambian por "?" y se corta a 500 caracteres (decidido el 2026-12-07).
     */
    #[Test]
    #[DataProvider('browsersThatNeedCleaning')]
    public function the_browser_is_left_as_valid_utf8_of_at_most_500_characters(string $header, string $expected): void
    {
        $_SERVER['HTTP_USER_AGENT'] = $header;

        $browser = Request::create()->userAgent();

        self::assertSame($expected, $browser);
        self::assertTrue(mb_check_encoding($browser, 'UTF-8'));
        self::assertLessThanOrEqual(500, mb_strlen($browser, 'UTF-8'));
    }

    /** @return array<string, array{string, string}> */
    public static function browsersThatNeedCleaning(): array
    {
        return [
            '501 caracteres'                     => [str_repeat('a', 501), str_repeat('a', 500)],
            'muy largo'                          => [str_repeat('Mozilla ', 2000), mb_substr(str_repeat('Mozilla ', 2000), 0, 500)],
            '500 caracteres de dos bytes caben'  => [str_repeat('ñ', 500), str_repeat('ñ', 500)],
            '501 de dos bytes: se corta por letras, no por bytes' => [str_repeat('ñ', 501), str_repeat('ñ', 500)],
            'un byte que no es UTF-8'            => ["Mozilla \xFF Firefox", 'Mozilla ? Firefox'],
            'una ñ en Latin-1'                   => ["Espa\xF1a", 'Espa?a'],
            'un carácter de 4 bytes cortado'     => ["Mozilla \xF0\x9F\x98", 'Mozilla ?'],
        ];
    }

    /** La cabecera User-Agent es opcional (curl puede no mandarla): el login no debe romperse por eso. */
    #[Test]
    public function a_request_without_the_browser_header_calls_it_unknown(): void
    {
        self::assertSame('unknown', Request::create()->userAgent());
    }

    #[Test]
    public function a_request_without_the_authorization_header_has_none(): void
    {
        self::assertNull(Request::create()->authorization());
    }

    /**
     * La cabecera puede llegar en dos claves de $_SERVER según el servidor: la directa, o la que deja
     * Apache cuando reescribe la URL (mod_rewrite). Con cualquiera de las dos el middleware debe encontrar
     * el access token.
     */
    #[Test]
    #[DataProvider('serverKeysOfTheAuthorizationHeader')]
    public function it_reads_the_authorization_header(string $serverKey): void
    {
        $_SERVER[$serverKey] = 'Bearer abc.def.ghi';

        self::assertSame('Bearer abc.def.ghi', Request::create()->authorization());
    }

    #[Test]
    #[DataProvider('serverKeysOfTheAuthorizationHeader')]
    public function it_trims_the_spaces_around_the_authorization_header(string $serverKey): void
    {
        $_SERVER[$serverKey] = "  Bearer abc.def.ghi \t ";

        self::assertSame('Bearer abc.def.ghi', Request::create()->authorization());
    }

    /** @return array<string, array{string}> */
    public static function serverKeysOfTheAuthorizationHeader(): array
    {
        return [
            'cabecera directa'             => ['HTTP_AUTHORIZATION'],
            'Apache después de reescribir' => ['REDIRECT_HTTP_AUTHORIZATION'],
        ];
    }

    #[Test]
    public function the_direct_authorization_header_wins_over_the_one_left_by_a_rewrite(): void
    {
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer la.directa';
        $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] = 'Bearer la.reescrita';

        self::assertSame('Bearer la.directa', Request::create()->authorization());
    }

    /**
     * En CLI `php://input` viene vacío, así que esto es justo una petición sin cuerpo (un GET, o un POST
     * que no manda nada): el cuerpo es null y PayloadValidator responde "faltan todos los campos".
     */
    #[Test]
    public function a_request_without_a_body_has_none(): void
    {
        self::assertNull(Request::create()->body());
    }

    // ---- userId: lo único que cambia después de construirla ----

    /**
     * La petición nace sin usuario. Lo pone el middleware de autenticación cuando el access token es
     * válido, y el controller lo lee del mismo objeto.
     */
    #[Test]
    public function it_has_no_user_until_one_is_set(): void
    {
        $request = self::rebuiltRequest();
        self::assertNull($request->userId());

        $request->setUserId(self::ANA);

        self::assertSame(self::ANA, $request->userId());
    }

    /**
     * Una vez que el middleware dijo quién es el usuario, nada más adelante en la misma petición puede
     * cambiarlo por otro.
     */
    #[Test]
    public function only_the_first_user_id_counts(): void
    {
        $request = self::rebuiltRequest();
        $request->setUserId(self::ANA);

        $request->setUserId(self::BETO);

        self::assertSame(self::ANA, $request->userId());
    }

    /** Una petición sin nada opcional: sin cuerpo, sin query, sin Authorization y sin navegador. */
    private static function rebuiltRequest(): Request
    {
        return Request::reconstitute(
            method: 'GET',
            path: '/auth/me',
            body: null,
            query: null,
            ip: '203.0.113.7',
            authorization: null,
            userAgent: null,
        );
    }
}
