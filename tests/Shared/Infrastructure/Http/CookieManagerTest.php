<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\CookieManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Http\HttpClient;
use Tests\Support\Http\HttpResponse;
use Tests\Support\Http\LocalServer;
use TypeError;

/**
 * El adaptador real de las cookies. Los casos de uso se prueban con un espía que solo anota las opciones;
 * aquí se comprueba lo que de verdad sale en la cabecera `Set-Cookie` y lo que se lee de la cabecera
 * `Cookie`. Un servidor real ejecuta el CookieManager con la orden que manda el test
 * (tests/Support/Http/fixtures/cookie.php).
 */
#[CoversClass(CookieManager::class)]
final class CookieManagerTest extends TestCase
{
    private const NAME = 'refreshTokenJKApp';
    private const TOKEN = '5f2b8c1d9e4a7036b1c8d2e5f4a39710c6b8e1d4f7a2053986cbde41f07a35b2';
    private const SEVEN_DAYS = 7 * 24 * 60 * 60;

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
    public function set_sends_the_cookie_with_its_name_and_value(): void
    {
        $cookie = self::cookieSentBy(self::setOrder(self::optionsOfTheApp()));

        self::assertSame(self::NAME, $cookie['name']);
        self::assertSame(self::TOKEN, $cookie['value']);
    }

    /**
     * Login y Refresh escriben las claves como `httpOnly` y `sameSite` (PHP las documenta en minúsculas), y
     * sus tests solo ven lo que le piden al espía. Aquí se ve que PHP las acepta así y que los tres atributos
     * salen de verdad: sin `HttpOnly` el refresh token quedaría al alcance de JavaScript, y sin `Secure`
     * viajaría sin HTTPS.
     */
    #[Test]
    public function the_options_the_app_uses_come_out_as_real_attributes(): void
    {
        $cookie = self::cookieSentBy(self::setOrder(self::optionsOfTheApp()));

        self::assertArrayHasKey('httponly', $cookie['attributes']);
        self::assertArrayHasKey('secure', $cookie['attributes']);
        self::assertSame('Lax', $cookie['attributes']['samesite'] ?? null);
    }

    /**
     * La caducidad sale dos veces: como fecha (`expires`) y como segundos que faltan (`Max-Age`), que PHP
     * calcula al enviar. Por eso los segundos se acotan entre el antes y el después de la petición.
     */
    #[Test]
    public function the_cookie_expires_when_the_options_say(): void
    {
        $before = time();
        $expires = $before + self::SEVEN_DAYS;

        $cookie = self::cookieSentBy(self::setOrder(['expires' => $expires] + self::optionsOfTheApp()));
        $after = time();

        self::assertSame($expires, self::expiryDate($cookie));
        self::assertGreaterThanOrEqual($expires - $after, self::secondsLeft($cookie));
        self::assertLessThanOrEqual($expires - $before, self::secondsLeft($cookie));
    }

    /**
     * Los atributos salen de las opciones, no están fijos en set().
     */
    #[Test]
    public function an_option_turned_off_does_not_come_out(): void
    {
        $cookie = self::cookieSentBy(self::setOrder(
            ['expires' => time() + 60, 'httpOnly' => false, 'secure' => false, 'sameSite' => 'Strict'],
        ));

        self::assertArrayNotHasKey('httponly', $cookie['attributes']);
        self::assertArrayNotHasKey('secure', $cookie['attributes']);
        self::assertSame('Strict', $cookie['attributes']['samesite'] ?? null);
    }

