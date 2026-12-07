<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\LoginResponseDTO;
use App\Auth\Application\UseCase\Refresh;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\Exception\TokenExpiredException;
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
use Tests\Doubles\Auth\Application\Security\FakeTokenGenerator;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Shared\Application\Port\CookieManagerSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Renovar la sesión con la cookie del refresh token, sin pedir la contraseña. Hace rotación: la sesión
 * vieja se borra, se crea una nueva y la cookie pasa a llevar el secreto nuevo. Así un refresh token que
 * ya se usó (por ejemplo, uno robado) no vuelve a servir.
 */
#[CoversClass(Refresh::class)]
#[UsesClass(LoginResponseDTO::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class RefreshTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const COOKIE = 'refreshTokenJKApp';
    private const OLD_USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/139.0';
    private const OLD_IP = '203.0.113.7';
    private const NEW_USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';
    private const NEW_IP = '198.51.100.20';

    private InMemoryRefreshTokenRepository $sessions;
    private TransactionManagerSpy $transaction;
    private CookieManagerSpy $cookies;

    protected function setUp(): void
    {
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->cookies = new CookieManagerSpy();
    }

    #[Test]
    public function a_live_session_returns_a_new_access_token_for_its_user(): void
    {
        $this->browserSendsSession($this->storeSession('+3 days'));

        $response = $this->refresh();

        self::assertSame(FakeTokenGenerator::tokenFor(self::USER_ID), $response->accessToken());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** La sesión nueva es del mismo usuario pero lleva el navegador y la ip de esta petición. */
    #[Test]
    public function the_session_is_rotated_into_a_new_one_with_a_new_cookie(): void
    {
        $old = $this->storeSession('+3 days');
        $this->browserSendsSession($old);

        $before = time();
        $this->refresh();
        $after = time();

        self::assertNull($this->sessions->findByTokenValue($old->tokenValue()), 'la sesión vieja se borra');
        self::assertSame(1, $this->sessions->count());

        self::assertCount(1, $this->cookies->sets());
        $cookie = $this->cookies->sets()[0];
        self::assertSame(self::COOKIE, $cookie['key']);
        self::assertNotSame($old->tokenValue()->value(), $cookie['value']);
        self::assertTrue($cookie['options']['httpOnly']);
        self::assertTrue($cookie['options']['secure']);
        self::assertSame('Lax', $cookie['options']['sameSite']);
        self::assertGreaterThanOrEqual($before + 7 * 24 * 60 * 60, $cookie['options']['expires']);
        self::assertLessThanOrEqual($after + 7 * 24 * 60 * 60, $cookie['options']['expires']);

        $new = $this->sessions->findByTokenValue(TokenValue::fromString($cookie['value']));
        self::assertNotNull($new, 'la cookie lleva el secreto de la sesión nueva');
        self::assertSame(self::USER_ID, $new->userId()->value());
        self::assertSame(self::NEW_USER_AGENT, $new->userAgent());
        self::assertSame(self::NEW_IP, $new->ip());
    }

    /** Es el objetivo de la rotación: quien guardó la cookie vieja (o la robó) ya no puede renovar con ella. */
    #[Test]
    public function a_refresh_token_that_was_already_used_does_not_work_again(): void
    {
        $old = $this->storeSession('+3 days');
        $this->browserSendsSession($old);
        $this->refresh();

        $this->browserSendsSession($old);

        $this->refreshExpecting(InvalidTokenException::class);
    }

    #[Test]
    public function without_the_cookie_there_is_no_session_to_renew(): void
    {
        $this->storeSession('+3 days');

        $this->refreshExpecting(InvalidTokenException::class);

        $this->assertNothingWasTouched();
    }

    #[Test]
    public function a_cookie_with_an_unknown_token_is_rejected(): void
    {
        $this->storeSession('+3 days');
        $this->cookies->browserSends(self::COOKIE, str_repeat('0a', 32));

        $this->refreshExpecting(InvalidTokenException::class);

        $this->assertNothingWasTouched();
    }

    #[Test]
    public function an_expired_session_cannot_be_renewed(): void
    {
        $this->browserSendsSession($this->storeSession('-1 minute'));

        $this->refreshExpecting(TokenExpiredException::class);

        $this->assertNothingWasTouched();
    }

    /** Si la sesión nueva no se puede guardar, se pide rollback, el error sale y la cookie no cambia. */
    #[Test]
    public function if_the_new_session_cannot_be_saved_the_transaction_is_rolled_back(): void
    {
        $sessions = new class extends InMemoryRefreshTokenRepository {
            public bool $failSaves = false;

            public function save(RefreshToken $refreshToken): void
            {
                if ($this->failSaves) {
                    throw new RuntimeException('la base no responde');
                }
                parent::save($refreshToken);
            }
        };
        $this->sessions = $sessions;
        $this->browserSendsSession($this->storeSession('+3 days'));
        $sessions->failSaves = true;

        $error = $this->failureOfRefresh();

        self::assertSame('la base no responde', $error->getMessage());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->cookies->sets());
    }

    /**
     * Si la cookie nueva no se puede poner, la sesión nueva no le llegaría a nadie: se borra y el error
     * sale. La vieja ya se borró en la transacción, así que la persona tendrá que volver a iniciar sesión.
     */
    #[Test]
    public function if_the_new_cookie_cannot_be_set_the_new_session_is_deleted(): void
    {
        $this->cookies = new class extends CookieManagerSpy {
            public function set(string $key, string $value, array $options): void
            {
                throw new RuntimeException('las cabeceras ya se enviaron');
            }
        };
        $this->browserSendsSession($this->storeSession('+3 days'));

        $error = $this->failureOfRefresh();

        self::assertSame('las cabeceras ya se enviaron', $error->getMessage());
        self::assertSame(0, $this->sessions->count());
    }

    private function refresh(): LoginResponseDTO
    {
        $useCase = new Refresh($this->sessions, new FakeTokenGenerator(), $this->transaction, $this->cookies);

        return $useCase->refresh(self::NEW_USER_AGENT, self::NEW_IP);
    }

    private function failureOfRefresh(): \Throwable
    {
        try {
            $this->refresh();
        } catch (\Throwable $e) {
            return $e;
        }

        self::fail('Se esperaba que el refresh fallara');
    }

    /** @param class-string<\Throwable> $expected */
    private function refreshExpecting(string $expected): void
    {
        self::assertInstanceOf($expected, $this->failureOfRefresh());
    }

    private function assertNothingWasTouched(): void
    {
        self::assertSame(1, $this->sessions->count());
        self::assertSame([], $this->cookies->sets());
        self::assertSame([], $this->transaction->calls());
    }

    /** Una sesión guardada del usuario, abierta desde otro navegador, con la caducidad relativa a ahora. */
    private function storeSession(string $expiresRelativeToNow): RefreshToken
    {
        $session = RefreshToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            RefreshTokenExpiration::fromString((new DateTimeImmutable($expiresRelativeToNow))->format('Y-m-d H:i:s')),
            UserId::fromString(self::USER_ID),
            self::OLD_USER_AGENT,
            self::OLD_IP,
        );
        $this->sessions->save($session);

        return $session;
    }

    private function browserSendsSession(RefreshToken $session): void
    {
        $this->cookies->browserSends(self::COOKIE, $session->tokenValue()->value());
    }
}
