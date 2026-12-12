<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\UserTimeZone;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * La zona horaria de quien pide sus estadísticas, tal como la da el navegador (Intl): un nombre de la base de datos
 * de zonas (IANA) que PHP conozca, escrito exactamente así. No se guarda: llega en cada petición.
 *
 * Con ella se cuentan las semanas de lunes a domingo en la hora de esa persona: una sesión del domingo a las 23:30
 * en Ciudad de México ya es lunes en UTC, y tiene que contar en la semana del domingo.
 */
#[CoversClass(UserTimeZone::class)]
final class UserTimeZoneTest extends TestCase
{
    #[Test]
    #[DataProvider('validZones')]
    public function it_accepts_the_name_of_a_zone(string $name): void
    {
        self::assertSame($name, UserTimeZone::create($name)->value());
    }

    /** @return array<string, array{string}> */
    public static function validZones(): array
    {
        return [
            'Ciudad de México' => ['America/Mexico_City'],
            'Madrid'           => ['Europe/Madrid'],
            'UTC'              => ['UTC'],
            'Kolkata'          => ['Asia/Kolkata'],
            'desfase fijo'     => ['Etc/GMT+5'],
        ];
    }

    #[Test]
    #[DataProvider('invalidZones')]
    public function anything_else_is_client_input_that_does_not_count(string $name): void
    {
        $this->expectException(InvalidInputException::class);

        UserTimeZone::create($name);
    }

    /** @return array<string, array{string}> */
    public static function invalidZones(): array
    {
        return [
            'vacía'             => [''],
            'no existe'         => ['Mars/Olympus'],
            'en minúsculas'     => ['america/mexico_city'],
            'espacio delante'   => [' UTC'],
            'espacio detrás'    => ['UTC '],
            'salto de línea'    => ["UTC\n"],
            'desfase suelto'    => ['+05:00'],
            'desfase negativo'  => ['-06:00'],
        ];
    }

    #[Test]
    public function the_week_changes_at_midnight_from_sunday_to_monday_in_the_zone(): void
    {
        $mexico = UserTimeZone::create('America/Mexico_City');
        $utc = UserTimeZone::create('UTC');
        // Domingo 6 de diciembre a las 23:30 y lunes 7 a las 00:30 en Ciudad de México (UTC-6): en UTC, los dos lunes.
        $sundayNight = self::utc('2026-12-07 05:30:00');
        $mondayMorning = self::utc('2026-12-07 06:30:00');

        self::assertSame($mexico->weekOf($sundayNight) + 1, $mexico->weekOf($mondayMorning));
        self::assertSame($utc->weekOf($sundayNight), $utc->weekOf($mondayMorning));
    }

    #[Test]
    public function a_week_goes_from_monday_to_sunday(): void
    {
        $utc = UserTimeZone::create('UTC');
        $monday = $utc->weekOf(self::utc('2026-12-07 00:00:00'));

        self::assertSame($monday, $utc->weekOf(self::utc('2026-12-13 23:59:59')));
        self::assertSame($monday - 1, $utc->weekOf(self::utc('2026-12-06 23:59:59')));
        self::assertSame($monday + 1, $utc->weekOf(self::utc('2026-12-14 00:00:00')));
    }

    /** 2026 tiene semana 53 en ISO 8601 (del lunes 28 de diciembre al domingo 3 de enero): no se parte en dos. */
    #[Test]
    public function the_week_that_crosses_the_new_year_is_one_week(): void
    {
        $utc = UserTimeZone::create('UTC');
        $week = $utc->weekOf(self::utc('2026-12-28 10:00:00'));

        self::assertSame($week, $utc->weekOf(self::utc('2026-12-31 10:00:00')));
        self::assertSame($week, $utc->weekOf(self::utc('2027-01-03 10:00:00')));
        self::assertSame($week + 1, $utc->weekOf(self::utc('2027-01-04 10:00:00')));
        self::assertSame($week - 1, $utc->weekOf(self::utc('2026-12-27 10:00:00')));
    }

    #[Test]
    public function weeks_in_a_row_are_numbers_in_a_row(): void
    {
        $utc = UserTimeZone::create('UTC');

        self::assertSame(1, $utc->weekOf(self::utc('2026-12-07 10:00:00')) - $utc->weekOf(self::utc('2026-11-30 10:00:00')));
        self::assertSame(52, $utc->weekOf(self::utc('2027-12-06 10:00:00')) - $utc->weekOf(self::utc('2026-12-07 10:00:00')));
    }

    /** En Madrid la hora cambia un domingo (29 de marzo y 25 de octubre de 2026): la semana sigue cambiando a medianoche. */
    #[Test]
    public function a_daylight_saving_change_does_not_move_the_start_of_the_week(): void
    {
        $madrid = UserTimeZone::create('Europe/Madrid');

        // Con horario de verano (UTC+2): domingo 23:30 y lunes 00:30.
        self::assertSame($madrid->weekOf(self::utc('2026-03-29 21:30:00')) + 1, $madrid->weekOf(self::utc('2026-03-29 22:30:00')));
        // Ya en horario de invierno (UTC+1): domingo 23:30 y lunes 00:30.
        self::assertSame($madrid->weekOf(self::utc('2026-10-25 22:30:00')) + 1, $madrid->weekOf(self::utc('2026-10-25 23:30:00')));
    }

    private static function utc(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}
