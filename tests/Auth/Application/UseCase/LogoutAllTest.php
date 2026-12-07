<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\UseCase\LogoutAll;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Shared\Domain\ValueObject\UUIDv7;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Shared\Application\Port\CookieManagerSpy;

/**
 * Cerrar todas las sesiones del usuario, en todos sus navegadores. El usuario sale de la sesión de la
 * cookie, nunca de un id que mande el cliente: así se cerró un IDOR, en el que cualquiera podía cerrar las
 * sesiones de otra persona mandando su id.
 *
 * Falta qué pasa sin cookie o con una sesión que ya no existe: hoy lanza TOKEN_INVALID, y CLAUDE.md dice que
 * es idempotente. Está pendiente de decidir (ver CLAUDE.md, Estado).
 */
#[CoversClass(LogoutAll::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class LogoutAllTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    private const COOKIE = 'refreshTokenJKApp';

    private InMemoryRefreshTokenRepository $sessions;
    private CookieManagerSpy $cookies;

    protected function setUp(): void
    {
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->cookies = new CookieManagerSpy();
    }

    #[Test]
    public function it_closes_every_session_of_the_user_and_removes_the_cookie(): void
    {
        $here = $this->storeSessionOf(self::ANA);
        $otherDevice = $this->storeSessionOf(self::ANA);
        $this->cookies->browserSends(self::COOKIE, $here->tokenValue()->value());

        $this->logoutAll();

        self::assertNull($this->sessions->findByTokenValue($here->tokenValue()));
        self::assertNull($this->sessions->findByTokenValue($otherDevice->tokenValue()));
        self::assertNull($this->cookies->get(self::COOKIE));
    }

    /** El IDOR que se cerró: las sesiones de otra persona no se tocan. */
    #[Test]
    public function it_does_not_touch_the_sessions_of_other_users(): void
    {
        $anasSession = $this->storeSessionOf(self::ANA);
        $betosSession = $this->storeSessionOf(self::BETO);
        $this->cookies->browserSends(self::COOKIE, $anasSession->tokenValue()->value());

        $this->logoutAll();

        self::assertNotNull($this->sessions->findByTokenValue($betosSession->tokenValue()));
        self::assertSame(1, $this->sessions->count());
    }

    private function logoutAll(): void
    {
        (new LogoutAll($this->sessions, $this->cookies))->logoutAll();
    }

    private function storeSessionOf(string $userId): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString($userId), 'Firefox', '203.0.113.7');
        $this->sessions->save($session);

        return $session;
    }
}
