<?php

declare(strict_types=1);

namespace Tests\Auth\Domain\Entity;

use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Exception\InvalidTokenTypeException;
use App\Auth\Domain\Exception\TokenExpiredException;
use App\Auth\Domain\ValueObject\TokenExpiration;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Token de un solo flujo (confirmar cuenta o recuperar contraseña). La entidad hace cumplir su invariante en
 * ensureTokenValid(): primero el tipo y después la caducidad. El orden importa: TOKEN_EXPIRED revela que el
 * token existe (fuga aceptada a propósito), y solo debe revelarse si el token era del flujo correcto.
 */
#[CoversClass(VerificationToken::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class VerificationTokenTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    #[Test]
    #[DataProvider('tokenTypes')]
    public function a_new_token_belongs_to_the_flow_and_user_it_was_created_for(TokenType $type): void
    {
        $token = VerificationToken::create($type, UserId::fromString(self::USER_ID));

        self::assertSame($type, $token->tokenType());
        self::assertSame(self::USER_ID, $token->userId()->value());
    }

    /** @return array<string, array{TokenType}> */
    public static function tokenTypes(): array
    {
        return [
            'confirmar cuenta'      => [TokenType::EmailConfirmation],
            'recuperar contraseña'  => [TokenType::PasswordRecovery],
        ];
    }

    #[Test]
    public function a_new_token_is_valid_for_its_own_flow(): void
    {
        $this->expectNotToPerformAssertions();

        VerificationToken::create(TokenType::EmailConfirmation, UserId::fromString(self::USER_ID))
            ->ensureTokenValid(TokenType::EmailConfirmation);
    }

    /** Cada token lleva su propio secreto: dos tokens del mismo usuario y flujo no comparten valor ni id. */
    #[Test]
    public function each_new_token_has_its_own_value_and_id(): void
    {
        $userId = UserId::fromString(self::USER_ID);
        $first = VerificationToken::create(TokenType::PasswordRecovery, $userId);
        $second = VerificationToken::create(TokenType::PasswordRecovery, $userId);

        self::assertNotSame($first->tokenValue()->value(), $second->tokenValue()->value());
        self::assertFalse($first->tokenId()->equals($second->tokenId()));
    }

    #[Test]
    public function reconstitute_keeps_what_was_stored(): void
    {
        $tokenId = TokenId::generate();
        $tokenValue = TokenValue::generate();
        $expiration = TokenExpiration::fromString('2026-12-07 10:30:00');

        $token = VerificationToken::reconstitute($tokenId, $tokenValue, $expiration, TokenType::PasswordRecovery, UserId::fromString(self::USER_ID));

        self::assertTrue($token->tokenId()->equals($tokenId));
        self::assertSame($tokenValue->value(), $token->tokenValue()->value());
        self::assertSame('2026-12-07 10:30:00', $token->tokenExpiration()->value()->format('Y-m-d H:i:s'));
        self::assertSame(TokenType::PasswordRecovery, $token->tokenType());
        self::assertSame(self::USER_ID, $token->userId()->value());
    }

    #[Test]
    #[DataProvider('tokensUsedInTheWrongFlow')]
    public function a_token_used_in_the_wrong_flow_is_rejected(TokenType $stored, TokenType $expected): void
    {
        $this->expectException(InvalidTokenTypeException::class);

        self::storedToken($stored, '+10 minutes')->ensureTokenValid($expected);
    }

    /** @return array<string, array{TokenType, TokenType}> */
    public static function tokensUsedInTheWrongFlow(): array
    {
        return [
            'de confirmar cuenta, usado para recuperar contraseña' => [TokenType::EmailConfirmation, TokenType::PasswordRecovery],
            'de recuperar contraseña, usado para confirmar cuenta' => [TokenType::PasswordRecovery, TokenType::EmailConfirmation],
        ];
    }

    #[Test]
    public function an_expired_token_of_the_right_flow_is_rejected_as_expired(): void
    {
        $this->expectException(TokenExpiredException::class);

        self::storedToken(TokenType::PasswordRecovery, '-1 minute')->ensureTokenValid(TokenType::PasswordRecovery);
    }

    /**
     * El caso que fija el orden. Un token caducado y además del flujo equivocado debe salir como tipo
     * incorrecto (401 TOKEN_INVALID, el mismo que un token que no existe) y no como caducado: decir
     * "caducado" confirmaría a quien lo prueba que ese token existe.
     */
    #[Test]
    public function an_expired_token_of_the_wrong_flow_is_rejected_for_its_flow_not_for_its_expiration(): void
    {
        $this->expectException(InvalidTokenTypeException::class);

        self::storedToken(TokenType::EmailConfirmation, '-1 minute')->ensureTokenValid(TokenType::PasswordRecovery);
    }

    #[Test]
    public function a_stored_token_of_the_right_flow_that_has_not_expired_is_valid(): void
    {
        $this->expectNotToPerformAssertions();

        self::storedToken(TokenType::PasswordRecovery, '+1 minute')->ensureTokenValid(TokenType::PasswordRecovery);
    }

    /** Un token como lo devuelve el repositorio, con la caducidad relativa a ahora en el formato de MySQL. */
    private static function storedToken(TokenType $type, string $expiresRelativeToNow): VerificationToken
    {
        return VerificationToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            TokenExpiration::fromString((new DateTimeImmutable($expiresRelativeToNow))->format('Y-m-d H:i:s')),
            $type,
            UserId::fromString(self::USER_ID),
        );
    }
}
