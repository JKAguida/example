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
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Shared\Application\Port\CookieManagerSpy;

/**
 * Cerrar todas las sesiones del usuario, en todos sus navegadores. El usuario sale de la sesión de la
 * cookie, nunca de un id que mande el cliente: así se cerró un IDOR, en el que cualquiera podía cerrar las
 * sesiones de otra persona mandando su id.
 *
 * Es idempotente, igual que Logout: sin cookie, o con una sesión que ya no existe, no falla. En esos casos
 * no se sabe de quién son las sesiones, así que no cierra ninguna.
 *
 * Una sesión que ya se usó para renovar sigue guardada (marcada), así que su cookie todavía dice de quién es
 * y sirve para cerrarlas todas.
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

    #[Test]
    public function without_a_cookie_it_does_nothing_and_does_not_fail(): void
    {
        $this->storeSessionOf(self::ANA);

        $this->logoutAll();

        self::assertSame(1, $this->sessions->count());
    }

    /**
     * La cookie se borra para que el navegador no la siga mandando. Sin la sesión no se sabe quién es el
     * usuario, así que las sesiones que haya guardadas se quedan como están.
     */
    #[Test]
    public function a_cookie_of_a_session_that_no_longer_exists_is_removed_without_closing_any_session(): void
    {
        $this->storeSessionOf(self::ANA);
        $this->cookies->browserSends(self::COOKIE, str_repeat('0a', 32));

        $this->logoutAll();

        self::assertNull($this->cookies->get(self::COOKIE));
        self::assertSame(1, $this->sessions->count());
    }

    /**
     * La cookie es de una sesión que ya se usó para renovar: por ejemplo, alguien robó el refresh token y
     * renovó antes que su dueño. La sesión sigue guardada, marcada, así que se sabe de quién es y el "cerrar
     * todas" del dueño saca también al ladrón. Cuando la rotación borraba la sesión vieja, aquí no se cerraba
     * ninguna.
     */
    #[Test]
    public function a_cookie_that_was_already_used_to_renew_still_closes_every_session_of_the_user(): void
    {
        $used = $this->storeUsedSessionOf(self::ANA);
        $renewedByTheThief = $this->storeSessionOf(self::ANA);
        $betosSession = $this->storeSessionOf(self::BETO);
        $this->cookies->browserSends(self::COOKIE, $used->tokenValue()->value());

        $this->logoutAll();

        self::assertNull($this->sessions->findByTokenValue($renewedByTheThief->tokenValue()));
        self::assertNull($this->sessions->findByTokenValue($used->tokenValue()));
        self::assertNotNull($this->sessions->findByTokenValue($betosSession->tokenValue()));
        self::assertSame(1, $this->sessions->count());
        self::assertNull($this->cookies->get(self::COOKIE));
    }

    #[Test]
    public function closing_all_sessions_twice_does_not_fail(): void
    {
        $session = $this->storeSessionOf(self::ANA);
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());

        $this->logoutAll();
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());
        $this->logoutAll();

        self::assertSame(0, $this->sessions->count());
        self::assertNull($this->cookies->get(self::COOKIE));
    }

    /**
     * La cookie se borra al final. Si cerrar las sesiones falla, se queda, y un segundo intento todavía sabe
     * de quién son. Borrada antes, ese segundo intento respondería "cerradas" sin haber cerrado ninguna.
     */
    #[Test]
    public function if_the_sessions_cannot_be_closed_the_cookie_stays_for_a_second_try(): void
    {
        $this->sessions = new class extends InMemoryRefreshTokenRepository {
            public function deleteAll(UserId $userId): void
            {
                throw new RuntimeException('la base no responde');
            }
        };
        $session = $this->storeSessionOf(self::ANA);
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());

        $error = $this->failureOfLogoutAll();

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame($session->tokenValue()->value(), $this->cookies->get(self::COOKIE));
    }

    private function logoutAll(): void
    {
        (new LogoutAll($this->sessions, $this->cookies))->logoutAll();
    }

    private function failureOfLogoutAll(): \Throwable
    {
        try {
            $this->logoutAll();
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que cerrar las sesiones fallara');
    }

    private function storeSessionOf(string $userId): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString($userId), 'Firefox', '203.0.113.7');
        $this->sessions->save($session);

        return $session;
    }

    /** Una sesión que ya se usó para renovar: Refresh la deja guardada con la marca. */
    private function storeUsedSessionOf(string $userId): RefreshToken
    {
        $session = RefreshToken::generate(UserId::fromString($userId), 'Firefox', '203.0.113.7');
        $this->sessions->save($session);
        $this->sessions->markAsRotated($session->tokenId(), new DateTimeImmutable());

        return $session;
    }
}
