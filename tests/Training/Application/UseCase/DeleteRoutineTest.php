<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\DeleteRoutineRequestDTO;
use App\Training\Application\UseCase\DeleteRoutine;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;
use Tests\Doubles\Training\Domain\Repository\InMemoryRoutineRepository;

/** Borrar una rutina. Sus ejercicios se quedan: son de "Mis ejercicios", no de la rutina. */
#[CoversClass(DeleteRoutine::class)]
#[UsesClass(DeleteRoutineRequestDTO::class)]
#[UsesClass(Routine::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(RoutineNotFoundException::class)]
final class DeleteRoutineTest extends RoutineUseCaseTestCase
{
    #[Test]
    public function it_deletes_only_that_routine_and_keeps_the_exercises(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);
        $this->storeRoutine(self::ANA, 'Pierna', [$press]);

        $this->useCase()->execute(new DeleteRoutineRequestDTO(self::ANA, $torso));

        self::assertNull($this->stored($torso, self::ANA));
        self::assertSame(1, $this->routines->count());
        self::assertSame(1, $this->exercises->count());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function the_routine_of_another_owner_is_not_found_and_is_not_deleted(): void
    {
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$this->storeExercise(self::ANA, 'Press')]);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteRoutineRequestDTO(self::BETO, $torso)));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertNotNull($this->stored($torso, self::ANA));
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    #[Test]
    public function a_malformed_id_is_not_found_before_the_transaction(): void
    {
        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteRoutineRequestDTO(self::ANA, 'no-es-un-uuid')));

        self::assertInstanceOf(RoutineNotFoundException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function a_failure_while_deleting_is_rolled_back_and_rethrown(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $this->routines = new class extends InMemoryRoutineRepository {
            public function delete(Routine $routine): void
            {
                throw new RuntimeException('La base no respondió');
            }
        };
        $torso = $this->storeRoutine(self::ANA, 'Torso', [$press]);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteRoutineRequestDTO(self::ANA, $torso)));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    private function useCase(): DeleteRoutine
    {
        return new DeleteRoutine($this->routines, $this->transaction);
    }
}
