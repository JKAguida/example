<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use DateTimeImmutable;
use DateTimeZone;
use Tests\Doubles\Training\Domain\Repository\InMemoryWorkoutRepository;

/**
 * Lo que comparten los tests de las sesiones de entrenamiento: los fakes de rutinas (de la base de rutinas) y
 * el de sesiones. Las fechas se calculan desde el reloj real, lejos de los límites (sin reloj falso).
 */
abstract class WorkoutUseCaseTestCase extends RoutineUseCaseTestCase
{
    protected InMemoryWorkoutRepository $workouts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workouts = new InMemoryWorkoutRepository();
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
