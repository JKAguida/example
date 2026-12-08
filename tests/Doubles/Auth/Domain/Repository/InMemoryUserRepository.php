<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Repository;

use App\Auth\Domain\Entity\User;
use App\Auth\Domain\Exception\EmailAlreadyExistsException;
use App\Auth\Domain\Repository\UserRepositoryInterface;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\UserId;

/**
 * Fake: un repositorio de usuarios que funciona de verdad, pero en memoria.
 *
 * Guarda y devuelve copias rehechas con reconstitute(), como el repositorio real al leer de MySQL. Si
 * devolviera el mismo objeto, un caso de uso que cambia un usuario y olvida llamar a save() parecería
 * funcionar, porque el cambio ya estaría en memoria. Que se comporta como el adaptador de MySQL lo
 * comprueba UserRepositoryContractTestCase.
 *
 * Hace cumplir el email único, como el índice de la base: guardar una cuenta nueva (otro id) con un email
 * que ya tiene otra cuenta lanza EmailAlreadyExistsException, como el adaptador, y no cambia nada.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class InMemoryUserRepository implements UserRepositoryInterface
{
    /** @var array<string, User> por userId */
    private array $users = [];

    public function findById(UserId $userId): ?User
    {
        $stored = $this->users[$userId->value()] ?? null;

        return $stored === null ? null : self::copy($stored);
    }

    public function findByEmail(Email $email): ?User
    {
        foreach ($this->users as $stored) {
            if ($stored->email()->equals($email)) {
                return self::copy($stored);
            }
        }

        return null;
    }

    public function save(User $user): void
    {
        foreach ($this->users as $id => $stored) {
            if ($id !== $user->userId()->value() && $stored->email()->equals($user->email())) {
                throw new EmailAlreadyExistsException('El email ya esta registrado: lo tiene otra cuenta (índice único de users)');
            }
        }
        $this->users[$user->userId()->value()] = self::copy($user);
    }

    private static function copy(User $user): User
    {
        return User::reconstitute(
            $user->userId(),
            $user->userName(),
            $user->lastName(),
            $user->email(),
            $user->password(),
            $user->isVerified(),
            $user->createdAt(),
            $user->updatedAt(),
        );
    }
}
