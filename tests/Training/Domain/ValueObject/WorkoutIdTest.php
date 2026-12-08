<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\ValueObject\WorkoutId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * El id de una sesión delega su regla en UUIDv7. El cliente nunca manda uno (las sesiones solo se crean y se
 * listan), así que no tiene isWellFormed().
 */
#[CoversClass(WorkoutId::class)]
#[UsesClass(UUIDv7::class)]
final class WorkoutIdTest extends TestCase
{
    private const ID = '019aff3e-7c3d-7e4f-8a51-0000000000c1';

    #[Test]
    public function a_generated_id_is_a_uuidv7_and_two_are_different(): void
    {
        $a = WorkoutId::generate();

        self::assertSame($a->value(), WorkoutId::fromString($a->value())->value());
        self::assertFalse($a->equals(WorkoutId::generate()));
    }

    #[Test]
    public function a_stored_id_loads_as_it_is_and_equals_itself(): void
    {
        self::assertSame(self::ID, WorkoutId::fromString(self::ID)->value());
        self::assertTrue(WorkoutId::fromString(self::ID)->equals(WorkoutId::fromString(self::ID)));
    }

    #[Test]
    public function a_stored_id_that_is_not_a_uuidv7_is_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        WorkoutId::fromString('no-es-un-uuid');
    }
}
