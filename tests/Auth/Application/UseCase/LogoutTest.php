<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\UseCase\Logout;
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
 * Cerrar la sesión de este navegador. La identidad sale de la cookie, nunca de un id que mande el cliente.
 * Es idempotente: sin cookie, o con una sesión que ya no existe, no falla; simplemente no queda sesión.
 */
#[CoversClass(Logout::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class LogoutTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const COOKIE = 'refreshTokenJKApp';

    private InMemoryRefreshTokenRepository $sessions;
    private CookieManagerSpy $cookies;

    protected function setUp(): void
    {
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->cookies = new CookieManagerSpy();
    }

    #[Test]
    public function it_closes_the_session_of_this_browser_and_removes_its_cookie(): void
    {
        $session = $this->storeSession();
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());

        $this->logout();

        self::assertNull($this->sessions->findByTokenValue($session->tokenValue()));
        self::assertNull($this->cookies->get(self::COOKIE));
    }

    /** Cerrar sesión en un navegador no cierra las demás sesiones del mismo usuario (para eso está LogoutAll). */
    #[Test]
    public function it_leaves_the_other_sessions_of_the_user_open(): void
    {
        $here = $this->storeSession();
        $otherDevice = $this->storeSession();
        $this->cookies->browserSends(self::COOKIE, $here->tokenValue()->value());

        $this->logout();

        self::assertNotNull($this->sessions->findByTokenValue($otherDevice->tokenValue()));
    }

    #[Test]
    public function without_a_cookie_it_does_nothing_and_does_not_fail(): void
    {
        $this->storeSession();

        $this->logout();

        self::assertSame(1, $this->sessions->count());
    }

    /** Una cookie de una sesión que ya no existe se borra igual, para que el navegador no la siga mandando. */
    #[Test]
    public function a_cookie_of_a_session_that_no_longer_exists_is_removed_without_failing(): void
    {
        $this->cookies->browserSends(self::COOKIE, str_repeat('0a', 32));

        $this->logout();

        self::assertNull($this->cookies->get(self::COOKIE));
    }

    /**
     * La cookie es de una sesión que ya se usó para renovar: sigue guardada, marcada como usada. Logout hace
     * con ella lo de siempre, la borra y borra la cookie. No lo trata como una reutilización: las demás
     * sesiones del usuario, también la que salió de esa renovación, siguen abiertas (eso lo hacen Refresh
     * y LogoutAll).
     */
    #[Test]
    public function a_cookie_that_was_already_used_to_renew_only_removes_that_stale_session(): void
    {
        $used = $this->storeUsedSession();
        $renewed = $this->storeSession();
        $this->cookies->browserSends(self::COOKIE, $used->tokenValue()->value());

        $this->logout();

        self::assertNull($this->sessions->findByTokenValue($used->tokenValue()));
        self::assertNull($this->cookies->get(self::COOKIE));
        self::assertNotNull($this->sessions->findByTokenValue($renewed->tokenValue()));
        self::assertSame(1, $this->sessions->count());
    }

    #[Test]
    public function logging_out_twice_does_not_fail(): void
    {
        $session = $this->storeSession();
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());

        $this->logout();
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());
        $this->logout();

        self::assertSame(0, $this->sessions->count());
        self::assertNull($this->cookies->get(self::COOKIE));
    }

    private function logout(): void
    {
        (new Logout($this->sessions, $this->cookies))->logout();
    }

    private function storeSession(): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString(self::USER_ID), 'Firefox', '203.0.113.7');
        $this->sessions->save($session);

        return $session;
    }

    /** Una sesión que ya se usó para renovar: Refresh la deja guardada con la marca. */
    private function storeUsedSession(): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString(self::USER_ID), 'Firefox', '203.0.113.7');
        $session->markAsRotated();
        $this->sessions->save($session);

        return $session;
    }
}
