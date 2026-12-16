<?php

declare(strict_types=1);

namespace Tests\Shared\Application\RateLimit;

use App\Shared\Application\RateLimit\AttemptLimit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Un límite: qué se cuenta (nombre y sujeto), cuántos intentos caben y en cuánto tiempo. */
#[CoversClass(AttemptLimit::class)]
final class AttemptLimitTest extends TestCase
{
    #[Test]
    public function it_keeps_its_name_its_maximum_and_its_window(): void
    {
        $limit = new AttemptLimit('login', 'ana@example.com', 5, 900);

        self::assertSame('login', $limit->name());
        self::assertSame(5, $limit->maxAttempts());
        self::assertSame(900, $limit->windowSeconds());
    }

    #[Test]
    public function the_key_is_a_sha_256_that_does_not_show_the_subject(): void
    {
        $key = (new AttemptLimit('login', 'ana@example.com', 5, 900))->key();

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $key);
    }

    /** Cambiar el máximo o la ventana no cambia de contador: es el mismo límite con otros números. */
    #[Test]
    public function the_key_depends_only_on_the_name_and_the_subject(): void
    {
        $key = (new AttemptLimit('login', 'ana', 5, 900))->key();

        self::assertSame($key, (new AttemptLimit('login', 'ana', 9, 60))->key());
        self::assertNotSame($key, (new AttemptLimit('login', 'beto', 5, 900))->key());
        self::assertNotSame($key, (new AttemptLimit('registro', 'ana', 5, 900))->key());
    }

    /** Pegados sin separador, "ab" + "c" y "a" + "bc" darían la misma clave. */
    #[Test]
    public function the_name_and_the_subject_do_not_run_together(): void
    {
        self::assertNotSame((new AttemptLimit('ab', 'c', 5, 900))->key(), (new AttemptLimit('a', 'bc', 5, 900))->key());
    }
}
