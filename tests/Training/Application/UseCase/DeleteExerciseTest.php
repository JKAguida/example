<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\DeleteExerciseRequestDTO;
use App\Training\Application\UseCase\DeleteExercise;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Exception\ExerciseInUseException;
use App\Training\Domain\Exception\ExerciseNotFoundException;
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
use RuntimeException;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;

/**
 * Borrar un ejercicio. No se borra uno que está en alguna rutina del usuario: 409 con los nombres de esas
 * rutinas, para que el front diga de cuáles quitarlo.
 */
#[CoversClass(DeleteExercise::class)]
#[UsesClass(DeleteExerciseRequestDTO::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(Routine::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(RoutineId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(RoutineName::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(RoutineEntries::class)]
#[UsesClass(RoutineEntry::class)]
#[UsesClass(Sets::class)]
#[UsesClass(RepRange::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(ExerciseNotFoundException::class)]
#[UsesClass(ExerciseInUseException::class)]
final class DeleteExerciseTest extends RoutineUseCaseTestCase
{
    #[Test]
    public function it_deletes_only_that_exercise(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $this->storeExercise(self::ANA, 'Dominadas');

        $this->useCase()->execute(new DeleteExerciseRequestDTO(self::ANA, $press));

        self::assertNull($this->exercises->findByIdAndOwner(ExerciseId::fromString($press), OwnerId::fromString(self::ANA)));
        self::assertSame(1, $this->exercises->count());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** Se mira dentro de la transacción, junto con el borrado; el ejercicio y las rutinas se quedan como estaban. */
    #[Test]
    public function an_exercise_in_some_routines_is_not_deleted_and_says_which(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $dominadas = $this->storeExercise(self::ANA, 'Dominadas');
        $this->storeRoutine(self::ANA, 'Torso', [$press, $dominadas, $press]);
        $this->storeRoutine(self::ANA, 'Empuje', [$press]);
        $this->storeRoutine(self::ANA, 'Espalda', [$dominadas]);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteExerciseRequestDTO(self::ANA, $press)));

        self::assertInstanceOf(ExerciseInUseException::class, $thrown);
        self::assertSame(['routines' => ['Empuje', 'Torso']], $thrown->context());
        self::assertStringNotContainsString('Torso', $thrown->getMessage(), 'los nombres van en data, no en el log');
        self::assertNotNull($this->exercises->findByIdAndOwner(ExerciseId::fromString($press), OwnerId::fromString(self::ANA)));
        self::assertSame(3, $this->routines->count());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    /** Solo cuentan las rutinas de quien borra. */
    #[Test]
    public function the_routines_of_another_owner_do_not_count(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $this->storeRoutine(self::BETO, 'Espalda', [$this->storeExercise(self::BETO, 'Remo')]);

        $this->useCase()->execute(new DeleteExerciseRequestDTO(self::ANA, $press));

        self::assertSame(1, $this->exercises->count());
    }

    /** El IDOR: Beto manda el id de un ejercicio de Ana. Sale como si no existiera y el de Ana sigue ahí. */
    #[Test]
    public function the_exercise_of_another_owner_is_not_found_and_is_not_deleted(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteExerciseRequestDTO(self::BETO, $press)));

        self::assertInstanceOf(ExerciseNotFoundException::class, $thrown);
        self::assertNotNull($this->exercises->findByIdAndOwner(ExerciseId::fromString($press), OwnerId::fromString(self::ANA)));
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    /** Un id mal escrito es un 404 antes de abrir la transacción. */
    #[Test]
    public function a_malformed_id_is_not_found(): void
    {
        $this->storeExercise(self::ANA, 'Press');

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteExerciseRequestDTO(self::ANA, 'no-es-un-uuid')));

        self::assertInstanceOf(ExerciseNotFoundException::class, $thrown);
        self::assertSame(1, $this->exercises->count());
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function a_failure_while_deleting_is_rolled_back_and_rethrown(): void
    {
        $this->exercises = new class extends InMemoryExerciseRepository {
            public function delete(Exercise $exercise): void
            {
                throw new RuntimeException('La base no respondió');
            }
        };
        $press = $this->storeExercise(self::ANA, 'Press');

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteExerciseRequestDTO(self::ANA, $press)));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    private function useCase(): DeleteExercise
    {
        return new DeleteExercise($this->exercises, $this->routines, $this->transaction);
    }
}
