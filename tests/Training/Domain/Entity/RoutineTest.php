<?php

declare(strict_types=1);

namespace Tests\Training\Domain\Entity;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** Una rutina es dueña de sus entradas: se cambian editándola entera (nombre + lista completa). */
#[CoversClass(Routine::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(UUIDv7::class)]
final class RoutineTest extends TestCase
{
    private const ROUTINE = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';
    private const DOMINADAS = '019aff3e-7c3d-7e4f-8a51-000000000002';

    #[Test]
    public function a_new_routine_keeps_what_it_was_created_with(): void
    {
        $routine = Routine::create(RoutineId::fromString(self::ROUTINE), OwnerId::fromString(self::ANA), RoutineName::create('Pierna'), self::entries(self::PRESS));

        self::assertSame(self::ROUTINE, $routine->id()->value());
        self::assertSame(self::ANA, $routine->ownerId()->value());
        self::assertSame('Pierna', $routine->name()->value());
        self::assertSame(self::PRESS, $routine->entries()->all()[0]->exerciseId()->value());
    }

    #[Test]
    public function update_replaces_the_name_and_the_whole_list_but_not_the_id_or_the_owner(): void
    {
        $routine = Routine::reconstitute(RoutineId::fromString(self::ROUTINE), OwnerId::fromString(self::ANA), RoutineName::create('Pierna'), self::entries(self::PRESS, self::PRESS));

        $routine->update(RoutineName::create('Torso'), self::entries(self::DOMINADAS));

        self::assertSame('Torso', $routine->name()->value());
        self::assertSame([self::DOMINADAS], array_map(static fn(RoutineEntry $e) => $e->exerciseId()->value(), $routine->entries()->all()));
        self::assertSame(self::ROUTINE, $routine->id()->value());
        self::assertSame(self::ANA, $routine->ownerId()->value());
    }

    private static function entries(string ...$exerciseIds): RoutineEntries
    {
        return RoutineEntries::create(array_map(
            static fn(string $id) => new RoutineEntry(ExerciseId::fromString($id), Sets::create(3), RepRange::create(8, 12), null),
            array_values($exerciseIds),
        ));
    }
}
