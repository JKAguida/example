<?php

declare(strict_types=1);

namespace Tests\Planning\Domain\ValueObject;

use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\PlanWeek;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** La semana que contiene una fecha, de domingo a sábado. */
#[CoversClass(PlanWeek::class)]
#[UsesClass(PlanDate::class)]
final class PlanWeekTest extends TestCase
{
    #[Test]
    #[DataProvider('daysOfTheSameWeek')]
    public function every_day_from_sunday_to_saturday_gives_the_same_week(string $date): void
    {
        $week = PlanWeek::containing(PlanDate::create($date));

        self::assertSame(
            ['2026-12-13', '2026-12-14', '2026-12-15', '2026-12-16', '2026-12-17', '2026-12-18', '2026-12-19'],
            self::values($week->dates()),
        );
        self::assertSame(['2026-12-13', '2026-12-19'], [$week->start()->value(), $week->end()->value()]);
        self::assertSame('2026-12-12', $week->saturdayBefore()?->value());
    }

    /** @return array<string, array{string}> */
    public static function daysOfTheSameWeek(): array
    {
        return ['domingo' => ['2026-12-13'], 'miércoles' => ['2026-12-16'], 'sábado' => ['2026-12-19']];
    }

    #[Test]
    public function a_week_can_cross_the_year_and_the_end_of_february(): void
    {
        self::assertSame(['2026-12-27', '2027-01-02'], self::ends('2027-01-01'));
        self::assertSame(['2028-02-27', '2028-03-04'], self::ends('2028-02-29'));
    }

    /** La primera no tiene un sábado anterior que se pueda planificar; la última llega justo al límite. */
    #[Test]
    public function the_first_and_the_last_week_are_whole(): void
    {
        self::assertSame(['2000-01-02', '2000-01-08'], self::ends(PlanDate::MIN));
        self::assertNull(PlanWeek::containing(PlanDate::create(PlanDate::MIN))->saturdayBefore());
        self::assertSame('2000-01-08', PlanWeek::containing(PlanDate::create('2000-01-09'))->saturdayBefore()?->value());
        self::assertSame(['2099-12-20', '2099-12-26'], self::ends(PlanDate::MAX));
    }

    /** Samoa se saltó el viernes 30 de diciembre de 2011 entero: con esa zona en el servidor, la semana sigue teniendo siete días. */
    #[Test]
    public function the_time_zone_of_the_server_does_not_matter(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('Pacific/Apia');
        try {
            self::assertSame(
                ['2011-12-25', '2011-12-26', '2011-12-27', '2011-12-28', '2011-12-29', '2011-12-30', '2011-12-31'],
                self::values(PlanWeek::containing(PlanDate::create('2011-12-28'))->dates()),
            );
        } finally {
            date_default_timezone_set($zone);
        }
    }

    /** @return array{string, string} */
    private static function ends(string $date): array
    {
        $week = PlanWeek::containing(PlanDate::create($date));

        return [$week->start()->value(), $week->end()->value()];
    }

    /**
     * @param list<PlanDate> $dates
     *
     * @return list<string>
     */
    private static function values(array $dates): array
    {
        return array_map(static fn(PlanDate $d) => $d->value(), $dates);
    }
}
