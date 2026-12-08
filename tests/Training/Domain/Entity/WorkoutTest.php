<?php

declare(strict_types=1);

namespace Tests\Training\Domain\Entity;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Entity\Workout;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutPeriod;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Una sesión de entrenamiento: cuándo se entrenó una rutina. Copia el nombre de la rutina para que el historial
 * se siga leyendo si la rutina cambia de nombre o se borra (entonces la sesión se queda sin rutina).
 */
#[CoversClass(Workout::class)]
#[UsesClass(WorkoutId::class)]
#[UsesClass(WorkoutPeriod::class)]
#[UsesClass(Routine::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(UUIDv7::class)]
final class WorkoutTest extends TestCase
{
    private const WORKOUT = '019aff3e-7c3d-7e4f-8a51-0000000000c1';
    private const ROUTINE = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';

    private static function torso(): Routine
    {
        $entries = RoutineEntries::create([
            new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(4), RepRange::create(8, 12), null),
        ]);
        return Routine::reconstitute(RoutineId::fromString(self::ROUTINE), OwnerId::fromString(self::ANA), RoutineName::create('Torso'), $entries);
    }

    private static function period(): WorkoutPeriod
    {
        return WorkoutPeriod::fromStored('2026-12-07 16:30:00', '2026-12-07 17:22:10');
    }

    #[Test]
    public function a_workout_takes_its_owner_routine_and_routine_name_from_the_routine(): void
    {
        $workout = Workout::record(WorkoutId::fromString(self::WORKOUT), self::torso(), self::period());

        self::assertSame(self::WORKOUT, $workout->id()->value());
        self::assertSame(self::ANA, $workout->ownerId()->value());
        self::assertSame(self::ROUTINE, $workout->routineId()?->value());
        self::assertSame('Torso', $workout->routineName()->value());
        self::assertSame(52 * 60 + 10, $workout->period()->durationSeconds());
    }

    #[Test]
    public function the_routine_name_is_a_copy_that_later_renames_do_not_change(): void
    {
        $routine = self::torso();
        $workout = Workout::record(WorkoutId::generate(), $routine, self::period());

        $routine->update(RoutineName::create('Torso pesado'), $routine->entries());

        self::assertSame('Torso', $workout->routineName()->value());
    }

    #[Test]
    public function a_stored_workout_may_have_lost_its_routine(): void
    {
        $workout = Workout::reconstitute(
            WorkoutId::fromString(self::WORKOUT), OwnerId::fromString(self::ANA), null, RoutineName::fromString('Torso'), self::period()
        );

        self::assertNull($workout->routineId());
        self::assertSame('Torso', $workout->routineName()->value());
        self::assertSame(self::ANA, $workout->ownerId()->value());
    }
}
