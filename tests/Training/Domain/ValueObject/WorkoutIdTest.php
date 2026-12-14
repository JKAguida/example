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
 * El id de una sesión delega su regla en UUIDv7. Desde la sesión en curso lo genera el navegador al pulsar "Iniciar
 * rutina" (puede no haber red), así que tiene isWellFormed() para lo que manda el cliente.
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

    #[Test]
    public function only_a_canonical_uuidv7_sent_by_the_client_is_well_formed(): void
    {
        self::assertTrue(WorkoutId::isWellFormed(self::ID));
        self::assertFalse(WorkoutId::isWellFormed('no-es-un-uuid'));
        self::assertFalse(WorkoutId::isWellFormed(strtoupper(self::ID)));
        // Un UUID v4, como el de crypto.randomUUID(): no vale.
        self::assertFalse(WorkoutId::isWellFormed('3b241101-e2bb-4255-8caf-4136c566a962'));
    }
}
