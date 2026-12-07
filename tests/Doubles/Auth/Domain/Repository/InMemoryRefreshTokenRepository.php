<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Repository;

use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;

/**
 * Fake: un repositorio de sesiones (refresh tokens) que funciona de verdad, pero en memoria.
 * Guarda y devuelve copias rehechas con reconstitute(): ver InMemoryUserRepository.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryRefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    /** @var array<string, RefreshToken> por tokenId */
    private array $tokens = [];

    public function save(RefreshToken $refreshToken): void
    {
        $this->tokens[$refreshToken->tokenId()->value()] = self::copy($refreshToken);
    }

    public function findByTokenValue(TokenValue $tokenValue): ?RefreshToken
    {
        foreach ($this->tokens as $stored) {
            if ($stored->tokenValue()->value() === $tokenValue->value()) {
                return self::copy($stored);
            }
        }

        return null;
    }

    public function delete(TokenId $tokenId): void
    {
        unset($this->tokens[$tokenId->value()]);
    }

    public function deleteAll(UserId $userId): void
    {
        $this->tokens = array_filter($this->tokens, fn(RefreshToken $stored) => !$stored->userId()->equals($userId));
    }

    /** Solo para los tests: el puerto no tiene forma de listar, y a veces hay que saber que no quedó ninguna. */
    public function count(): int
    {
        return count($this->tokens);
    }

    private static function copy(RefreshToken $token): RefreshToken
    {
        return RefreshToken::reconstitute(
            $token->tokenId(),
            $token->tokenValue(),
            $token->refreshTokenExpiration(),
            $token->userId(),
            $token->userAgent(),
            $token->ip(),
        );
    }
}
