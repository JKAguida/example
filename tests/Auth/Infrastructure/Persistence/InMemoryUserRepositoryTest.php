<?php

declare(strict_types=1);

namespace Tests\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Auth\Domain\Repository\UserRepositoryContractTestCase;
use Tests\Doubles\Auth\Domain\Repository\InMemoryUserRepository;

/**
 * El fake de usuarios cumple el mismo contrato que el adaptador de MySQL: UserRepositoryTest ejecuta estos
 * mismos casos contra la base. Es lo que permite fiarse de los tests de los casos de uso, que usan el fake.
 *
 * No cubre código de producción (#[CoversNothing]): lo que prueba es un doble de tests.
 *
 * Diferencias conocidas con el adaptador, fuera del contrato (comprobadas en UserRepositoryTest):
 * - Guarda las fechas con sus microsegundos; MySQL las corta al segundo.
 * - Al guardar otra vez un id conocido lo sustituye entero; MySQL no cambia ni el email ni la fecha de
 *   alta. Con la entidad User no se nota: no deja cambiar ninguno de los dos.
 * - Dos cuentas con el mismo email: aquí conviven y findByEmail() devuelve la primera que se guardó. En
 *   MySQL la segunda pisa a la primera (hallazgo sin decidir, ver UserRepositoryTest).
 */
#[CoversNothing]
final class InMemoryUserRepositoryTest extends UserRepositoryContractTestCase
{
    protected function createRepository(): UserRepositoryInterface
    {
        return new InMemoryUserRepository();
    }
}
