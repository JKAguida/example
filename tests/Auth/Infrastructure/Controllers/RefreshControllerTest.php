<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\DTO\LoginResponseDTO;
use App\Auth\Application\UseCase\Refresh;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Infrastructure\Controllers\RefreshController;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Request;
use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Application\Security\FakeTokenGenerator;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Shared\Application\Port\CookieManagerSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * `POST /auth/refresh`. El controller no lee el cuerpo: la sesión que se renueva es la de la cookie (eso lo
 * resuelve el caso de uso), y él solo le pasa el navegador y la ip de la petición y responde con el access
 * token nuevo. No atrapa nada: si el caso de uso falla, la excepción sube tal cual y la respuesta de error
 * la arma HandlerExceptions.
 *
 * El caso de uso es el real, montado sobre los dobles en memoria. Que recibió bien los datos se comprueba
 * por su efecto (la sesión nueva que quedó guardada), no porque se le haya llamado.
 */
#[CoversClass(RefreshController::class)]
#[UsesClass(Refresh::class)]
#[UsesClass(LoginResponseDTO::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(InvalidTokenException::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(Request::class)]
#[UsesClass(Response::class)]
final class RefreshControllerTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const COOKIE = 'refreshTokenJKApp';
    private const OLD_USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/139.0';
    private const OLD_IP = '203.0.113.7';
    private const NEW_USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';
    private const NEW_IP = '198.51.100.20';

    private InMemoryRefreshTokenRepository $sessions;
    private CookieManagerSpy $cookies;

    protected function setUp(): void
    {
        // El status es estado global del proceso: cada test parte del 200 de una petición recién llegada.
        http_response_code(200);
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->cookies = new CookieManagerSpy();
    }

    /** El status que deja el controller es estado global del proceso: no se le deja puesto a la clase siguiente. */
    protected function tearDown(): void
    {
        http_response_code(200);
    }

    #[Test]
    public function a_live_session_answers_200_with_a_new_access_token_for_its_user(): void
    {
        $this->browserSendsSession($this->storeSession());

        $envelope = $this->responseTo($this->request());

        self::assertSame(200, http_response_code());
        self::assertSame('success', $envelope['status']);
        self::assertNull($envelope['code']);
        self::assertSame('Sesión actualizada', $envelope['msg']);
        self::assertSame(['accessToken' => FakeTokenGenerator::tokenFor(self::USER_ID)], $envelope['data']);
        self::assertNull($envelope['metadata']);
    }

    /**
     * Cada dato llegó a su sitio: la sesión nueva lleva el navegador y la ip de esta petición, que son
     * distintos entre sí y de los de la sesión vieja (cruzarlos haría fallar este test). Qué pasa con la
     * sesión vieja es cosa del caso de uso y lo fija RefreshTest: aquí no se mira.
     */
    #[Test]
    public function the_new_session_is_stored_with_the_browser_and_the_ip_of_the_request(): void
    {
        $old = $this->storeSession();
        $this->browserSendsSession($old);

        $this->responseTo($this->request());

        $cookie = (string) $this->cookies->get(self::COOKIE);
        self::assertNotSame($old->tokenValue()->value(), $cookie);
        $new = $this->sessions->findByTokenValue(TokenValue::fromString($cookie));
        self::assertNotNull($new, 'la cookie lleva el secreto de la sesión nueva');
        self::assertSame(self::USER_ID, $new->userId()->value());
        self::assertSame(self::NEW_USER_AGENT, $new->userAgent());
        self::assertSame(self::NEW_IP, $new->ip());
    }

    /** El navegador y la ip los pone el servidor al leer la petición: el cliente no los elige desde un cuerpo. */
    #[Test]
    public function the_browser_and_the_ip_come_from_the_request_and_not_from_a_body(): void
    {
        $this->browserSendsSession($this->storeSession());

        $this->responseTo($this->request(['userAgent' => 'un navegador inventado', 'ip' => '192.0.2.99']));

        $new = $this->sessions->findByTokenValue(TokenValue::fromString((string) $this->cookies->get(self::COOKIE)));
        self::assertNotNull($new);
        self::assertSame(self::NEW_USER_AGENT, $new->userAgent());
        self::assertSame(self::NEW_IP, $new->ip());
    }

    /** Sin try/catch en el controller: la excepción del caso de uso es la que llega al handler (401 TOKEN_INVALID). */
    #[Test]
    public function without_the_cookie_it_comes_out_as_the_exception_of_the_use_case(): void
    {
        $session = $this->storeSession();

        $error = $this->failureOf($this->request());

        self::assertInstanceOf(InvalidTokenException::class, $error);
        self::assertNotNull($this->sessions->findByTokenValue($session->tokenValue()), 'la sesión guardada no se toca');
        self::assertSame(1, $this->sessions->count());
    }

    /**
     * La petición de renovar no lleva cuerpo: la identidad viaja en la cookie.
     *
     * @param ?array<string, mixed> $body
     */
    private function request(?array $body = null): Request
    {
        return Request::reconstitute('POST', '/auth/refresh', $body, null, self::NEW_IP, null, self::NEW_USER_AGENT);
    }

    private function controller(Request $request): RefreshController
    {
        $refresh = new Refresh($this->sessions, new FakeTokenGenerator(), new TransactionManagerSpy(), $this->cookies);

        return new RefreshController($refresh, $request);
    }

    /**
     * Ejecuta el controller y devuelve el sobre JSON que envió (Response::send() lo escribe con echo).
     *
     * @return array<mixed>
     */
    private function responseTo(Request $request): array
    {
        ob_start();
        try {
            $this->controller($request)->execute();
            $sent = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $envelope = json_decode($sent, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($envelope);

        return $envelope;
    }

    /** La excepción con la que falla el controller, que además no debe haber respondido nada antes de fallar. */
    private function failureOf(Request $request): \Throwable
    {
        ob_start();
        try {
            $this->controller($request)->execute();
        } catch (\Throwable $e) {
            self::assertSame('', ob_get_contents(), 'un controller que falla no responde: la respuesta la arma el handler');

            return $e;
        } finally {
            ob_end_clean();
        }

        self::fail('Se esperaba que el controller fallara');
    }

    /** Una sesión viva del usuario, abierta antes desde otro navegador y otra ip. */
    private function storeSession(): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString(self::USER_ID), self::OLD_USER_AGENT, self::OLD_IP);
        $this->sessions->save($session);

        return $session;
    }

    private function browserSendsSession(RefreshToken $session): void
    {
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());
    }
}
