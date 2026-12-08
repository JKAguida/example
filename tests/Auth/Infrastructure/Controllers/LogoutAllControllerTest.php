<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Controllers;

use App\Auth\Application\UseCase\LogoutAll;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Infrastructure\Controllers\LogoutAllController;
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
 * `POST /auth/logout-all-sessions`. El controller no lee nada de la petición (ni la recibe): de quién son
 * las sesiones que se cierran sale de la cookie, nunca de un id que mande el cliente, y eso lo resuelve el
 * caso de uso. Él solo lo invoca y responde. No atrapa nada: si el caso de uso falla, la excepción sube tal
 * cual y la respuesta de error la arma HandlerExceptions.
 *
 * El caso de uso es el real, montado sobre los dobles en memoria.
 */
#[CoversClass(LogoutAllController::class)]
#[UsesClass(LogoutAll::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(Response::class)]
final class LogoutAllControllerTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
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
    public function it_answers_200_and_every_session_of_the_user_of_the_cookie_is_closed(): void
    {
        $here = $this->storeSessionOf(self::ANA);
        $otherDevice = $this->storeSessionOf(self::ANA);
        $ofSomeoneElse = $this->storeSessionOf(self::BETO);
        $this->cookies->browserSends(self::COOKIE, $here->tokenValue()->value());

        $envelope = $this->response();

        self::assertSame(200, http_response_code());
        self::assertSame('success', $envelope['status']);
        self::assertNull($envelope['code']);
        self::assertSame('Todas las sesiones han sido cerradas', $envelope['msg']);
        self::assertNull($envelope['data']);
        self::assertNull($envelope['metadata']);
        self::assertNull($this->sessions->findByTokenValue($here->tokenValue()));
        self::assertNull($this->sessions->findByTokenValue($otherDevice->tokenValue()));
        self::assertNotNull($this->sessions->findByTokenValue($ofSomeoneElse->tokenValue()));
        self::assertNull($this->cookies->get(self::COOKIE));
    }

    /**
     * Es idempotente: sin cookie no se sabe de quién son las sesiones y no se cierra ninguna, pero la
     * respuesta es la misma que al cerrarlas (precio aceptado: ver CLAUDE.md, Decisiones → Autorización).
     */
    #[Test]
    public function without_a_session_it_answers_exactly_the_same(): void
    {
        $session = $this->storeSessionOf(self::ANA);
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());
        $closingTheSessions = $this->response();
        $ofSomeoneElse = $this->storeSessionOf(self::BETO);

        $withNothingToClose = $this->response();

        self::assertSame(200, http_response_code());
        self::assertSame($closingTheSessions, $withNothingToClose);
        self::assertNotNull($this->sessions->findByTokenValue($ofSomeoneElse->tokenValue()));
    }

    /** Sin try/catch en el controller: lo que lance el caso de uso es lo que llega al handler (aquí, un 500). */
    #[Test]
    public function a_failure_of_the_use_case_comes_out_untouched(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function deleteAll(UserId $userId): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $session = $this->storeSessionOf(self::ANA);
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());

        $error = $this->failure();

        self::assertInstanceOf(RuntimeException::class, $error);
        self::assertSame('la base no responde', $error->getMessage());
    }

    private function controller(): LogoutAllController
    {
        return new LogoutAllController(new LogoutAll($this->sessions, $this->cookies));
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

    private function storeSessionOf(string $userId): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString($userId), 'Firefox', '203.0.113.7');
        $this->sessions->save($session);

        return $session;
    }
}
