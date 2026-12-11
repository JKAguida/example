<?php

declare(strict_types=1);

namespace Tests\Training\Domain\Entity;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(ExerciseNotes::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(UUIDv7::class)]
final class ExerciseTest extends TestCase
{
    private const OWNER = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';

    #[Test]
    public function a_new_exercise_keeps_what_it_was_given(): void
    {
        $id = ExerciseId::generate();

        $exercise = Exercise::create(
            $id,
            OwnerId::fromString(self::OWNER),
            ExerciseName::create('Press de banca'),
            ExerciseNotes::create('Bajar en 3 s.'),
            VideoUrl::create('https://example.com/press.gif'),
            false,
        );

        self::assertTrue($exercise->id()->equals($id));
        self::assertSame(self::OWNER, $exercise->ownerId()->value());
        self::assertSame('Press de banca', $exercise->name()->value());
        self::assertSame('Bajar en 3 s.', $exercise->notes()?->value());
        self::assertSame('https://example.com/press.gif', $exercise->videoUrl()?->value());
        self::assertFalse($exercise->isUnilateral());
    }

    /** Unilateral: se hace con un lado y después con el otro (curl a una mano, zancada). */
    #[Test]
    public function a_new_exercise_can_be_unilateral(): void
    {
        $exercise = Exercise::create(ExerciseId::generate(), OwnerId::fromString(self::OWNER), ExerciseName::create('Curl a una mano'), null, null, true);

        self::assertTrue($exercise->isUnilateral());
    }

    #[Test]
    public function notes_and_link_are_optional(): void
    {
        $exercise = Exercise::create(ExerciseId::generate(), OwnerId::fromString(self::OWNER), ExerciseName::create('Dominadas'), null, null, false);

        self::assertNull($exercise->notes());
        self::assertNull($exercise->videoUrl());
    }

    /** Cambiar un ejercicio sustituye sus datos, también quitando notas o enlace; el id y el dueño no cambian. */
    #[Test]
    public function an_update_replaces_the_data_but_not_the_id_or_the_owner(): void
    {
        $id = ExerciseId::generate();
        $exercise = Exercise::reconstitute(
            $id,
            OwnerId::fromString(self::OWNER),
            ExerciseName::fromString('Press'),
            ExerciseNotes::fromString('Notas viejas'),
            VideoUrl::fromString('https://example.com/viejo'),
            false,
        );

        $exercise->update(ExerciseName::create('Press inclinado'), null, VideoUrl::create('https://example.com/nuevo'), true);

        self::assertTrue($exercise->id()->equals($id));
        self::assertSame(self::OWNER, $exercise->ownerId()->value());
        self::assertSame('Press inclinado', $exercise->name()->value());
        self::assertNull($exercise->notes());
        self::assertSame('https://example.com/nuevo', $exercise->videoUrl()?->value());
        self::assertTrue($exercise->isUnilateral());
    }

    /** Reconstituido, conserva lo guardado; y un cambio puede volverlo bilateral. */
    #[Test]
    public function a_stored_unilateral_exercise_can_become_bilateral(): void
    {
        $exercise = Exercise::reconstitute(ExerciseId::generate(), OwnerId::fromString(self::OWNER), ExerciseName::fromString('Zancada'), null, null, true);
        self::assertTrue($exercise->isUnilateral());

        $exercise->update(ExerciseName::create('Zancada'), null, null, false);

        self::assertFalse($exercise->isUnilateral());
    }
}
