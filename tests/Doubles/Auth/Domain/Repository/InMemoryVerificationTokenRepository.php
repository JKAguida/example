<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Repository;

use App\Auth\Domain\Entity\VerificationToken;
use App\Auth\Domain\Repository\VerificationTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenType;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\UserId;
use DateTimeImmutable;
use LogicException;

/**
 * Fake: un repositorio de tokens de verificación que funciona de verdad, pero en memoria.
 * Guarda y devuelve copias rehechas con reconstitute(): ver InMemoryUserRepository.
 *
 * Un token no cambia después de creado, así que save() solo crea. Guardar dos veces el mismo id falla,
 * como en la tabla real (clave primaria): es un error de quien llama. Que el fake y el adaptador de MySQL
 * coinciden lo comprueba VerificationTokenRepositoryContractTestCase. Lo que no hace cumplir es la clave
 * foránea: aquí se puede guardar un token de un usuario que no existe.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryVerificationTokenRepository implements VerificationTokenRepositoryInterface
{
    /** @var array<string, VerificationToken> por tokenId */
    private array $tokens = [];

    public function save(VerificationToken $data): void
    {
        if (isset($this->tokens[$data->tokenId()->value()])) {
            throw new LogicException('Ese token ya está guardado: la tabla real rechaza el id repetido.');
        }
        $this->tokens[$data->tokenId()->value()] = self::copy($data);
    }

    public function findByTokenValue(TokenValue $value): ?VerificationToken
    {
        foreach ($this->tokens as $stored) {
            if ($stored->tokenValue()->value() === $value->value()) {
                return self::copy($stored);
            }
        }

        return null;
    }

    public function findByTokenTypeAndUserId(TokenType $tokenType, UserId $userId): ?VerificationToken
    {
        foreach ($this->tokens as $stored) {
            if ($stored->tokenType() === $tokenType && $stored->userId()->equals($userId)) {
                return self::copy($stored);
            }
        }

        return null;
    }

    public function delete(TokenId $id): void
    {
        unset($this->tokens[$id->value()]);
    }

    public function deleteAllByTokenType(UserId $userId, TokenType $tokenType): void
    {
        $this->tokens = array_filter(
            $this->tokens,
            fn(VerificationToken $stored) => !($stored->tokenType() === $tokenType && $stored->userId()->equals($userId)),
        );
    }

    public function deleteAllExpired(DateTimeImmutable $now): int
    {
        $before = count($this->tokens);
        $this->tokens = array_filter(
            $this->tokens,
            fn(VerificationToken $stored) => $stored->tokenExpiration()->value() >= $now,
        );

        return $before - count($this->tokens);
    }

    private static function copy(VerificationToken $token): VerificationToken
    {
        return VerificationToken::reconstitute(
            $token->tokenId(),
            $token->tokenValue(),
            $token->tokenExpiration(),
            $token->tokenType(),
            $token->userId(),
        );
    }
}
