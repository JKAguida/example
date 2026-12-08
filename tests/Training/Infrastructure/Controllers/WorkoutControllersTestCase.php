<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutRepository;

/** Base de los tests de los controllers de sesiones: los fakes de rutinas (de la base de rutinas) más el de sesiones. */
abstract class WorkoutControllersTestCase extends RoutineControllersTestCase
{
    protected InMemoryWorkoutRepository $workouts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workouts = new InMemoryWorkoutRepository();
    }

    /** Un instante relativo a $from, como lo manda el navegador (ISO 8601 UTC con milisegundos). */
    protected static function iso(string $relative, \DateTimeImmutable $from): string
    {
        return $from->modify($relative)->format('Y-m-d\TH:i:s.v\Z');
    }

    protected static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
