<?php

namespace App\Training\Application\DTO;
use App\Training\Domain\ValueObject\TrainingStats;
use App\Training\Domain\ValueObject\UserTimeZone;

/** Las estadísticas tal como salen hacia fuera, con la zona en que se contaron las semanas. */
final class TrainingStatsResponseDTO {
    private function __construct(
        private readonly string $timeZone,
        private readonly int $totalWorkouts,
        private readonly int $workoutsThisWeek,
        private readonly float $weeklyAverage,
        private readonly ?int $averageDurationSeconds,
        private readonly int $setsDone,
        private readonly int $setsPlanned,
        private readonly int $currentStreakWeeks,
        private readonly int $bestStreakWeeks,
    ){}

    public static function of(UserTimeZone $zone, TrainingStats $stats):self {
        return new self(
            $zone->value(),
            $stats->totalWorkouts(),
            $stats->workoutsThisWeek(),
            $stats->weeklyAverage(),
            $stats->averageDurationSeconds(),
            $stats->setsDone(),
            $stats->setsPlanned(),
            $stats->streak()->current(),
            $stats->streak()->best(),
        );
    }

    public function timeZone():string { return $this->timeZone; }
    public function totalWorkouts():int { return $this->totalWorkouts; }
    public function workoutsThisWeek():int { return $this->workoutsThisWeek; }
    /** Sesiones por semana en las 4 últimas semanas completas */
    public function weeklyAverage():float { return $this->weeklyAverage; }
    /** null si no hay sesiones */
    public function averageDurationSeconds():?int { return $this->averageDurationSeconds; }
    public function setsDone():int { return $this->setsDone; }
    /** Las casillas de las sesiones que guardaron sus series (cada lado de un unilateral cuenta) */
    public function setsPlanned():int { return $this->setsPlanned; }
    public function currentStreakWeeks():int { return $this->currentStreakWeeks; }
    public function bestStreakWeeks():int { return $this->bestStreakWeeks; }
}
