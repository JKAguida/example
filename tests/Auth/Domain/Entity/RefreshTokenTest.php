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

    /** Una sesión como la devuelve el repositorio, con la caducidad relativa a ahora en el formato de MySQL. */
    private static function storedSession(string $expiresRelativeToNow): RefreshToken
    {
        return RefreshToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            RefreshTokenExpiration::fromString((new DateTimeImmutable($expiresRelativeToNow))->format('Y-m-d H:i:s')),
            UserId::fromString(self::USER_ID),
            self::USER_AGENT,
            self::IP,
        );
    }
}
