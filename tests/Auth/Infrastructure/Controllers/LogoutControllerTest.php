<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\UseCase\Logout;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Infrastructure\Controllers\LogoutController;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Http\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Shared\Application\Port\CookieManagerSpy;

/**
 * `POST /auth/logout`. El controller no lee nada de la petición (ni la recibe): la sesión que se cierra es
 * la de la cookie, y eso lo resuelve el caso de uso. Él solo lo invoca y responde. No atrapa nada: si el
 * caso de uso falla, la excepción sube tal cual y la respuesta de error la arma HandlerExceptions.
 *
 * El caso de uso es el real, montado sobre los dobles en memoria.
 */
#[CoversClass(LogoutController::class)]
#[UsesClass(Logout::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(Response::class)]
final class LogoutControllerTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const COOKIE = 'refreshTokenJKApp';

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
    public function it_answers_200_and_the_session_of_this_browser_is_closed(): void
    {
        $session = $this->storeSession();
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());

        $envelope = $this->response();

        self::assertSame(200, http_response_code());
        self::assertSame('success', $envelope['status']);
        self::assertNull($envelope['code']);
        self::assertSame('Sesión cerrada.', $envelope['msg']);
        self::assertNull($envelope['data']);
        self::assertNull($envelope['metadata']);
        self::assertNull($this->sessions->findByTokenValue($session->tokenValue()));
        self::assertNull($this->cookies->get(self::COOKIE));
    }

    /** Es idempotente: sin cookie no hay nada que cerrar, y la respuesta es la misma que al cerrar una sesión. */
    #[Test]
    public function without_a_session_it_answers_exactly_the_same(): void
    {
        $session = $this->storeSession();
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());
        $closingASession = $this->response();

        $withNothingToClose = $this->response();

        self::assertSame(200, http_response_code());
        self::assertSame($closingASession, $withNothingToClose);
    }

    /** Sin try/catch en el controller: lo que lance el caso de uso es lo que llega al handler (aquí, un 500). */
    #[Test]
    public function a_failure_of_the_use_case_comes_out_untouched(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function delete(TokenId $tokenId): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $session = $this->storeSession();
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());

        $error = $this->failure();

        self::assertInstanceOf(RuntimeException::class, $error);
        self::assertSame('la base no responde', $error->getMessage());
    }

    private function controller(): LogoutController
    {
        return new LogoutController(new Logout($this->sessions, $this->cookies));
    }

    /**
     * Ejecuta el controller y devuelve el sobre JSON que envió (Response::send() lo escribe con echo).
     *
     * @return array<mixed>
     */
    private function response(): array
    {
        ob_start();
        try {
            $this->controller()->execute();
            $sent = (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }

        $envelope = json_decode($sent, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($envelope);

        return $envelope;
    }

    /** La excepción con la que falla el controller, que además no debe haber respondido nada antes de fallar. */
    private function failure(): \Throwable
    {
        ob_start();
        try {
            $this->controller()->execute();
        } catch (\Throwable $e) {
            self::assertSame('', ob_get_contents(), 'un controller que falla no responde: la respuesta la arma el handler');

            return $e;
        } finally {
            ob_end_clean();
        }

        self::fail('Se esperaba que el controller fallara');
    }

    private function storeSession(): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString(self::USER_ID), 'Firefox', '203.0.113.7');
        $this->sessions->save($session);

        return $session;
    }
}
