<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Domain\Service;

use App\Auth\Domain\Service\PasswordHashInterface;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;

/**
 * Fake: su "hash" no es un hash, es la contraseña con un prefijo que dice el algoritmo. Así cada test
 * decide si el hash guardado está al día ("hash:actual:") o hay que rehacerlo ("hash:viejo:"), y todo corre
 * en microsegundos. El hashing real (Argon2id, bcrypt) lo prueba PasswordHashTest en la suite integration.
 */
final class FakePasswordHash implements PasswordHashInterface
{
    private const CURRENT = 'hash:actual:';
    private const OLD = 'hash:viejo:';

    /** El hash que guardaría hoy la app para esta contraseña. */
    public static function currentHashOf(string $password): string
    {
        return self::CURRENT . $password;
    }

    /** Un hash de un algoritmo anterior: sigue valiendo, pero el login debe rehacerlo. */
    public static function oldHashOf(string $password): string
    {
        return self::OLD . $password;
    }

    public function hash(RawPassword $rawPassword): Password
    {
        return Password::create(self::currentHashOf($rawPassword->value()));
    }

    public function verify(RawPassword $rawPassword, Password $passwordHashed): bool
    {
        return in_array(
            $passwordHashed->value(),
            [self::currentHashOf($rawPassword->value()), self::oldHashOf($rawPassword->value())],
            true,
        );
    }

    public function needsRehash(Password $password): bool
    {
        return !str_starts_with($password->value(), self::CURRENT);
    }
}
