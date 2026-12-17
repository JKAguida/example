<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\ValueObject\UserTimeZone;
use App\Training\Domain\Entity\Workout;
use DateTimeImmutable;

/**
 * El resumen de las sesiones de una persona, calculado en el momento (no se guarda). Las semanas van de lunes a
 * domingo en su zona horaria:
 * - cuántas sesiones lleva y cuántas esta semana (con las que, por un reloj adelantado, ya caen en la siguiente);
 * - la media semanal de las 4 últimas semanas completas (sin la de ahora, que todavía no terminó);
 * - la duración media, al segundo (null sin sesiones);
 * - las series hechas frente a las planeadas, contando cada lado de un unilateral. Solo de las sesiones que guardaron
 *   sus series: las de antes no tienen entradas y no cuentan en ninguna de las dos;
 * - la racha de semanas (WeeklyStreak).
 */
final class TrainingStats {
    public const AVERAGE_WEEKS = 4;

    private function __construct(
        private readonly int $totalWorkouts,
        private readonly int $workoutsThisWeek,
        private readonly float $weeklyAverage,
        private readonly ?int $averageDurationSeconds,
        private readonly int $setsDone,
        private readonly int $setsPlanned,
        private readonly WeeklyStreak $streak,
    ){}

    /**
     * @param list<Workout> $workouts todas las sesiones de la persona, en cualquier orden
     * @param DateTimeImmutable $now el "ahora" (lo pasa el caso de uso), para saber qué semana es la de ahora
     */
    public static function of(array $workouts, UserTimeZone $zone, DateTimeImmutable $now) : self {
        $currentWeek = TrainingWeek::of($now, $zone)->number();
        $weeks = [];
        $thisWeek = 0;
        $lastWeeks = 0;
        $seconds = 0;
        $done = 0;
        $planned = 0;
        foreach ($workouts as $workout) {
            $week = TrainingWeek::of($workout->period()->startedAt(), $zone)->number();
            $weeks[] = $week;
            // >=: una sesión puede terminar hasta 5 minutos en el futuro (WorkoutPeriod) y caer ya en la semana
            // siguiente; cuenta como de esta, igual que en la racha.
            if ($week >= $currentWeek) $thisWeek++;
            if ($week >= $currentWeek - self::AVERAGE_WEEKS && $week < $currentWeek) $lastWeeks++;
            $seconds += $workout->period()->durationSeconds();
            foreach ($workout->entries() as $entry) {
                $done += count($entry->completedSets());
                $planned += $entry->plannedSets();
            }
        }

        $total = count($workouts);
        return new self(
            $total,
            $thisWeek,
            $lastWeeks / self::AVERAGE_WEEKS,
            $total === 0 ? null : (int) round($seconds / $total),
            $done,
            $planned,
            WeeklyStreak::of($weeks, $currentWeek),
        );
    }

    public function totalWorkouts() : int { return $this->totalWorkouts; }
    public function workoutsThisWeek() : int { return $this->workoutsThisWeek; }
    /** Sesiones por semana en las 4 últimas completas: de 0,25 en 0,25 */
    public function weeklyAverage() : float { return $this->weeklyAverage; }
    /** null si no hay sesiones */
    public function averageDurationSeconds() : ?int { return $this->averageDurationSeconds; }
    public function setsDone() : int { return $this->setsDone; }
    public function setsPlanned() : int { return $this->setsPlanned; }
    public function streak() : WeeklyStreak { return $this->streak; }
}
