<?php

declare(strict_types=1);

namespace Tests\Shared\Application\RateLimit;

use App\Shared\Application\RateLimit\TooManyAttemptsException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(TooManyAttemptsException::class)]
final class TooManyAttemptsExceptionTest extends TestCase
{
    #[Test]
    public function it_names_the_limit_for_the_log_and_sends_the_seconds_to_the_client(): void
    {
        $error = new TooManyAttemptsException('login: ip', 42);

        self::assertStringContainsString('login: ip', $error->getMessage());
        self::assertSame(42, $error->retryAfterSeconds());
        self::assertSame(['retryAfterSeconds' => 42], $error->context());
    }

    /** "Vuelve en 0 segundos" haría que el front reintentara en el acto. */
    #[Test]
    #[TestWith([0])]
    #[TestWith([-3])]
    public function it_always_asks_to_wait_at_least_one_second(int $seconds): void
    {
        self::assertSame(1, (new TooManyAttemptsException('login', $seconds))->retryAfterSeconds());
    }
}
