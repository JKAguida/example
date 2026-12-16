<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure\Persistence;

use App\Shared\Application\Port\AttemptLimiterInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use Tests\Contracts\Shared\Application\Port\AttemptLimiterContractTestCase;
use Tests\Doubles\Shared\Application\Port\InMemoryAttemptLimiter;

/**
 * El fake cumple el mismo contrato que el adaptador de MySQL (AttemptLimiterTest). No cubre código de
 * producción: lo que prueba es un doble de tests. Lo que no puede reproducir son dos peticiones a la vez.
 */
#[CoversNothing]
final class InMemoryAttemptLimiterTest extends AttemptLimiterContractTestCase
{
    protected function createLimiter(): AttemptLimiterInterface
    {
        return new InMemoryAttemptLimiter();
    }

    protected function letEveryWindowPass(): void
    {
        self::assertInstanceOf(InMemoryAttemptLimiter::class, $this->limiter);
        $this->limiter->expireAll();
    }
}
