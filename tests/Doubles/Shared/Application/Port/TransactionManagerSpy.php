<?php

declare(strict_types=1);

namespace Tests\Doubles\Shared\Application\Port;

use App\Shared\Application\Port\TransactionManagerInterface;

/**
 * Espía: no abre ninguna transacción, solo anota qué le pidieron y en qué orden.
 *
 * No deshace nada en rollback(): eso lo hace MySQL. Con este espía se comprueba que el caso de uso pide la
 * transacción como debe; que MySQL la cumpla es cosa de los tests de integración.
 */
final class TransactionManagerSpy implements TransactionManagerInterface
{
    /** @var list<string> */
    private array $calls = [];

    public function begin(): void
    {
        $this->calls[] = 'begin';
    }

    public function beginReadingLatest(): void
    {
        $this->calls[] = 'beginReadingLatest';
    }

    public function commit(): void
    {
        $this->calls[] = 'commit';
    }

    public function rollback(): void
    {
        $this->calls[] = 'rollback';
    }

    /** @return list<string> las llamadas recibidas, en orden */
    public function calls(): array
    {
        return $this->calls;
    }
}
