<?php

declare(strict_types=1);

namespace Tests\Shared\Domain\ValueObject;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UserTimeZone;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * La zona horaria de quien hace la petición, tal como la da el navegador (Intl): un nombre de la base de datos de zonas
 * (IANA) que PHP conozca, escrito exactamente así. No se guarda: llega en cada petición.
 *
 * Con ella se sabe en qué día del calendario de esa persona cae un instante.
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
            // Archivos de la base de zonas del sistema: según el equipo, PHP los pone en su lista aunque no sean zonas.
            'segundos bisiestos' => ['leapseconds'],
            'índice de la base'  => ['tzdata.zi'],
        ];
    }

    /** Domingo 6 de diciembre a las 23:30 en Ciudad de México (UTC-6): en UTC ya es lunes 7. */
    #[Test]
    #[DataProvider('localDates')]
    public function it_gives_the_calendar_date_of_an_instant_in_the_zone(string $zone, string $utc, string $date): void
    {
        self::assertSame($date, UserTimeZone::create($zone)->dateOf(self::utc($utc)));
    }

    /** @return array<string, array{string, string, string}> */
    public static function localDates(): array
    {
        return [
            'México, domingo 23:30'               => ['America/Mexico_City', '2026-12-07 05:30:00', '2026-12-06'],
            'México, último segundo del domingo'  => ['America/Mexico_City', '2026-12-07 05:59:59', '2026-12-06'],
            'México, lunes 00:00'                 => ['America/Mexico_City', '2026-12-07 06:00:00', '2026-12-07'],
            'UTC, el mismo instante del domingo'  => ['UTC', '2026-12-07 05:30:00', '2026-12-07'],
            'Kolkata va por delante (UTC+5:30)'   => ['Asia/Kolkata', '2026-12-31 18:30:00', '2027-01-01'],
            'Madrid en verano (UTC+2)'            => ['Europe/Madrid', '2026-03-29 22:30:00', '2026-03-30'],
            'Madrid en invierno (UTC+1)'          => ['Europe/Madrid', '2026-10-25 22:30:00', '2026-10-25'],
        ];
    }

    /** Cuenta el instante, no la zona en que venga escrito. */
    #[Test]
    public function the_zone_of_the_instant_does_not_matter(): void
    {
        $mondayInMadrid = new DateTimeImmutable('2026-12-07 06:30:00', new DateTimeZone('Europe/Madrid'));

        self::assertSame('2026-12-06', UserTimeZone::create('America/Mexico_City')->dateOf($mondayInMadrid));
    }

    private static function utc(string $date): DateTimeImmutable
    {
        return new DateTimeImmutable($date, new DateTimeZone('UTC'));
    }
}
