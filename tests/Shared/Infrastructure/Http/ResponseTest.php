<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Http;

use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Toda respuesta de la API, de éxito o de error, sale por aquí con el mismo sobre JSON de cinco claves:
 * `{status, code, msg, data, metadata}`. El front actúa sobre `code` y muestra `msg`.
 *
 * Desde PHPUnit se ve el cuerpo (send() hace echo y aquí se captura) y el status HTTP, que en CLI se puede
 * leer con http_response_code(). La cabecera Content-Type no se ve: en CLI headers_list() sale vacío, así
 * que para comprobarla hace falta un servidor de verdad.
 */
#[CoversClass(Response::class)]
final class ResponseTest extends TestCase
{
    /** El status HTTP es estado global del proceso: cada test parte de 200 y lo deja en 200. */
    protected function setUp(): void
    {
        http_response_code(200);
    }

    protected function tearDown(): void
    {
        http_response_code(200);
    }

    #[Test]
    public function it_sends_an_envelope_with_exactly_five_keys(): void
    {
        $sent = self::send(new Response('Sesión cerrada'));

        $keys = array_keys($sent['envelope']);
        sort($keys);
        self::assertSame(['code', 'data', 'metadata', 'msg', 'status'], $keys);
    }

    /**
     * Lo mínimo que escribe un controller es el mensaje. Lo demás sale con su valor por defecto: 200,
     * `success`, y `code`, `data` y `metadata` nulos pero presentes (el sobre lleva siempre sus cinco
     * claves).
     */
    #[Test]
    public function a_response_with_only_a_message_is_a_200_success_with_everything_else_null(): void
    {
        $sent = self::send(new Response('Sesión cerrada'));

        self::assertSame(200, $sent['status']);
        self::assertSame('success', $sent['envelope']['status']);
        self::assertSame('Sesión cerrada', $sent['envelope']['msg']);
        self::assertNull($sent['envelope']['code']);
        self::assertNull($sent['envelope']['data']);
        self::assertNull($sent['envelope']['metadata']);
    }

    #[Test]
    #[DataProvider('httpStatuses')]
    public function it_sends_the_http_status_it_is_given(int $status): void
    {
        $sent = self::send(new Response('Un mensaje', $status));

        self::assertSame($status, $sent['status']);
    }

    /** @return array<string, array{int}> */
    public static function httpStatuses(): array
    {
        return [
            'creado'           => [201],
            'petición errónea' => [400],
            'sin autenticar'   => [401],
            'no encontrado'    => [404],
            'error interno'    => [500],
        ];
    }

    /**
     * Así arma HandlerExceptions una respuesta de error: cada dato va a su clave, sin cruzarse.
     */
    #[Test]
    public function it_sends_the_code_the_data_the_metadata_and_the_status_word_it_is_given(): void
    {
        $sent = self::send(new Response(
            msg: 'No se han recibido todos los datos requeridos.',
            status_code: 400,
            code: 'INCOMPLETE_PAYLOAD',
            data: ['missingFields' => ['email', 'rawPassword']],
            metadata: ['page' => 2],
            status: 'error',
        ));

        self::assertSame(400, $sent['status']);
        self::assertSame('error', $sent['envelope']['status']);
        self::assertSame('INCOMPLETE_PAYLOAD', $sent['envelope']['code']);
        self::assertSame('No se han recibido todos los datos requeridos.', $sent['envelope']['msg']);
        self::assertSame(['missingFields' => ['email', 'rawPassword']], $sent['envelope']['data']);
        self::assertSame(['page' => 2], $sent['envelope']['metadata']);
    }

    /**
     * El cuerpo es JSON: quien lo decodifica recupera las tildes, la ñ y los datos anidados tal como los
     * puso el controller (así viaja el perfil de `/auth/me`, con su lista de roles).
     */
    #[Test]
    public function the_body_is_json_that_keeps_accents_and_nested_data(): void
    {
        $profile = [
            'userName' => 'Ana María',
            'lastName' => 'Núñez',
            'email'    => 'ana@example.com',
            'roles'    => ['user_role', 'admin_role'],
        ];

        $sent = self::send(new Response(msg: 'Se ha recuperado el usuario correctamente.', data: $profile));

        self::assertSame('Se ha recuperado el usuario correctamente.', $sent['envelope']['msg']);
        self::assertSame($profile, $sent['envelope']['data']);
    }

    /**
     * Envía la respuesta como lo hace un controller y devuelve lo que saldría por la red: el status HTTP y
     * el cuerpo ya decodificado. Si el cuerpo no fuera JSON, json_decode lanza y el test falla.
     *
     * @return array{status: int|bool, envelope: array<mixed>}
     */
    private static function send(Response $response): array
    {
        ob_start();
        try {
            $response->send();
        } finally {
            $body = (string) ob_get_clean();
        }

        $envelope = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($envelope);

        return ['status' => http_response_code(), 'envelope' => $envelope];
    }
}