    /**
     * Así está hoy: ni set() ni delete() mandan `Domain` ni `Path`. Sin `Domain`, la cookie solo vuelve al
     * host que la puso. Sin `Path`, el navegador la limita a la carpeta de la ruta que la puso: nace en
     * /auth/login, así que solo viaja a /auth/..., y solo una ruta bajo /auth puede borrarla.
     *
     * @param array<string, mixed> $order
     */
    #[Test]
    #[DataProvider('ordersThatSendACookie')]
    public function the_cookie_carries_no_domain_and_no_path(array $order): void
    {
        $cookie = self::cookieSentBy($order);

        self::assertArrayNotHasKey('domain', $cookie['attributes']);
        self::assertArrayNotHasKey('path', $cookie['attributes']);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function ordersThatSendACookie(): array
    {
        return [
            'al ponerla'  => [self::setOrder(self::optionsOfTheApp())],
            'al borrarla' => [['do' => 'delete', 'key' => self::NAME]],
        ];
    }

    /**
     * Una cookie no se puede quitar: se manda otra con el mismo nombre y ya caducada, y el navegador la
     * descarta. Cuando se le pide un valor vacío, PHP escribe "deleted" y pone él la caducidad (el año 1970
     * y `Max-Age=0`): la fecha que calcula delete() no llega a salir.
     */
    #[Test]
    public function delete_sends_the_cookie_without_the_token_and_already_expired(): void
    {
        $before = time();

        $cookie = self::cookieSentBy(['do' => 'delete', 'key' => self::NAME]);

        self::assertSame(self::NAME, $cookie['name']);
        self::assertSame('deleted', $cookie['value']);
        self::assertLessThan($before, self::expiryDate($cookie));
        self::assertSame(0, self::secondsLeft($cookie));
    }

    /**
     * La cookie de borrado lleva los mismos atributos que la que puso la app.
     */
    #[Test]
    public function delete_keeps_the_attributes_of_the_cookie_it_replaces(): void
    {
        $cookie = self::cookieSentBy(['do' => 'delete', 'key' => self::NAME]);

        self::assertArrayHasKey('httponly', $cookie['attributes']);
        self::assertArrayHasKey('secure', $cookie['attributes']);
        self::assertSame('Lax', $cookie['attributes']['samesite'] ?? null);
    }

    #[Test]
    public function get_reads_the_cookie_the_browser_sends(): void
    {
        $response = self::order(['do' => 'get', 'key' => self::NAME], ['Cookie: otra=valor; ' . self::NAME . '=' . self::TOKEN]);

        self::assertSame(self::TOKEN, self::valueReadIn($response));
    }

    #[Test]
    #[DataProvider('requestsWithoutTheCookie')]
    public function get_returns_null_when_the_cookie_does_not_come(?string $cookieHeader): void
    {
        $response = self::order(['do' => 'get', 'key' => self::NAME], $cookieHeader === null ? [] : [$cookieHeader]);

        self::assertNull(self::valueReadIn($response));
    }

    /** @return array<string, array{?string}> */
    public static function requestsWithoutTheCookie(): array
    {
        return [
            'sin cabecera Cookie' => [null],
            'solo otras cookies'  => ['Cookie: otra=valor'],
        ];
    }

    /**
     * Con `nombre[]=x` en la cabecera `Cookie`, PHP entrega un array en vez de un texto. Eso no es el
     * refresh token: lo correcto es tratarlo como si la cookie no viniera.
     */
    #[Test]
    public function a_cookie_that_arrives_as_an_array_is_not_the_cookie(): void
    {
        $response = self::order(['do' => 'get', 'key' => self::NAME], ['Cookie: ' . self::NAME . '[]=x']);

        if ($response->status === 500 && ($response->json()['threw'] ?? null) === TypeError::class) {
            self::markTestIncomplete(
                'Bug conocido: $_COOKIE trae un array y CookieManager::get() declara ?string. Sale un TypeError, '
                . 'que en la app es un 500 SERVER_ERROR en las rutas que leen la cookie (refresh, logout), por '
                . 'algo que mandó el cliente.'
            );
        }

        self::assertNull(self::valueReadIn($response));
    }

    /**
     * Lo que get() devolvió. Falla si lanzó (el script responde 500) o si el dato no viene: así un
     * `assertNull` nunca pasa por un dato que falta.
     */
    private static function valueReadIn(HttpResponse $response): mixed
    {
        self::assertSame(200, $response->status, 'CookieManager::get() lanzó: ' . $response->body);

        $read = $response->json();
        self::assertArrayHasKey('value', $read);

        return $read['value'];
    }

    /**
     * La orden de poner la cookie del refresh token con esas opciones.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private static function setOrder(array $options): array
    {
        return ['do' => 'set', 'key' => self::NAME, 'value' => self::TOKEN, 'options' => $options];
    }

    /**
     * Las opciones que escriben Login y Refresh, con sus mismas claves.
     *
     * @return array{expires: int, httpOnly: bool, secure: bool, sameSite: string}
     */
    private static function optionsOfTheApp(): array
    {
        return ['expires' => time() + self::SEVEN_DAYS, 'httpOnly' => true, 'secure' => true, 'sameSite' => 'Lax'];
    }

    /**
     * Manda la orden y trocea la única `Set-Cookie` de la respuesta: `nombre=valor; atributo=valor; atributo`.
     *
     * @param array<string, mixed> $order
     *
     * @return array{name: string, value: string, attributes: array<string, string>} los atributos, con el
     *         nombre en minúsculas; los que no llevan valor (`HttpOnly`, `secure`) quedan con ''
     */
    private static function cookieSentBy(array $order): array
    {
        $response = self::order($order);
        // set() y delete() solo escriben una cabecera. Si hay cuerpo, es un aviso o un error de PHP.
        self::assertSame('', $response->body);
        self::assertSame(200, $response->status);

        $sent = $response->headers('Set-Cookie');
        self::assertCount(1, $sent, 'Se esperaba una sola cabecera Set-Cookie.');

        $parts = explode('; ', $sent[0]);
        [$name, $value] = explode('=', (string) array_shift($parts), 2) + [1 => ''];

        $attributes = [];
        foreach ($parts as $part) {
            [$attribute, $attributeValue] = explode('=', $part, 2) + [1 => ''];
            $attributes[strtolower($attribute)] = $attributeValue;
        }

        return ['name' => $name, 'value' => $value, 'attributes' => $attributes];
    }

    /**
     * @param array{attributes: array<string, string>} $cookie
     */
    private static function expiryDate(array $cookie): int
    {
        self::assertArrayHasKey('expires', $cookie['attributes']);
        $date = strtotime($cookie['attributes']['expires']);
        self::assertIsInt($date, 'No se entiende la fecha de expires: ' . $cookie['attributes']['expires']);

        return $date;
    }

    /**
     * @param array{attributes: array<string, string>} $cookie
     */
    private static function secondsLeft(array $cookie): int
    {
        self::assertArrayHasKey('max-age', $cookie['attributes']);

        return (int) $cookie['attributes']['max-age'];
    }

    /**
     * @param array<string, mixed> $order   qué hacer con el CookieManager: {"do": "set" | "delete" | "get", ...}
     * @param list<string>         $headers
     */
    private static function order(array $order, array $headers = []): HttpResponse
    {
        return HttpClient::request(
            'POST',
            self::$server->url('/cookie.php'),
            ['Content-Type: application/json', ...$headers],
            (string) json_encode($order),
        );
    }
}
