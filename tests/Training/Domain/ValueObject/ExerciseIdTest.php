<?php

declare(strict_types=1);

namespace Tests\Training\Domain\ValueObject;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\ValueObject\ExerciseId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Shared\Domain\ValueObject\UUIDv7Test;

/**
 * ExerciseId delega el formato en UUIDv7, que tiene sus propios tests: aquí solo se comprueba que lo usa.
 */
#[CoversClass(ExerciseId::class)]
#[UsesClass(UUIDv7::class)]
final class ExerciseIdTest extends TestCase
{
    private const STORED = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    #[Test]
    public function it_generates_a_different_version_7_uuid_each_time(): void
    {
        self::assertMatchesRegularExpression(UUIDv7Test::VERSION_7, ExerciseId::generate()->value());
        self::assertNotSame(ExerciseId::generate()->value(), ExerciseId::generate()->value());
    }

    #[Test]
    public function it_loads_a_stored_id(): void
    {
        self::assertSame(self::STORED, ExerciseId::fromString(self::STORED)->value());
    }

    #[Test]
    public function it_treats_a_stored_value_that_is_not_a_uuid_as_corrupted_data(): void
    {
        $this->expectException(CorruptedPersistedDataException::class);

        ExerciseId::fromString('no-es-un-uuid');
    }

    #[Test]
    public function two_ids_are_equal_only_with_the_same_value(): void
    {
        self::assertTrue(ExerciseId::fromString(self::STORED)->equals(ExerciseId::fromString(self::STORED)));
        self::assertFalse(ExerciseId::fromString(self::STORED)->equals(ExerciseId::generate()));
    }

    /**
     * El id de un ejercicio también llega del cliente, en el cuerpo de la petición. Uno mal formado no es un
     * dato corrupto (500): es un ejercicio que no existe, y quien llama responde 404. isWellFormed() lo
     * pregunta sin lanzar nada.
     */
    #[Test]
    public function it_tells_whether_a_value_sent_by_the_client_is_well_formed(): void
    {
        self::assertTrue(ExerciseId::isWellFormed(self::STORED));
        self::assertTrue(ExerciseId::isWellFormed(ExerciseId::generate()->value()));
        self::assertFalse(ExerciseId::isWellFormed('no-es-un-uuid'));
        self::assertFalse(ExerciseId::isWellFormed(strtoupper(self::STORED)));
        self::assertFalse(ExerciseId::isWellFormed(self::STORED . "\n"));
        self::assertFalse(ExerciseId::isWellFormed(''));
    }
}
