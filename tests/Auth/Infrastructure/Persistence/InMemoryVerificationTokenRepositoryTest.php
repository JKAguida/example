<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Repository\VerificationTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\UserId;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Auth\Domain\Repository\VerificationTokenRepositoryContractTestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryVerificationTokenRepository;

/**
 * El fake de tokens de verificación cumple el mismo contrato que el adaptador de MySQL:
 * VerificationTokenRepositoryTest ejecuta estos mismos casos contra la base.
 *
 * No cubre código de producción (#[CoversNothing]): lo que prueba es un doble de tests.
 *
 * Diferencias conocidas con el adaptador, fuera del contrato (comprobadas en VerificationTokenRepositoryTest):
 * - No tiene clave foránea: acepta un token de un usuario que no existe. Los tests de AccountConfirm se
 *   apoyan en eso para montar "un token cuyo usuario no está".
 * - Acepta dos tokens con el mismo valor; MySQL los rechaza por el índice único (migración 008). Con 32
 *   bytes aleatorios no pasa, así que el fake no copia la regla.
 * - Guarda la caducidad con sus microsegundos; MySQL la corta al segundo.
 * - Con dos tokens del mismo tipo y usuario devuelve el primero que se guardó; MySQL, el que encuentre.
 */
#[CoversNothing]
final class InMemoryVerificationTokenRepositoryTest extends VerificationTokenRepositoryContractTestCase
{
    protected function createRepository(): VerificationTokenRepositoryInterface
    {
        return new InMemoryVerificationTokenRepository();
    }

    /** El fake no guarda usuarios: le basta el id. */
    protected function givenUser(string $userId): UserId
    {
        return UserId::fromString($userId);
    }

    protected function rejectionOfARepeatedRow(): string
    {
        return LogicException::class;
    }
}
