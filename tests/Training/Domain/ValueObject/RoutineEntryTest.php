<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** Una entrada de rutina: qué ejercicio, cuántas series, qué rango de repeticiones y, si lo hay, qué peso. */
#[CoversClass(RoutineEntry::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(Weight::class)]
#[UsesClass(UUIDv7::class)]
final class RoutineEntryTest extends TestCase
{
    private const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';

    #[Test]
    public function an_entry_keeps_its_exercise_and_numbers(): void
    {
        $entry = new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(4), RepRange::create(8, 12), Weight::fromKg(60));

        self::assertSame(self::PRESS, $entry->exerciseId()->value());
        self::assertSame(4, $entry->sets()->value());
        self::assertSame([8, 12], [$entry->reps()->min(), $entry->reps()->max()]);
        self::assertSame(60.0, $entry->weight()?->kg());
    }

    #[Test]
    public function without_weight_it_is_body_weight(): void
    {
        $entry = new RoutineEntry(ExerciseId::fromString(self::PRESS), Sets::create(3), RepRange::create(5, 5), null);

        self::assertNull($entry->weight());
    }
}
