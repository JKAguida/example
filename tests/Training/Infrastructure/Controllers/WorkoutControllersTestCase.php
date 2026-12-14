<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Controllers;

use App\Training\Application\UseCase\DiscardWorkoutInProgress;
use App\Training\Application\UseCase\GetWorkoutInProgress;
use App\Training\Application\UseCase\SaveWorkoutInProgress;
use App\Training\Infrastructure\Controllers\DiscardWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\GetWorkoutInProgressController;
use App\Training\Infrastructure\Controllers\SaveWorkoutInProgressController;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutInProgressRepository;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutRepository;

/**
 * Base de los tests de los controllers de sesiones: los fakes de rutinas (de la base de rutinas) más el de sesiones y
 * el de sesiones en curso.
 */
abstract class WorkoutControllersTestCase extends RoutineControllersTestCase
{
    /** Ids de sesión como los genera el navegador (UUIDv7). */
    protected const WORKOUT_A = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    protected const WORKOUT_B = '019aff3e-7c3d-7e4f-8a51-0000000000c2';

    protected InMemoryWorkoutRepository $workouts;
    protected InMemoryWorkoutInProgressRepository $inProgress;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workouts = new InMemoryWorkoutRepository();
        $this->inProgress = new InMemoryWorkoutInProgressRepository();
    }

    /** @param ?array<mixed> $body */
    protected function save(string $owner, ?array $body): SaveWorkoutInProgressController
    {
        return new SaveWorkoutInProgressController(
            new SaveWorkoutInProgress($this->routines, $this->workouts, $this->inProgress, $this->transaction),
            self::requestOf($owner, 'POST', '/training/workouts/in-progress/save', $body),
        );
    }

    protected function get(string $owner): GetWorkoutInProgressController
    {
        return new GetWorkoutInProgressController(
            new GetWorkoutInProgress($this->routines, $this->inProgress),
            self::requestOf($owner, 'GET', '/training/workouts/in-progress'),
        );
    }

    /** @param ?array<mixed> $body */
    protected function discard(string $owner, ?array $body): DiscardWorkoutInProgressController
    {
        return new DiscardWorkoutInProgressController(
            new DiscardWorkoutInProgress($this->inProgress, $this->transaction),
            self::requestOf($owner, 'POST', '/training/workouts/in-progress/discard', $body),
        );
    }

    /** Para una segunda petición en el mismo test: vacía lo capturado y vuelve a empezar. */
    protected function restart(): void
    {
        $this->stopCapturing();
        $this->startCapturing();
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
