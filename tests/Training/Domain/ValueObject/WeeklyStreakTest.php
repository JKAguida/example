<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Training\Domain\ValueObject\WeeklyStreak;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * La racha: semanas seguidas, de lunes a domingo, con al menos una sesión. Los días de descanso no la rompen; una
 * semana entera sin sesiones, sí. La semana en curso no la rompe mientras no termina: si todavía no entrenaste, la
 * racha actual es la que llega hasta la semana pasada.
 *
 * Las semanas llegan como números (TrainingWeek::number()), así que aquí no hay fechas.
 */
#[CoversClass(WeeklyStreak::class)]
final class WeeklyStreakTest extends TestCase
{
    /** @param list<int> $weeks */
    #[Test]
    #[DataProvider('streaks')]
    public function it_counts_the_current_and_the_best_streak(array $weeks, int $currentWeek, int $current, int $best): void
    {
        $streak = WeeklyStreak::of($weeks, $currentWeek);

        self::assertSame([$current, $best], [$streak->current(), $streak->best()]);
    }

    /** @return array<string, array{list<int>, int, int, int}> semanas con sesión, semana en curso, actual, mejor */
    public static function streaks(): array
    {
        return [
            'sin sesiones'                                  => [[], 100, 0, 0],
            'solo esta semana'                              => [[100], 100, 1, 1],
            'tres seguidas hasta esta'                      => [[98, 99, 100], 100, 3, 3],
            'esta semana todavía no entrenaste'             => [[97, 98, 99], 100, 3, 3],
            'la semana pasada entera sin sesiones'          => [[96, 97, 98], 100, 0, 3],
            'un hueco: la actual es la de después'          => [[90, 91, 92, 93, 98, 99], 100, 2, 4],
            'la mejor es la actual'                         => [[90, 91, 97, 98, 99, 100], 100, 4, 4],
            'varias sesiones en la misma semana cuentan una' => [[99, 99, 100, 100, 100], 100, 2, 2],
            'en cualquier orden'                            => [[100, 98, 99, 91, 90], 100, 3, 3],
            // Una sesión puede terminar hasta 5 minutos en el futuro (relojes desajustados): si eso la lleva a la
            // semana siguiente, cuenta como la última de la racha.
            'una sesión que ya cae en la semana siguiente'  => [[99, 100, 101], 100, 3, 3],
        ];
    }
}
