<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Repository;

use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use DateTimeImmutable;
use LogicException;

/**
 * Fake: un repositorio de sesiones (refresh tokens) que funciona de verdad, pero en memoria.
 * Guarda y devuelve copias rehechas con reconstitute(), incluida la marca de uso: ver InMemoryUserRepository.
 *
 * Como el adaptador de MySQL, guarda también las sesiones ya usadas para renovar (marcadas con rotatedAt),
 * y de una sesión que ya tenía guardada solo actualiza esa marca.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryRefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    /** @var array<string, RefreshToken> por tokenId */
    private array $tokens = [];

    public function save(RefreshToken $refreshToken): void
    {
        if (isset($this->tokens[$refreshToken->tokenId()->value()])) {
            throw new LogicException('Esa sesión ya está guardada: la tabla real rechaza el id repetido.');
        }

        $this->tokens[$refreshToken->tokenId()->value()] = self::copy($refreshToken, $refreshToken->rotatedAt());
    }

    public function markAsRotated(TokenId $tokenId, DateTimeImmutable $at): bool
    {
        $stored = $this->tokens[$tokenId->value()] ?? null;
        if ($stored === null || $stored->wasRotated()) {
            return false;
        }
        $this->tokens[$tokenId->value()] = self::copy($stored, $at);

        return true;
    }

    public function findByTokenValue(TokenValue $tokenValue): ?RefreshToken
    {
        foreach ($this->tokens as $stored) {
            if ($stored->tokenValue()->value() === $tokenValue->value()) {
                return self::copy($stored, $stored->rotatedAt());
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

    public function deleteAllExpired(DateTimeImmutable $now): int
    {
        $before = count($this->tokens);
        $this->tokens = array_filter(
            $this->tokens,
            fn(RefreshToken $stored) => $stored->refreshTokenExpiration()->value() >= $now,
        );

        return $before - count($this->tokens);
    }

    public function deleteExpired(UserId $userId, DateTimeImmutable $now): void
    {
        $this->tokens = array_filter(
            $this->tokens,
            fn(RefreshToken $stored) => !$stored->userId()->equals($userId)
                || $stored->refreshTokenExpiration()->value() >= $now,
        );
    }

    /**
     * Solo para los tests: el puerto no tiene forma de listar, y a veces hay que saber que no quedó ninguna.
     * Cuenta todo lo guardado, como un COUNT(*) de la tabla: también las sesiones ya usadas para renovar.
     */
    public function count(): int
    {
        return count($this->tokens);
    }

    /** Solo para los tests: las sesiones con las que todavía se puede renovar (ni usadas ni caducadas). */
    public function liveCount(): int
    {
        return count(array_filter(
            $this->tokens,
            fn(RefreshToken $stored) => !$stored->wasRotated() && !$stored->isExpired(),
        ));
    }

    private static function copy(RefreshToken $token, ?DateTimeImmutable $rotatedAt): RefreshToken
    {
        return RefreshToken::reconstitute(
            $token->tokenId(),
            $token->tokenValue(),
            $token->refreshTokenExpiration(),
            $token->userId(),
            $token->userAgent(),
            $token->ip(),
            $rotatedAt,
        );
    }
}
