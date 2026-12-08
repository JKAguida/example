<?php

declare(strict_types=1);

namespace Tests\Shared\Infrastructure;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Los tests corren en UTC, como la app (los dos bootstraps llaman a date_default_timezone_set('UTC')).
 * PHPUnit no pasa por esos bootstraps: sin `date.timezone` en phpunit.xml, un equipo con otra zona en su
 * php.ini probaría las fechas en esa zona. No cubre código de producción: comprueba la configuración.
 */
#[CoversNothing]
final class TestsRunInUtcTest extends TestCase
{
    #[Test]
    public function the_tests_run_in_utc_whatever_the_php_ini_says(): void
    {
        self::assertSame('UTC', date_default_timezone_get());
    }
}
