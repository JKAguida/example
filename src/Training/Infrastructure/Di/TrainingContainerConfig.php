<?php

namespace App\Training\Infrastructure\Di;
use App\Shared\Infrastructure\Di\Container;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Infrastructure\Persistence\ExerciseRepository;

/** Solo las decisiones puerto → adaptador; lo demás (casos de uso, controllers) lo resuelve el auto-wiring. */
final class TrainingContainerConfig {
    private function __construct() {}

    public static function register(Container $c):void{
        $c->bind(ExerciseRepositoryInterface::class, ExerciseRepository::class);
    }
}
