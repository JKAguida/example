<?php

namespace App\Training\Domain\ValueObject;

/**
 * La racha: semanas seguidas, de lunes a domingo, con al menos una sesión. Los días de descanso no la rompen; una
 * semana entera sin sesiones, sí.
 *
 * La actual no se rompe mientras la semana en curso no termina: si todavía no entrenaste esta semana, es la que llega
 * hasta la semana pasada. La mejor es la más larga de todo el historial (la actual incluida).
 */
final class WeeklyStreak {
    private function __construct(
        private readonly int $current,
        private readonly int $best,
    ){}

    /**
     * @param list<int> $weeks las semanas con alguna sesión (TrainingWeek::number()), en cualquier orden y repetidas
     * @param int $currentWeek la semana en curso, contada igual
     */
    public static function of(array $weeks, int $currentWeek) : self {
        $weeks = array_values(array_unique($weeks));
        sort($weeks);

        $best = 0;
        $run = 0;
        $previous = null;
        foreach ($weeks as $week) {
            $run = $previous === $week - 1 ? $run + 1 : 1;
            $best = max($best, $run);
            $previous = $week;
        }

        // $run es la racha que acaba en la última semana con sesión. Esa última puede ser la siguiente a la de ahora:
        // una sesión termina hasta 5 minutos en el futuro (WorkoutPeriod), y eso puede pasar del domingo al lunes.
        $current = $previous !== null && $previous >= $currentWeek - 1 ? $run : 0;

        return new self($current, $best);
    }

    public function current() : int { return $this->current; }
    public function best() : int { return $this->best; }
}
