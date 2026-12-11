<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\RoutineEntryResponseDTO;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Application\UseCase\ListRoutines;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RepRange;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineEntry;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\RoutineName;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\VideoUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** El listado trae todo: cada rutina con sus entradas en orden y, en cada una, nombre y enlace del ejercicio. */
#[CoversClass(ListRoutines::class)]
#[UsesClass(RoutineResponseDTO::class)]
#[UsesClass(RoutineEntryResponseDTO::class)]
#[UsesClass(Routine::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(UUIDv7::class)]
final class ListRoutinesTest extends RoutineUseCaseTestCase
{
    #[Test]
    public function it_lists_only_the_routines_of_the_requester_by_name_with_their_exercises(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press', 'https://example.com/press.gif');
        $dominadas = $this->storeExercise(self::ANA, 'Dominadas', unilateral: true);
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$dominadas, $press, $dominadas]);
        $this->storeRoutine(self::ANA, 'Pierna', [$press]);
        $this->storeRoutine(self::BETO, 'Espalda', [$this->storeExercise(self::BETO, 'Remo')]);

        $list = (new ListRoutines($this->routines, $this->exercises))->execute(self::ANA);

        self::assertSame(['Pierna', 'Torso'], array_map(static fn(RoutineResponseDTO $r) => $r->name(), $list));
        self::assertSame($torso, $list[1]->id());
        self::assertSame(
            [[$dominadas, 'Dominadas', null, true], [$press, 'Press', 'https://example.com/press.gif', false], [$dominadas, 'Dominadas', null, true]],
            array_map(static fn(RoutineEntryResponseDTO $e) => [$e->exerciseId(), $e->exerciseName(), $e->exerciseVideoUrl(), $e->exerciseUnilateral()], $list[1]->entries()),
        );
    }

    #[Test]
    public function without_routines_the_list_is_empty(): void
    {
        $this->storeRoutine(self::BETO, 'Espalda', [$this->storeExercise(self::BETO, 'Remo')]);

        self::assertSame([], (new ListRoutines($this->routines, $this->exercises))->execute(self::ANA));
    }

    /**
     * La base no impide que una entrada nombre el ejercicio de otro usuario (la clave foránea solo pide que
     * exista). Los casos de uso no lo permiten, así que si aparece es un dato corrupto, no algo que enseñar.
     */
    #[Test]
    public function an_entry_with_an_exercise_of_another_owner_is_corrupted_data(): void
    {
        $remo = $this->storeExercise(self::BETO, 'Remo');
        $this->storeRoutine(self::ANA, 'Torso', [$remo]);

        $thrown = $this->catchFrom(fn() => (new ListRoutines($this->routines, $this->exercises))->execute(self::ANA));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
        self::assertStringNotContainsString($remo, $thrown->getMessage());
    }
}
