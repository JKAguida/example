<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\CreateRoutineRequestDTO;
use App\Training\Application\DTO\RoutineEntryRequestDTO;
use App\Training\Application\DTO\RoutineEntryResponseDTO;
use App\Training\Application\DTO\RoutineResponseDTO;
use App\Training\Application\Service\RoutineEntriesOfOwner;
use App\Training\Application\UseCase\CreateRoutine;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Entity\Routine;
use App\Training\Domain\Exception\RoutineNameAlreadyExistsException;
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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;
use Tests\Doubles\Training\Domain\Repository\InMemoryRoutineRepository;

#[CoversClass(CreateRoutine::class)]
#[CoversClass(RoutineEntriesOfOwner::class)]
#[CoversClass(RoutineResponseDTO::class)]
#[CoversClass(RoutineEntryResponseDTO::class)]
#[UsesClass(CreateRoutineRequestDTO::class)]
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
final class CreateRoutineTest extends RoutineUseCaseTestCase
{
    #[Test]
    public function it_creates_the_routine_of_the_requester_with_its_entries_in_order(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press', 'https://example.com/press.gif');
        $dominadas = $this->storeExercise(self::ANA, 'Dominadas');

        $created = $this->useCase()->execute(new CreateRoutineRequestDTO(self::ANA, '  Torso  ', [
            self::entry($dominadas, 3, 5, 5),
            self::entry($press, 4, 8, 12, 22.5),
        ]));

        $stored = $this->stored($created->id(), self::ANA);
        self::assertNotNull($stored);
        self::assertSame('Torso', $stored->name()->value());
        self::assertSame([[$dominadas, 3, 5, 5, null], [$press, 4, 8, 12, 2250]], self::describe($stored));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());

        self::assertSame('Torso', $created->name());
        $entries = $created->entries();
        self::assertSame(
            [[$dominadas, 'Dominadas', null, 3, 5, 5, null], [$press, 'Press', 'https://example.com/press.gif', 4, 8, 12, 22.5]],
            array_map(static fn(RoutineEntryResponseDTO $e) => [$e->exerciseId(), $e->exerciseName(), $e->exerciseVideoUrl(), $e->sets(), $e->repsMin(), $e->repsMax(), $e->weightKg()], $entries),
        );
    }

    /** Un mismo ejercicio puede ir en varias entradas (calentamiento y series fuertes). */
    #[Test]
    public function the_same_exercise_can_be_in_several_entries(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');

        $created = $this->useCase()->execute(new CreateRoutineRequestDTO(self::ANA, 'Pecho', [self::entry($press, 1, 15, 15, 20), self::entry($press, 4, 6, 8, 60)]));

        self::assertCount(2, $created->entries());
        self::assertSame(1, $this->routines->count());
    }

    /**
     * El ejercicio de otro usuario y uno que no existe salen igual, como un dato inválido (400): no se revela
     * que un id es de otro. Se mira dentro de la transacción y no se guarda nada.
     */
    #[Test]
    #[DataProvider('foreignOrUnknownExercise')]
    public function an_exercise_that_is_not_of_the_requester_is_client_input(string $whose): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $other = $whose === 'ajeno' ? $this->storeExercise(self::BETO, 'Remo') : ExerciseId::generate()->value();

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new CreateRoutineRequestDTO(self::ANA, 'Torso', [self::entry($press), self::entry($other)])));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame(0, $this->routines->count());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    /** @return array<string, array{string}> */
    public static function foreignOrUnknownExercise(): array
    {
        return ['de otro usuario' => ['ajeno'], 'que no existe' => ['inexistente']];
    }

    /** Lo que se puede validar sin la base se valida antes de abrir la transacción. */
    #[Test]
    #[DataProvider('invalidRequests')]
    public function invalid_data_is_client_input_before_the_transaction(string $name, int $entries, int $sets, string $exerciseId): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $list = array_fill(0, $entries, self::entry($exerciseId === 'press' ? $press : $exerciseId, $sets));

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new CreateRoutineRequestDTO(self::ANA, $name, $list)));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    /** @return array<string, array{string, int, int, string}> nombre, cuántas entradas, series, ejercicio */
    public static function invalidRequests(): array
    {
        return [
            'nombre vacío'               => ['  ', 1, 3, 'press'],
            'sin entradas'               => ['Torso', 0, 3, 'press'],
            '31 entradas'                => ['Torso', 31, 3, 'press'],
            'series fuera de rango'      => ['Torso', 1, 0, 'press'],
            'id de ejercicio mal escrito' => ['Torso', 1, 3, 'no-es-un-uuid'],
        ];
    }

    #[Test]
    public function a_name_the_requester_already_uses_is_rejected_and_rolled_back(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $this->storeRoutine(self::ANA, 'Torso', [$press]);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new CreateRoutineRequestDTO(self::ANA, 'TORSO', [self::entry($press)])));

        self::assertInstanceOf(RoutineNameAlreadyExistsException::class, $thrown);
        self::assertSame(1, $this->routines->count());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    #[Test]
    public function a_failure_while_saving_is_rolled_back_and_rethrown(): void
    {
        $press = $this->storeExercise(self::ANA, 'Press');
        $this->routines = new class extends InMemoryRoutineRepository {
            public function save(Routine $routine): void
            {
                throw new RuntimeException('La base no respondió');
            }
        };

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new CreateRoutineRequestDTO(self::ANA, 'Torso', [self::entry($press)])));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    private function useCase(): CreateRoutine
    {
        return new CreateRoutine($this->routines, new RoutineEntriesOfOwner($this->exercises), $this->transaction);
    }
}
