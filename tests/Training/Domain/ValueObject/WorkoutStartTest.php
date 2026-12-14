<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use App\Training\Domain\ValueObject\WorkoutStart;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * El inicio de una sesión en curso. Lo mide el navegador al pulsar "Iniciar rutina" y lo manda con cada guardado.
 * Mismas reglas que el inicio de una sesión terminada (WorkoutPeriod): el formato de toISOString(), no en el futuro
 * (con 5 minutos de margen) y de los últimos 30 días. El "ahora" se pasa fijo, para probar los límites exactos.
 */
#[CoversClass(WorkoutStart::class)]
#[UsesClass(WorkoutPeriod::class)]
final class WorkoutStartTest extends TestCase
{
    use CatchesWhatIsThrown;

    private const NOW = '2026-12-14 18:00:00';

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(self::NOW, new DateTimeZone('UTC'));
    }

    #[Test]
    public function it_keeps_the_instant_sent_by_the_browser_to_the_second_and_in_utc(): void
    {
        $start = WorkoutStart::create('2026-12-14T17:10:05.123Z', self::now());

        self::assertSame('2026-12-14 17:10:05', $start->value()->format('Y-m-d H:i:s'));
        self::assertSame('UTC', $start->value()->getTimezone()->getName());
    }

    #[Test]
    public function up_to_five_minutes_in_the_future_is_a_clock_out_of_step_and_is_accepted(): void
    {
        $start = WorkoutStart::create('2026-12-14T18:05:00Z', self::now());

        self::assertSame('2026-12-14 18:05:00', $start->value()->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function exactly_thirty_days_ago_is_still_accepted(): void
    {
        $start = WorkoutStart::create('2026-11-14T18:00:00Z', self::now());

        self::assertSame('2026-11-14 18:00:00', $start->value()->format('Y-m-d H:i:s'));
    }

    #[Test]
    #[DataProvider('invalidStarts')]
    public function a_start_that_breaks_the_rules_is_client_input(string $value): void
    {
        $thrown = $this->catchFrom(fn() => WorkoutStart::create($value, self::now()));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
    }

    /** @return array<string, array{string}> */
    public static function invalidStarts(): array
    {
        return [
            'un segundo más allá del margen' => ['2026-12-14T18:05:01Z'],
            'un segundo antes de 30 días'    => ['2026-11-14T17:59:59Z'],
            'el año 1900'                    => ['1900-01-01T00:00:00Z'],
            'sin Z'                          => ['2026-12-14T17:00:00'],
            'con desfase'                    => ['2026-12-14T17:00:00+01:00'],
            'sin segundos'                   => ['2026-12-14T17:00Z'],
            'una fecha que no existe'        => ['2026-02-30T17:00:00Z'],
            'vacío'                          => [''],
        ];
    }

    /**
     * El "ahora" puede llegar en otra zona: los 30 días se cuentan en UTC. En una zona con horario de verano no es lo
     * mismo: de abril a marzo, Madrid pasa de UTC+2 a UTC+1, y "hace 30 días" en hora de Madrid cae una hora después.
     */
    #[Test]
    public function the_thirty_days_are_counted_in_utc_whatever_the_zone_of_the_now(): void
    {
        $nowInMadrid = (new DateTimeImmutable('2026-04-14 18:00:00', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/Madrid'));

        $start = WorkoutStart::create('2026-03-15T18:30:00Z', $nowInMadrid);

        self::assertSame('2026-03-15 18:30:00', $start->value()->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function a_stored_start_is_not_compared_with_today(): void
    {
        $start = WorkoutStart::fromStored('2020-01-01 10:00:00');

        self::assertSame('2020-01-01 10:00:00', $start->value()->format('Y-m-d H:i:s'));
        self::assertSame('UTC', $start->value()->getTimezone()->getName());
    }

    #[Test]
    public function a_stored_start_that_is_not_a_date_is_corrupted_data(): void
    {
        $thrown = $this->catchFrom(fn() => WorkoutStart::fromStored('2026-02-30 10:00:00'));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
        self::assertInstanceOf(InvalidInputException::class, $thrown->getPrevious());
    }
}
