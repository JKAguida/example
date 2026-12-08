<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Application\Security;

use App\Auth\Application\Security\Exception\AccessTokenExpiredException;
use App\Auth\Application\Security\TokenValidatorInterface;
use App\Auth\Domain\Exception\InvalidTokenException;

/**
 * Fake: la pareja de FakeTokenGenerator. No comprueba ninguna firma: da por bueno el texto que produce
 * aquel ("access-token:<userId>") y devuelve ese id como `sub`. Lo demás lo rechaza con las mismas
 * excepciones que el adaptador real (JWTVerify): InvalidTokenException si el token no es de los suyos y
 * AccessTokenExpiredException si está caducado. La firma y la caducidad reales las prueba el adaptador.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class FakeTokenValidator implements TokenValidatorInterface
{
    private const EXPIRED = 'access-token-caducado:';

    /** El `iat` que devuelve siempre: 2026-12-01 10:00:00 UTC. */
    private const ISSUED_AT = 1796119200;

    /**
     * Un access token de ese usuario que ya pasó de su caducidad. Va con otro prefijo, igual que
     * FakePasswordHash distingue el hash viejo del actual: así el test elige el caso sin reloj falso.
     */
    public static function expiredTokenFor(string $userId): string
    {
        return self::EXPIRED . $userId;
    }

    public function verify(string $jwt): array
    {
        if (str_starts_with($jwt, self::EXPIRED)) {
            throw new AccessTokenExpiredException('El JWT ha expirado.');
        }

        $userId = self::userIdOf($jwt);
        if ($userId === null) {
            throw new InvalidTokenException('JWT malformado.');
        }

        return ['sub' => $userId, 'iat' => self::ISSUED_AT];
    }

    /**
     * El id que lleva un token de FakeTokenGenerator, o null si el texto no es uno de los suyos. El
     * prefijo se le pide a él, para que los dos fakes no puedan separarse.
     */
    private static function userIdOf(string $jwt): ?string
    {
        $prefix = FakeTokenGenerator::tokenFor('');
        if (!str_starts_with($jwt, $prefix) || $jwt === $prefix) {
            return null;
        }

        return substr($jwt, strlen($prefix));
    }
}
