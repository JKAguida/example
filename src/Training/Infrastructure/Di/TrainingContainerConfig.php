<?php

namespace App\Training\Infrastructure\Di;
use App\Shared\Infrastructure\Di\Container;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\Repository\RoutineRepositoryInterface;
use App\Training\Domain\Repository\WorkoutRepositoryInterface;
use App\Training\Domain\Repository\WorkoutInProgressRepositoryInterface;
use App\Training\Infrastructure\Persistence\ExerciseRepository;
use App\Training\Infrastructure\Persistence\RoutineRepository;
use App\Training\Infrastructure\Persistence\WorkoutRepository;
use App\Training\Infrastructure\Persistence\WorkoutInProgressRepository;

/** Solo las decisiones puerto → adaptador; lo demás (casos de uso, controllers) lo resuelve el auto-wiring. */
final class TrainingContainerConfig {
    private function __construct() {}

    public static function register(Container $c):void{
        $c->bind(ExerciseRepositoryInterface::class, ExerciseRepository::class);
        $c->bind(RoutineRepositoryInterface::class, RoutineRepository::class);
        $c->bind(WorkoutRepositoryInterface::class, WorkoutRepository::class);
        $c->bind(WorkoutInProgressRepositoryInterface::class, WorkoutInProgressRepository::class);
    }
}
