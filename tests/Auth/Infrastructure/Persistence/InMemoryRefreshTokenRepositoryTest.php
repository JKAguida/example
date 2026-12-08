<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\ValueObject\UserId;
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
 * - Guardar dos veces la misma sesión: aquí la segunda sustituye a la primera; MySQL la rechaza.
 * - No tiene clave foránea: acepta una sesión de un usuario que no existe.
 * - Acepta un User-Agent de cualquier largo; MySQL rechaza los de más de 500 caracteres.
 * - Busca el valor del token letra por letra; MySQL no distingue mayúsculas ni tildes.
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
}
