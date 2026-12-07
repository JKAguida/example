<?php

declare(strict_types=1);

namespace Tests\Doubles\Auth\Application\Security;

use App\Auth\Application\Security\TokenGeneratorInterface;
use App\Auth\Domain\ValueObject\UserId;

/**
 * Fake: en vez de firmar un JWT devuelve un texto predecible con el id del usuario, para que el test
 * compruebe que el access token es el de la persona correcta. La firma real la prueba su adaptador.
 */
final class FakeTokenGenerator implements TokenGeneratorInterface
{
    public static function tokenFor(string $userId): string
    {
        return 'access-token:' . $userId;
    }

    public function generate(UserId $userId): string
    {
        return self::tokenFor($userId->value());
    }
}
