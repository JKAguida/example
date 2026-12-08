<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\Entity;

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

/**
 * La sesión del usuario: viaja en una cookie httpOnly y con ella se piden access tokens nuevos. Guarda el
 * navegador (userAgent) y la ip desde donde se abrió. Caduca a los 7 días.
 *
 * Sirve para renovar una sola vez: al usarla queda marcada con la fecha (rotatedAt) y la sustituye otra
 * nueva. La marca es lo que permite reconocer después un refresh token que se presenta por segunda vez.
 */
#[CoversClass(RefreshToken::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(RefreshTokenExpiration::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class RefreshTokenTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) Firefox/140.0';
    private const IP = '203.0.113.7';

    #[Test]
    public function a_new_session_belongs_to_the_user_browser_and_ip_it_was_opened_from(): void
    {
        $token = RefreshToken::generate(UserId::fromString(self::USER_ID), self::USER_AGENT, self::IP);

        self::assertSame(self::USER_ID, $token->userId()->value());
        self::assertSame(self::USER_AGENT, $token->userAgent());
        self::assertSame(self::IP, $token->ip());
    }

    #[Test]
    public function a_new_session_lasts_7_days(): void
    {
        $before = new DateTimeImmutable();
        $token = RefreshToken::generate(UserId::fromString(self::USER_ID), self::USER_AGENT, self::IP);
        $after = new DateTimeImmutable();

        self::assertGreaterThanOrEqual($before->modify('+7 days'), $token->refreshTokenExpiration()->value());
        self::assertLessThanOrEqual($after->modify('+7 days'), $token->refreshTokenExpiration()->value());
        self::assertFalse($token->isExpired());
    }

    /** Cada login y cada refresh crean una sesión con su propio secreto: la rotación depende de esto. */
    #[Test]
    public function each_new_session_has_its_own_value_and_id(): void
    {
        $userId = UserId::fromString(self::USER_ID);
        $first = RefreshToken::generate($userId, self::USER_AGENT, self::IP);
        $second = RefreshToken::generate($userId, self::USER_AGENT, self::IP);

        self::assertNotSame($first->tokenValue()->value(), $second->tokenValue()->value());
        self::assertFalse($first->tokenId()->equals($second->tokenId()));
    }

    #[Test]
    public function a_new_session_has_not_been_used_to_renew_yet(): void
    {
        $token = RefreshToken::generate(UserId::fromString(self::USER_ID), self::USER_AGENT, self::IP);

        self::assertFalse($token->wasRotated());
        self::assertNull($token->rotatedAt());
    }

    #[Test]
    public function marking_a_session_as_rotated_records_when_it_was_used(): void
    {
        $token = RefreshToken::generate(UserId::fromString(self::USER_ID), self::USER_AGENT, self::IP);

        $before = new DateTimeImmutable();
        $token->markAsRotated();
        $after = new DateTimeImmutable();

        self::assertTrue($token->wasRotated());
        self::assertGreaterThanOrEqual($before, $token->rotatedAt());
        self::assertLessThanOrEqual($after, $token->rotatedAt());
    }

    /** La marca dice cuándo se usó: una segunda marca no mueve esa fecha. */
    #[Test]
    public function marking_a_session_twice_keeps_the_date_of_the_first_use(): void
    {
        $token = self::storedSession('+1 minute', rotatedAt: '2026-12-07 09:00:00');

        $token->markAsRotated();

        self::assertSame('2026-12-07 09:00:00', $token->rotatedAt()?->format('Y-m-d H:i:s'));
    }

    /** Marcarla no le cambia nada más: sigue siendo la misma sesión, del mismo usuario y con su caducidad. */
    #[Test]
    public function marking_a_session_as_rotated_changes_nothing_else(): void
    {
        $token = RefreshToken::generate(UserId::fromString(self::USER_ID), self::USER_AGENT, self::IP);
        $tokenId = $token->tokenId()->value();
        $tokenValue = $token->tokenValue()->value();
        $expiration = $token->refreshTokenExpiration()->value();

        $token->markAsRotated();

        self::assertSame($tokenId, $token->tokenId()->value());
        self::assertSame($tokenValue, $token->tokenValue()->value());
        self::assertSame($expiration, $token->refreshTokenExpiration()->value());
        self::assertSame(self::USER_ID, $token->userId()->value());
        self::assertSame(self::USER_AGENT, $token->userAgent());
        self::assertSame(self::IP, $token->ip());
        self::assertFalse($token->isExpired());
    }

    #[Test]
    public function reconstitute_keeps_what_was_stored(): void
    {
        $tokenId = TokenId::generate();
        $tokenValue = TokenValue::generate();

        $token = RefreshToken::reconstitute(
            $tokenId,
            $tokenValue,
            RefreshTokenExpiration::fromString('2026-12-14 10:30:00'),
            UserId::fromString(self::USER_ID),
            self::USER_AGENT,
            self::IP,
        );

        self::assertTrue($token->tokenId()->equals($tokenId));
        self::assertSame($tokenValue->value(), $token->tokenValue()->value());
        self::assertSame('2026-12-14 10:30:00', $token->refreshTokenExpiration()->value()->format('Y-m-d H:i:s'));
        self::assertSame(self::USER_ID, $token->userId()->value());
        self::assertSame(self::USER_AGENT, $token->userAgent());
        self::assertSame(self::IP, $token->ip());
    }

    /** Sin fecha de uso (el séptimo dato, opcional) la sesión guardada es una que todavía no se usó. */
    #[Test]
    public function reconstitute_without_a_rotation_date_is_a_session_not_used_yet(): void
    {
        $token = self::storedSession('+1 minute');

        self::assertFalse($token->wasRotated());
        self::assertNull($token->rotatedAt());
    }

    #[Test]
    public function reconstitute_keeps_the_date_the_session_was_used(): void
    {
        $token = self::storedSession('+1 minute', rotatedAt: '2026-12-07 09:00:00');

        self::assertTrue($token->wasRotated());
        self::assertSame('2026-12-07 09:00:00', $token->rotatedAt()?->format('Y-m-d H:i:s'));
    }

    /** Usada y caducada son cosas distintas: una sesión ya usada puede no haber caducado todavía. */
    #[Test]
    public function a_rotated_session_is_not_expired_before_its_expiration(): void
    {
        $token = self::storedSession('+1 minute', rotatedAt: '2026-12-07 09:00:00');

        self::assertFalse($token->isExpired());
    }

    #[Test]
    public function a_stored_session_past_its_expiration_is_expired(): void
    {
        self::assertTrue(self::storedSession('-1 minute')->isExpired());
    }

    #[Test]
    public function a_stored_session_before_its_expiration_is_not_expired(): void
    {
        self::assertFalse(self::storedSession('+1 minute')->isExpired());
    }

    /**
     * Una sesión como la devuelve el repositorio, con la caducidad relativa a ahora en el formato de MySQL.
     * Sin $rotatedAt se llama con los seis datos de siempre, como quien no sabe nada de la rotación.
     */
    private static function storedSession(string $expiresRelativeToNow, ?string $rotatedAt = null): RefreshToken
    {
        $expiration = RefreshTokenExpiration::fromString(
            (new DateTimeImmutable($expiresRelativeToNow))->format('Y-m-d H:i:s'),
        );
        $userId = UserId::fromString(self::USER_ID);

        if ($rotatedAt === null) {
            return RefreshToken::reconstitute(
                TokenId::generate(),
                TokenValue::generate(),
                $expiration,
                $userId,
                self::USER_AGENT,
                self::IP,
            );
        }

        return RefreshToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            $expiration,
            $userId,
            self::USER_AGENT,
            self::IP,
            new DateTimeImmutable($rotatedAt),
        );
    }
}
