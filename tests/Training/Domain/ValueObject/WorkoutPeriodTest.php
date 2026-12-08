<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Cuándo empezó y terminó una sesión de entrenamiento. Lo mide el navegador y llega en UTC (ISO 8601 con "Z");
 * el servidor comprueba que tenga sentido: el fin después del inicio, 6 h como mucho, el fin no en el futuro
 * (con 5 minutos de margen por relojes desajustados) y el inicio de los últimos 30 días.
 */
#[CoversClass(WorkoutPeriod::class)]
final class WorkoutPeriodTest extends TestCase
{
    /** El "ahora" del servidor en todos los casos: así las reglas se prueban sin reloj. */
    private const NOW = '2026-12-07 18:00:00';

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW, new DateTimeZone('UTC'));
    }

    #[Test]
    public function a_period_keeps_both_instants_in_utc_and_its_duration(): void
    {
        $period = WorkoutPeriod::create('2026-12-07T16:30:00Z', '2026-12-07T17:22:10Z', self::now());

        self::assertSame('2026-12-07 16:30:00', $period->startedAt()->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-07 17:22:10', $period->endedAt()->format('Y-m-d H:i:s'));
        self::assertSame('UTC', $period->startedAt()->getTimezone()->getName());
        self::assertSame('UTC', $period->endedAt()->getTimezone()->getName());
        self::assertSame(52 * 60 + 10, $period->durationSeconds());
    }

    #[Test]
    public function the_fraction_of_a_second_the_browser_sends_is_dropped(): void
    {
        // Date.prototype.toISOString() manda milisegundos; la base guarda segundos.
        $period = WorkoutPeriod::create('2026-12-07T16:30:00.999Z', '2026-12-07T16:31:00.001Z', self::now());

        self::assertSame('2026-12-07 16:30:00', $period->startedAt()->format('Y-m-d H:i:s'));
        self::assertSame('2026-12-07 16:31:00', $period->endedAt()->format('Y-m-d H:i:s'));
        self::assertSame(60, $period->durationSeconds());
    }

    #[Test]
    #[DataProvider('limits')]
    public function the_limits_themselves_are_allowed(string $start, string $end): void
    {
        $period = WorkoutPeriod::create($start, $end, self::now());

        self::assertSame($end, $period->endedAt()->format('Y-m-d\TH:i:s\Z'));
    }

    /** @return array<string, array{string, string}> */
    public static function limits(): array
    {
        return [
            'un segundo'                          => ['2026-12-07T17:00:00Z', '2026-12-07T17:00:01Z'],
            'seis horas justas'                   => ['2026-12-07T11:00:00Z', '2026-12-07T17:00:00Z'],
            'el fin, 5 minutos por delante'       => ['2026-12-07T17:00:00Z', '2026-12-07T18:05:00Z'],
            'el inicio, hace 30 días justos'      => ['2026-11-07T18:00:00Z', '2026-11-07T19:00:00Z'],
        ];
    }

    #[Test]
    #[DataProvider('invalidPeriods')]
    public function a_period_that_makes_no_sense_is_client_input(string $start, string $end): void
    {
        $this->expectException(InvalidInputException::class);

        WorkoutPeriod::create($start, $end, self::now());
    }

    /** @return array<string, array{string, string}> */
    public static function invalidPeriods(): array
    {
        $ok = '2026-12-07T17:00:00Z';
        return [
            'el fin antes del inicio'              => ['2026-12-07T17:00:00Z', '2026-12-07T16:59:59Z'],
            'el fin igual al inicio'               => [$ok, $ok],
            'igual tras quitar los milisegundos'   => ['2026-12-07T17:00:00.100Z', '2026-12-07T17:00:00.900Z'],
            'un segundo más de seis horas'         => ['2026-12-07T10:59:59Z', '2026-12-07T17:00:00Z'],
            'el fin, más de 5 minutos por delante' => ['2026-12-07T17:00:00Z', '2026-12-07T18:05:01Z'],
            'el inicio, hace más de 30 días'       => ['2026-11-07T17:59:59Z', '2026-11-07T19:00:00Z'],
            'el año 1900 (no cabe en TIMESTAMP)'   => ['1900-01-01T10:00:00Z', '1900-01-01T11:00:00Z'],
            'sin la Z'                             => ['2026-12-07T16:00:00', $ok],
            'con desfase en vez de Z'              => ['2026-12-07T16:00:00+00:00', $ok],
            'con espacio en vez de T'              => ['2026-12-07 16:00:00Z', $ok],
            'sin segundos'                         => ['2026-12-07T16:00Z', $ok],
            'siete decimales'                      => ['2026-12-07T16:00:00.1234567Z', $ok],
            'un día que no existe'                 => ['2026-02-30T16:00:00Z', $ok],
            'una hora que no existe'               => ['2026-12-07T24:00:00Z', '2026-12-07T17:00:00Z'],
            'un salto de línea al final'           => ["2026-12-07T16:00:00Z\n", $ok],
            'texto'                                => ['ayer', $ok],
            'vacío'                                => ['', $ok],
            'el fin mal escrito'                   => ['2026-12-07T16:00:00Z', '2026-12-07T17:00:00'],
        ];
    }

    #[Test]
    public function a_stored_period_is_read_from_the_database_format(): void
    {
        $period = WorkoutPeriod::fromStored('2026-12-07 16:30:00', '2026-12-07 17:22:10');

        self::assertSame('2026-12-07T16:30:00Z', $period->startedAt()->format('Y-m-d\TH:i:s\Z'));
        self::assertSame(52 * 60 + 10, $period->durationSeconds());
        self::assertSame('UTC', $period->endedAt()->getTimezone()->getName());
    }

    #[Test]
    public function a_stored_period_is_not_checked_against_today(): void
    {
        // Una sesión de hace un año sigue siendo válida al leerla: la regla de los 30 días es para guardar.
        $period = WorkoutPeriod::fromStored('2025-01-01 10:00:00', '2025-01-01 11:00:00');

        self::assertSame(3600, $period->durationSeconds());
    }

    #[Test]
    #[DataProvider('corruptedPeriods')]
    public function a_stored_period_that_breaks_the_rules_is_corrupted_data(string $start, string $end): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        WorkoutPeriod::fromStored($start, $end);
    }

    /** @return array<string, array{string, string}> */
    public static function corruptedPeriods(): array
    {
        return [
            'el fin antes del inicio'      => ['2026-12-07 17:00:00', '2026-12-07 16:00:00'],
            'el fin igual al inicio'       => ['2026-12-07 17:00:00', '2026-12-07 17:00:00'],
            'más de seis horas'            => ['2026-12-07 10:00:00', '2026-12-07 16:00:01'],
            'en el formato del cliente'    => ['2026-12-07T16:00:00Z', '2026-12-07 17:00:00'],
            'con fracción de segundo'      => ['2026-12-07 16:00:00.5', '2026-12-07 17:00:00'],
            'el mes sin cero delante'      => ['2026-1-07 16:00:00', '2026-01-07 17:00:00'],
            'un salto de línea al final'   => ["2026-12-07 16:00:00\n", '2026-12-07 17:00:00'],
            'un día que no existe'         => ['2026-02-30 16:00:00', '2026-03-02 17:00:00'],
            'vacío'                        => ['', '2026-12-07 17:00:00'],
        ];
    }
}
