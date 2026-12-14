<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Training\Domain\Entity\WorkoutInProgress;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutStart;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutInProgressRepository;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutRepository;

/**
 * Lo que comparten los tests de las sesiones de entrenamiento: los fakes de rutinas (de la base de rutinas), el de
 * sesiones y el de sesiones en curso. Las fechas se calculan desde el reloj real, lejos de los límites (sin reloj
 * falso).
 */
abstract class WorkoutUseCaseTestCase extends RoutineUseCaseTestCase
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

    /**
     * Una sesión en curso ya guardada, como si otro dispositivo la hubiera subido.
     *
     * @param list<MarkedSet> $marked
     */
    protected function storeInProgress(string $id, string $owner, string $routineId, int $version = 1, array $marked = [], string $start = '-30 minutes'): void
    {
        $this->inProgress->add(WorkoutInProgress::reconstitute(
            WorkoutId::fromString($id), OwnerId::fromString($owner), RoutineId::fromString($routineId),
            WorkoutStart::create(self::iso($start), self::now()), $marked, $version,
        ));
    }

    protected function inProgressOf(string $owner): ?WorkoutInProgress
    {
        return $this->inProgress->findByOwner(OwnerId::fromString($owner));
    }

    /**
     * Un instante relativo a $from (por defecto, ahora), como lo manda el navegador: "-50 minutes" →
     * "2026-12-07T17:10:00.123Z". Para comparar duraciones, las dos fechas tienen que salir del mismo $from: si
     * no, entre una lectura del reloj y otra puede cambiar el segundo.
     */
    protected static function iso(string $relative, ?DateTimeImmutable $from = null): string
    {
        return ($from ?? self::now())->modify($relative)->format('Y-m-d\TH:i:s.v\Z');
    }

    protected static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** Una rutina de Ana con un ejercicio, para tener algo que entrenar. */
    protected function anasRoutine(string $name = 'Torso'): string
    {
        return $this->storeRoutine(self::ANA, $name, [$this->storeExercise(self::ANA, 'Press ' . $name)]);
    }
}
