<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\ValueObject\RoutineId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/** El id de una rutina delega su regla en UUIDv7, como ExerciseId: aquí solo se prueba que la usa. */
#[CoversClass(RoutineId::class)]
#[UsesClass(UUIDv7::class)]
final class RoutineIdTest extends TestCase
{
    private const ID = '019aff3e-7c3d-7e4f-8a51-0000000000a1';

    #[Test]
    public function a_generated_id_is_a_uuidv7_and_two_are_different(): void
    {
        $a = RoutineId::generate();

        self::assertTrue(RoutineId::isWellFormed($a->value()));
        self::assertFalse($a->equals(RoutineId::generate()));
    }

    #[Test]
    public function a_stored_id_loads_as_it_is_and_equals_itself(): void
    {
        self::assertSame(self::ID, RoutineId::fromString(self::ID)->value());
        self::assertTrue(RoutineId::fromString(self::ID)->equals(RoutineId::fromString(self::ID)));
    }

    #[Test]
    public function a_stored_id_that_is_not_a_uuidv7_is_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        RoutineId::fromString('no-es-un-uuid');
    }

    /** Lo que manda el cliente: uno mal escrito no lanza, es una rutina que no existe (404). */
    #[Test]
    public function an_id_sent_by_the_client_is_checked_without_throwing(): void
    {
        self::assertTrue(RoutineId::isWellFormed(self::ID));
        self::assertFalse(RoutineId::isWellFormed('no-es-un-uuid'));
        self::assertFalse(RoutineId::isWellFormed(strtoupper(self::ID)));
    }
}
