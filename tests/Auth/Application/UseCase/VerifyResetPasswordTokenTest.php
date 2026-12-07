<?php

declare(strict_types=1);

namespace Tests\Auth\Application\UseCase;

use App\Auth\Application\UseCase\VerifyResetPasswordToken;
use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Exception\InvalidTokenException;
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
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;

/**
 * Comprobar el enlace del correo de recuperación antes de enseñar el formulario de contraseña nueva: el
 * token debe existir, ser de recuperación y no haber caducado. Solo mira: el token no se gasta aquí, porque
 * todavía tiene que servir para cambiar la contraseña (ResetPassword).
 *
 * "No existe" y "es de otro flujo" son excepciones distintas, pero el cliente ve lo mismo (TOKEN_INVALID):
 * eso lo decide el mapa de HandlerExceptions.
 */
#[CoversClass(VerifyResetPasswordToken::class)]
#[UsesClass(VerificationToken::class)]
#[UsesClass(TokenId::class)]
#[UsesClass(TokenValue::class)]
#[UsesClass(TokenExpiration::class)]
#[UsesClass(UserId::class)]
#[UsesClass(UUIDv7::class)]
final class VerifyResetPasswordTokenTest extends TestCase
{
    private const USER_ID = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    private InMemoryVerificationTokenRepository $tokens;

    protected function setUp(): void
    {
        $this->tokens = new InMemoryVerificationTokenRepository();
    }

    #[Test]
    public function a_live_recovery_token_is_accepted_and_is_not_used_up(): void
    {
        $token = $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        $this->verify($token->tokenValue()->value());

        self::assertNotNull(
            $this->tokens->findByTokenValue($token->tokenValue()),
            'el token debe seguir sirviendo para cambiar la contraseña',
        );
    }

    #[Test]
    public function a_token_that_does_not_exist_is_rejected(): void
    {
        $this->storeToken(TokenType::PasswordRecovery, '+10 minutes');

        $this->verifyExpecting(InvalidTokenException::class, str_repeat('0a', 32));
    }

    /** El enlace de confirmar la cuenta no sirve para cambiar la contraseña. */
    #[Test]
    public function a_token_of_another_flow_is_rejected(): void
    {
        $token = $this->storeToken(TokenType::EmailConfirmation, '+10 minutes');

        $this->verifyExpecting(InvalidTokenTypeException::class, $token->tokenValue()->value());
    }

    #[Test]
    public function an_expired_recovery_token_is_rejected_as_expired(): void
    {
        $token = $this->storeToken(TokenType::PasswordRecovery, '-1 minute');

        $this->verifyExpecting(TokenExpiredException::class, $token->tokenValue()->value());
    }

    private function verify(string $tokenValue): void
    {
        (new VerifyResetPasswordToken($this->tokens))->verifyToken($tokenValue);
    }

    /** @param class-string<\Throwable> $expected */
    private function verifyExpecting(string $expected, string $tokenValue): void
    {
        try {
            $this->verify($tokenValue);
        } catch (\Throwable $e) {
            self::assertInstanceOf($expected, $e);

            return;
        }

        self::fail("Se esperaba $expected");
    }

    /** Un token guardado, con la caducidad relativa a ahora. */
    private function storeToken(TokenType $type, string $expiresRelativeToNow): VerificationToken
    {
        $token = VerificationToken::reconstitute(
            TokenId::generate(),
            TokenValue::generate(),
            TokenExpiration::fromString((new DateTimeImmutable($expiresRelativeToNow))->format('Y-m-d H:i:s')),
            $type,
            UserId::fromString(self::USER_ID),
        );
        $this->tokens->save($token);

        return $token;
    }
}
