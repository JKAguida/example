<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\DeleteExerciseRequestDTO;
use App\Training\Application\UseCase\DeleteExercise;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\OwnerId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Contracts\CatchesWhatIsThrown;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;

/**
 * Borrar un ejercicio. Todavía no hay rutinas: la regla "no se borra un ejercicio que está en alguna rutina"
 * (409) llega con ellas, en la entrega 2.
 */
#[CoversClass(DeleteExercise::class)]
#[UsesClass(DeleteExerciseRequestDTO::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(ExerciseNotFoundException::class)]
final class DeleteExerciseTest extends TestCase
{
    use CatchesWhatIsThrown;

    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    private InMemoryExerciseRepository $exercises;
    private TransactionManagerSpy $transaction;

    protected function setUp(): void
    {
        $this->exercises = new InMemoryExerciseRepository();
        $this->transaction = new TransactionManagerSpy();
    }

    #[Test]
    public function it_deletes_only_that_exercise(): void
    {
        $press = $this->store(self::ANA, 'Press');
        $this->store(self::ANA, 'Dominadas');

        (new DeleteExercise($this->exercises, $this->transaction))->execute(new DeleteExerciseRequestDTO(self::ANA, $press));

        self::assertNull($this->exercises->findByIdAndOwner(ExerciseId::fromString($press), OwnerId::fromString(self::ANA)));
        self::assertSame(1, $this->exercises->count());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** El IDOR: Beto manda el id de un ejercicio de Ana. Sale como si no existiera y el de Ana sigue ahí. */
    #[Test]
    public function the_exercise_of_another_owner_is_not_found_and_is_not_deleted(): void
    {
        $press = $this->store(self::ANA, 'Press');

        $thrown = $this->catchFrom(fn() => (new DeleteExercise($this->exercises, $this->transaction))->execute(new DeleteExerciseRequestDTO(self::BETO, $press)));

        self::assertInstanceOf(ExerciseNotFoundException::class, $thrown);
        self::assertNotNull($this->exercises->findByIdAndOwner(ExerciseId::fromString($press), OwnerId::fromString(self::ANA)));
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    /** Un id mal escrito es un 404 antes de abrir la transacción. */
    #[Test]
    public function a_malformed_id_is_not_found(): void
    {
        $this->store(self::ANA, 'Press');

        $thrown = $this->catchFrom(fn() => (new DeleteExercise($this->exercises, $this->transaction))->execute(new DeleteExerciseRequestDTO(self::ANA, 'no-es-un-uuid')));

        self::assertInstanceOf(ExerciseNotFoundException::class, $thrown);
        self::assertSame(1, $this->exercises->count());
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function a_failure_while_deleting_is_rolled_back_and_rethrown(): void
    {
        $exercises = new class extends InMemoryExerciseRepository {
            public function delete(Exercise $exercise): void
            {
                throw new RuntimeException('La base no respondió');
            }
        };
        $id = ExerciseId::generate();
        $exercises->save(Exercise::create($id, OwnerId::fromString(self::ANA), ExerciseName::create('Press'), null, null));

        $thrown = $this->catchFrom(fn() => (new DeleteExercise($exercises, $this->transaction))->execute(new DeleteExerciseRequestDTO(self::ANA, $id->value())));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    private function store(string $owner, string $name): string
    {
        $id = ExerciseId::generate();
        $this->exercises->save(Exercise::create($id, OwnerId::fromString($owner), ExerciseName::create($name), null, null));

        return $id->value();
    }
}
