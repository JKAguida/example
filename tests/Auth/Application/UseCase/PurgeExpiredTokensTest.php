<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\DTO\PurgeExpiredTokensResponseDTO;
use App\Auth\Application\UseCase\PurgeExpiredTokens;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;
use Tests\Doubles\Shared\Application\Port\InMemoryAttemptLimiter;

/**
 * La limpieza periódica (`php bin/cli.php purge-expired-tokens`, pensada para un cron). Las sesiones y los
 * tokens de verificación caducados solo se borraban cuando el mismo usuario renovaba o pedía otro token: los
 * de quien no vuelve se quedaban para siempre. Este caso de uso borra los caducados de todos los usuarios,
 * y los contadores de intentos cuya ventana ya pasó, y dice cuántos de cada clase.
 */
#[CoversClass(PurgeExpiredTokens::class)]
#[CoversClass(PurgeExpiredTokensResponseDTO::class)]
#[UsesClass(AttemptLimit::class)]
#[UsesClass(RefreshToken::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class PurgeExpiredTokensTest extends TestCase
{
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    private InMemoryRefreshTokenRepository $sessions;
    private InMemoryVerificationTokenRepository $verificationTokens;
    private InMemoryAttemptLimiter $attemptLimiter;

    protected function setUp(): void
    {
        $this->sessions = new InMemoryRefreshTokenRepository();
        $this->verificationTokens = new InMemoryVerificationTokenRepository();
        $this->attemptLimiter = new InMemoryAttemptLimiter();
    }

    #[Test]
    public function it_deletes_the_expired_tokens_of_every_user_and_keeps_the_live_ones(): void
    {
        $this->session(self::ANA, '-1 minute');
        $this->session(self::BETO, '-3 days');
        $live = $this->session(self::BETO, '+6 days');
        $this->verificationToken(self::ANA, TokenType::EmailConfirmation, '-1 minute');
        $liveToken = $this->verificationToken(self::BETO, TokenType::PasswordRecovery, '+20 minutes');

        $result = $this->useCase()->execute();

        self::assertSame(2, $result->sessions());
        self::assertSame(1, $result->verificationTokens());
        self::assertSame(1, $this->sessions->count());
        self::assertNotNull($this->sessions->findByTokenValue($live->tokenValue()));
        self::assertNotNull($this->verificationTokens->findByTokenValue($liveToken->tokenValue()));
        self::assertNull($this->verificationTokens->findByTokenTypeAndUserId(TokenType::EmailConfirmation, UserId::fromString(self::ANA)));
    }

    /** Una sesión ya usada pero sin caducar se queda: es la que delata una reutilización (ver Refresh). */
    #[Test]
    public function a_used_session_that_has_not_expired_is_kept(): void
    {
        $used = $this->session(self::ANA, '+6 days');
        $this->sessions->markAsRotated($used->tokenId(), new DateTimeImmutable());

        $result = $this->useCase()->execute();

        self::assertSame(0, $result->sessions());
        self::assertNotNull($this->sessions->findByTokenValue($used->tokenValue()));
    }

    /** Borrar un contador vivo daría intentos de más a quien está bloqueado. */
    #[Test]
    public function it_deletes_the_expired_attempt_counters_and_keeps_the_live_ones(): void
    {
        $expired = [$this->limit('198.51.100.1'), $this->limit('198.51.100.2'), $this->limit('198.51.100.3')];
        $this->attemptLimiter->hit(...$expired);
        $this->attemptLimiter->expireAll();
        $live = $this->limit('203.0.113.7');
        $this->attemptLimiter->hit($live);
        $this->attemptLimiter->hit($live);

        $result = $this->useCase()->execute();

        self::assertSame(3, $result->attemptCounters());
        foreach ($expired as $limit) {
            self::assertSame(0, $this->attemptLimiter->attemptsOf($limit));
        }
        self::assertSame(2, $this->attemptLimiter->attemptsOf($live));
    }

    /** Tres cantidades distintas: si dos se intercambiaran, el comando anunciaría una por otra. */
    #[Test]
    public function it_tells_how_many_of_each_kind_it_deleted(): void
    {
        $this->session(self::ANA, '-1 minute');
        $this->session(self::BETO, '-3 days');
        $this->verificationToken(self::ANA, TokenType::EmailConfirmation, '-1 minute');
        $this->attemptLimiter->hit($this->limit('198.51.100.1'), $this->limit('198.51.100.2'), $this->limit('198.51.100.3'));
        $this->attemptLimiter->expireAll();

        $result = $this->useCase()->execute();

        self::assertSame(2, $result->sessions());
        self::assertSame(1, $result->verificationTokens());
        self::assertSame(3, $result->attemptCounters());
    }

    #[Test]
    public function with_nothing_expired_it_deletes_nothing(): void
    {
        $this->session(self::ANA, '+1 minute');
        $this->verificationToken(self::ANA, TokenType::EmailConfirmation, '+1 minute');
        $limit = $this->limit('203.0.113.7');
        $this->attemptLimiter->hit($limit);

        $result = $this->useCase()->execute();

        self::assertSame(0, $result->sessions());
        self::assertSame(0, $result->verificationTokens());
        self::assertSame(0, $result->attemptCounters());
        self::assertSame(1, $this->sessions->count());
        self::assertSame(1, $this->attemptLimiter->attemptsOf($limit));
    }

    private function useCase(): PurgeExpiredTokens
    {
        return new PurgeExpiredTokens($this->sessions, $this->verificationTokens, $this->attemptLimiter);
    }

    /** Ventana de un minuto: un contador vivo lo está por poco, y un "ahora" adelantado lo borraría. */
    private function limit(string $ip): AttemptLimit
    {
        return new AttemptLimit('login: ip', $ip, 5, 60);
    }

    private function session(string $userId, string $expiresIn): RefreshToken
    {
        $session = RefreshToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            RefreshTokenExpiration::fromString((new DateTimeImmutable($expiresIn))->format('Y-m-d H:i:s')),
            UserId::fromString($userId),
            'Firefox',
            '203.0.113.7',
        );
        $this->sessions->save($session);

        return $session;
    }

    private function verificationToken(string $userId, TokenType $type, string $expiresIn): VerificationToken
    {
        $token = VerificationToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            TokenExpiration::fromString((new DateTimeImmutable($expiresIn))->format('Y-m-d H:i:s')),
            $type,
            UserId::fromString($userId),
        );
        $this->verificationTokens->save($token);

        return $token;
    }
}
