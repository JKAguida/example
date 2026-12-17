<?php

namespace App\Shared\Infrastructure\Di;
use App\Shared\Infrastructure\Di\Container;
use App\Shared\Infrastructure\Di\SharedContainerConfig;
use App\Auth\Infrastructure\Di\AuthContainerConfig;
use App\Training\Infrastructure\Di\TrainingContainerConfig;
use App\Planning\Infrastructure\Di\PlanningContainerConfig;


final class ContainerConfig {
    private function __construct() {}

    public static function create():Container{
        $container = new Container();
        SharedContainerConfig::register($container);
        AuthContainerConfig::register($container);
        TrainingContainerConfig::register($container);
        PlanningContainerConfig::register($container);
        return $container;
    }

}