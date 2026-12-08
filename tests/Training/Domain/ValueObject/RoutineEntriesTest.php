<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Las entradas de una rutina, en orden: de 1 a 30. Un mismo ejercicio puede aparecer más de una vez
 * (calentamiento y series fuertes).
 */
#[CoversClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(Weight::class)]
#[UsesClass(UUIDv7::class)]
final class RoutineEntriesTest extends TestCase
{
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';
    private const DOMINADAS = '019aff3e-7c3d-7e4f-8a51-000000000002';

    #[Test]
    public function the_entries_keep_the_order_they_were_given_in(): void
    {
        $entries = RoutineEntries::create([self::entry(self::DOMINADAS), self::entry(self::PRESS), self::entry(self::DOMINADAS)]);

        self::assertSame(
            [self::DOMINADAS, self::PRESS, self::DOMINADAS],
            array_map(static fn(RoutineEntry $e) => $e->exerciseId()->value(), $entries->all()),
        );
    }

    /** Para comprobar que los ejercicios son del dueño: cada uno una vez, aunque se repita en la rutina. */
    #[Test]
    public function the_exercise_ids_come_once_each(): void
    {
        $entries = RoutineEntries::create([self::entry(self::DOMINADAS), self::entry(self::PRESS), self::entry(self::DOMINADAS)]);

        self::assertSame(
            [self::DOMINADAS, self::PRESS],
            array_map(static fn(ExerciseId $id) => $id->value(), $entries->exerciseIds()),
        );
    }

    #[Test]
    public function from_1_to_30_entries_are_accepted(): void
    {
        self::assertCount(1, RoutineEntries::create([self::entry(self::PRESS)])->all());
        self::assertCount(30, RoutineEntries::create(array_fill(0, 30, self::entry(self::PRESS)))->all());
    }

    #[Test]
    public function an_empty_routine_is_client_input(): void
    {
        $this->expectException(InvalidInputException::class);

        RoutineEntries::create([]);
    }

    #[Test]
    public function more_than_30_entries_are_client_input(): void
    {
        $this->expectException(InvalidInputException::class);

        RoutineEntries::create(array_fill(0, 31, self::entry(self::PRESS)));
    }

    /** Una rutina guardada sin entradas (o con más de 30) es un dato corrupto. */
    #[Test]
    public function stored_entries_out_of_the_limits_are_corrupted_data(): void
    {
        self::assertCount(2, RoutineEntries::fromStored([self::entry(self::PRESS), self::entry(self::PRESS)])->all());
        $this->expectException(CorruptedPersistedDataException::class);

        RoutineEntries::fromStored([]);
    }

    private static function entry(string $exerciseId, int $sets = 3, int $min = 8, int $max = 12, int|float|null $kg = null): RoutineEntry
    {
        return new RoutineEntry(
            ExerciseId::fromString($exerciseId),
            Sets::create($sets),
            RepRange::create($min, $max),
            $kg === null ? null : Weight::fromKg($kg),
        );
    }
}
