<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\RoutineEntryRequestDTO;
use App\Training\Application\DTO\RoutineEntryResponseDTO;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Application\DTO\UpdateRoutineRequestDTO;
use App\Training\Application\Service\RoutineEntriesOfOwner;
use App\Training\Application\UseCase\UpdateRoutine;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Exception\RoutineNameAlreadyExistsException;
use App\Training\Domain\Exception\RoutineNotFoundException;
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
use App\Training\Domain\ValueObject\Weight;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;

/** Editar una rutina: se manda entera (nombre + lista completa) y sustituye a la guardada. */
#[CoversClass(UpdateRoutine::class)]
#[UsesClass(RoutineEntriesOfOwner::class)]
#[UsesClass(RoutineResponseDTO::class)]
#[UsesClass(RoutineEntryResponseDTO::class)]
#[UsesClass(UpdateRoutineRequestDTO::class)]
#[UsesClass(RoutineEntryRequestDTO::class)]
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
#[UsesClass(Weight::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(RoutineNameAlreadyExistsException::class)]
#[UsesClass(RoutineNotFoundException::class)]
final class UpdateRoutineTest extends RoutineUseCaseTestCase
{
    #[Test]
    public function it_replaces_the_name_and_the_whole_list(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $dominadas = $this->storeExercise(self::ANA, 'Dominadas');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press, $dominadas, $press]);

        $updated = $this->useCase()->execute(new UpdateRoutineRequestDTO(self::ANA, $torso, 'Torso pesado', [self::entry($dominadas, 5, 3, 5, 10)]));

        $stored = $this->stored($torso, self::ANA);
        self::assertNotNull($stored);
        self::assertSame('Torso pesado', $stored->name()->value());
        self::assertSame([[$dominadas, 5, 3, 5, 1000]], self::describe($stored));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertSame([$torso, 'Torso pesado'], [$updated->id(), $updated->name()]);
        self::assertSame(['Dominadas'], array_map(static fn(RoutineEntryResponseDTO $e) => $e->exerciseName(), $updated->entries()));
    }

    /** El IDOR: Beto manda el id de una rutina de Ana. Sale como si no existiera y la de Ana no cambia. */
    #[Test]
    public function the_routine_of_another_owner_is_not_found_and_does_not_change(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);
        $remo = $this->storeExercise(self::BETO, 'Remo');

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateRoutineRequestDTO(self::BETO, $torso, 'Robada', [self::entry($remo)])));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertSame('Torso', $this->stored($torso, self::ANA)?->name()->value());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    #[Test]
    public function a_malformed_id_is_not_found_before_the_transaction(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateRoutineRequestDTO(self::ANA, 'no-es-un-uuid', 'Torso', [self::entry($press)])));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    /** Como en los ejercicios: un 400 no depende de si el id existe. */
    #[Test]
    public function invalid_data_is_client_input_even_with_a_malformed_id(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateRoutineRequestDTO(self::ANA, 'no-es-un-uuid', 'Torso', [self::entry($press, 21)])));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
    }

    /** Un ejercicio ajeno es un dato inválido también al editar, y la rutina guardada se queda como estaba. */
    #[Test]
    public function an_exercise_of_another_owner_is_client_input_and_nothing_changes(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);
        $remo = $this->storeExercise(self::BETO, 'Remo');

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateRoutineRequestDTO(self::ANA, $torso, 'Torso', [self::entry($remo)])));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([[$press, 3, 8, 12, null]], self::describe($this->stored($torso, self::ANA) ?? self::fail('falta Torso')));
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    #[Test]
    public function renaming_to_another_of_its_routines_is_rejected(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $this->storeRoutine(self::ANA, 'Pierna', [$press]);
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateRoutineRequestDTO(self::ANA, $torso, 'pierna', [self::entry($press)])));

        self::assertInstanceOf(RoutineNameAlreadyExistsException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    private function useCase(): UpdateRoutine
    {
        return new UpdateRoutine($this->routines, new RoutineEntriesOfOwner($this->exercises), $this->transaction);
    }
}
