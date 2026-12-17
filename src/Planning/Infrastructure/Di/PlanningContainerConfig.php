<?php

namespace App\Planning\Infrastructure\Di;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\Repository\PlannedDayRepositoryInterface;
use App\Planning\Infrastructure\Persistence\DayTemplateRepository;
use App\Planning\Infrastructure\Persistence\PlannedDayRepository;
use App\Shared\Infrastructure\Di\Container;

/** Solo las decisiones puerto → adaptador; lo demás (casos de uso, controllers) lo resuelve el auto-wiring. */
final class PlanningContainerConfig {
    private function __construct() {}

    public static function register(Container $c):void{
        $c->bind(DayTemplateRepositoryInterface::class, DayTemplateRepository::class);
        $c->bind(PlannedDayRepositoryInterface::class, PlannedDayRepository::class);
    }
}
