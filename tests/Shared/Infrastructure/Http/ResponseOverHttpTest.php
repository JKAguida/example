<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\Http\HttpClient;
use Tests\Support\Http\HttpResponse;
use Tests\Support\Http\LocalServer;

/**
 * Response::send() escribe el status y una cabecera además del cuerpo, y en el proceso de PHPUnit las
 * cabeceras no se pueden leer. Aquí un servidor real construye la Response con los argumentos que manda el
 * test y la envía (tests/Support/Http/fixtures/response.php): se comprueba lo que recibe un cliente.
 */
#[CoversClass(Response::class)]
final class ResponseOverHttpTest extends TestCase
{
    private static LocalServer $server;

    public static function setUpBeforeClass(): void
    {
        self::$server = LocalServer::start();
    }

    public static function tearDownAfterClass(): void
    {
        self::$server->stop();
    }

    /**
     * El front no decide solo por el `code` del cuerpo: para renovar la sesión exige además un status 401.
     */
    #[Test]
    #[DataProvider('statusesOfTheErrorTable')]
    public function the_status_line_carries_the_given_status(int $status): void
    {
        $response = self::sent(['msg' => 'un mensaje', 'status_code' => $status]);

        self::assertSame($status, $response->status);
    }

    /** @return array<string, array{int}> */
    public static function statusesOfTheErrorTable(): array
    {
        return [
            'éxito'              => [200],
            'creado'             => [201],
            'dato del cliente'   => [400],
            'sin sesión'         => [401],
            'sin permiso'        => [403],
            'ruta que no existe' => [404],
            'email repetido'     => [409],
            'error interno'      => [500],
        ];
    }

    #[Test]
    public function without_a_status_it_answers_200(): void
    {
        $response = self::sent(['msg' => 'un mensaje']);

        self::assertSame('HTTP/1.1 200 OK', $response->statusLine);
    }

    #[Test]
    public function it_declares_the_body_as_json(): void
    {
        $response = self::sent(['msg' => 'un mensaje']);

        self::assertSame('application/json', $response->header('Content-Type'));
    }

    /**
     * El sobre que comparten todas las respuestas, de éxito o de error: siempre las cinco claves.
     */
    #[Test]
    public function the_body_is_the_envelope_with_everything_it_was_given(): void
    {
        $response = self::sent([
            'msg' => 'No se han recibido todos los datos requeridos.',
            'status_code' => 400,
            'code' => 'INCOMPLETE_PAYLOAD',
            'data' => ['missingFields' => ['email', 'rawPassword']],
            'metadata' => ['pagina' => 1],
            'status' => 'error',
        ]);

        self::assertSame(
            [
                'status' => 'error',
                'code' => 'INCOMPLETE_PAYLOAD',
                'msg' => 'No se han recibido todos los datos requeridos.',
                'data' => ['missingFields' => ['email', 'rawPassword']],
                'metadata' => ['pagina' => 1],
            ],
            $response->json(),
        );
    }

    #[Test]
    public function with_only_a_message_the_envelope_is_a_success_and_the_rest_is_null(): void
    {
        $response = self::sent(['msg' => 'Inicio de sesión exitoso']);

        self::assertSame(
            ['status' => 'success', 'code' => null, 'msg' => 'Inicio de sesión exitoso', 'data' => null, 'metadata' => null],
            $response->json(),
        );
    }

    /**
     * @param array<string, mixed> $arguments los argumentos del constructor de Response, por su nombre
     */
    private static function sent(array $arguments): HttpResponse
    {
        return HttpClient::request(
            'POST',
            self::$server->url('/response.php'),
            ['Content-Type: application/json'],
            (string) json_encode($arguments),
        );
    }
}
