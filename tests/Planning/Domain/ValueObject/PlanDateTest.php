<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\PlanDate;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UserTimeZone;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Un día que se puede planificar: una fecha que existe, escrita YYYY-MM-DD, del 2000-01-02 al 2099-12-26. Sin hora ni
 * zona. create() para el cliente (400), fromString() para lo guardado (500).
 */
#[CoversClass(PlanDate::class)]
#[UsesClass(UserTimeZone::class)]
final class PlanDateTest extends TestCase
{
    #[Test]
    #[DataProvider('validDates')]
    public function it_accepts_a_real_date_within_the_limits(string $date): void
    {
        self::assertSame($date, PlanDate::create($date)->value());
        self::assertSame($date, PlanDate::fromString($date)->value());
    }

    /** @return array<string, array{string}> */
    public static function validDates(): array
    {
        return [
            'un día cualquiera'      => ['2026-12-16'],
            'el primero'             => ['2000-01-02'],
            'el último'              => ['2099-12-26'],
            '29 de febrero bisiesto' => ['2028-02-29'],
        ];
    }

    #[Test]
    #[DataProvider('invalidDates')]
    public function anything_else_from_the_client_is_invalid_input(string $date): void
    {
        $this->expectException(InvalidInputException::class);

        PlanDate::create($date);
    }

    #[Test]
    #[DataProvider('invalidDates')]
    public function anything_else_stored_is_corrupted_data(string $date): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        PlanDate::fromString($date);
    }

    /** @return array<string, array{string}> */
    public static function invalidDates(): array
    {
        return [
            'vacía'                     => [''],
            '30 de febrero'             => ['2026-02-30'],
            '29 de febrero no bisiesto' => ['2026-02-29'],
            '31 de abril'               => ['2026-04-31'],
            'mes 13'                    => ['2026-13-01'],
            'mes 0'                     => ['2026-00-10'],
            'día 0'                     => ['2026-12-00'],
            'la fecha cero de MySQL'    => ['0000-00-00'],
            'el día antes del primero'  => ['2000-01-01'],
            'el día después del último' => ['2099-12-27'],
            'sin ceros'                 => ['2026-2-3'],
            'con barras'                => ['2026/12/16'],
            'al revés'                  => ['16-12-2026'],
            'con hora'                  => ['2026-12-16 00:00:00'],
            'relativa'                  => ['tomorrow'],
            'con un espacio'            => [' 2026-12-16'],
            'con un salto de línea'     => ["2026-12-16\n"],
        ];
    }

    /** A las 23:30 en Ciudad de México (UTC-6) el día es el de allí, aunque en UTC ya sea el siguiente. */
    #[Test]
    public function the_day_of_an_instant_is_the_one_of_the_zone(): void
    {
        $instant = new DateTimeImmutable('2026-12-17 05:30:00', new DateTimeZone('UTC'));

        self::assertSame('2026-12-16', PlanDate::at($instant, UserTimeZone::create('America/Mexico_City'))->value());
        self::assertSame('2026-12-17', PlanDate::at($instant, UserTimeZone::create('UTC'))->value());
    }

    /** Así ninguna semana, de domingo a sábado, queda cortada por los límites. */
    #[Test]
    public function the_limits_are_a_sunday_and_a_saturday(): void
    {
        self::assertSame('Sunday', (new DateTimeImmutable(PlanDate::MIN))->format('l'));
        self::assertSame('Saturday', (new DateTimeImmutable(PlanDate::MAX))->format('l'));
    }
}
