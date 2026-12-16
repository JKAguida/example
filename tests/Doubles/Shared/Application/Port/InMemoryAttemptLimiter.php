<?php

declare(strict_types=1);

namespace Tests\Doubles\Shared\Application\Port;

use App\Shared\Application\Port\AttemptLimiterInterface;
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use DateTimeImmutable;

/**
 * Fake: cuenta de verdad, en memoria, con las mismas reglas que el adaptador de MySQL (las fija
 * AttemptLimiterContractTestCase). expireAll() y attemptsOf() son solo para los tests: el puerto no deja
 * adelantar el reloj ni mirar un contador.
 */
class InMemoryAttemptLimiter implements AttemptLimiterInterface
{
    /** @var array<string, array{attempts: int, expiresAt: int}> */
    private array $counters = [];

    public function hit(AttemptLimit ...$limits): void
    {
        $now = time();
        foreach ($limits as $limit) {
            $counter = $this->counters[$limit->key()] ?? null;
            if ($counter === null || $counter['expiresAt'] <= $now) {
                $counter = ['attempts' => 0, 'expiresAt' => $now + $limit->windowSeconds()];
            }
            $counter['attempts']++;
            $this->counters[$limit->key()] = $counter;

            if ($counter['attempts'] > $limit->maxAttempts()) {
                throw new TooManyAttemptsException($limit->name(), $counter['expiresAt'] - $now);
            }
        }
    }

    public function clear(AttemptLimit $limit): void
    {
        unset($this->counters[$limit->key()]);
    }

    public function deleteExpired(DateTimeImmutable $now): int
    {
        $live = array_filter($this->counters, static fn (array $c): bool => $c['expiresAt'] > $now->getTimestamp());
        $deleted = count($this->counters) - count($live);
        $this->counters = $live;

        return $deleted;
    }

    /** Como si hubiera pasado la ventana de todos los contadores. */
    public function expireAll(): void
    {
        foreach (array_keys($this->counters) as $key) {
            $this->counters[$key]['expiresAt'] = time() - 1;
        }
    }

    /** Cuántos intentos lleva ese contador, contando los rechazados por él. */
    public function attemptsOf(AttemptLimit $limit): int
    {
        return $this->counters[$limit->key()]['attempts'] ?? 0;
    }
}
