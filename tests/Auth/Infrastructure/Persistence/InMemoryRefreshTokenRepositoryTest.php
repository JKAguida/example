<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\UserId;
use LogicException;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Auth\Domain\Repository\RefreshTokenRepositoryContractTestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryRefreshTokenRepository;

/**
 * El fake de sesiones cumple el mismo contrato que el adaptador de MySQL: RefreshTokenRepositoryTest
 * ejecuta estos mismos casos contra la base.
 *
 * No cubre código de producción (#[CoversNothing]): lo que prueba es un doble de tests.
 *
 * Diferencias conocidas con el adaptador, fuera del contrato (comprobadas en RefreshTokenRepositoryTest):
 * - No tiene clave foránea: acepta una sesión de un usuario que no existe.
 * - Acepta un User-Agent de cualquier largo; MySQL rechaza los de más de 500 caracteres.
 * - Acepta dos sesiones con el mismo valor; MySQL las rechaza por el índice único (migración 008).
 * - Guarda la caducidad con sus microsegundos; MySQL la corta al segundo.
 */
#[CoversNothing]
final class InMemoryRefreshTokenRepositoryTest extends RefreshTokenRepositoryContractTestCase
{
    protected function createRepository(): RefreshTokenRepositoryInterface
    {
        return new InMemoryRefreshTokenRepository();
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
