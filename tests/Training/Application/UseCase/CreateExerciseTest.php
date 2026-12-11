<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\CreateExerciseRequestDTO;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Application\UseCase\CreateExercise;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;
use Tests\Shared\Domain\ValueObject\UUIDv7Test;

/** Alta de un ejercicio en "mis ejercicios". El dueño sale del access token, nunca del cuerpo. */
#[CoversClass(CreateExercise::class)]
#[UsesClass(CreateExerciseRequestDTO::class)]
#[UsesClass(ExerciseResponseDTO::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(ExerciseNotes::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(UUIDv7::class)]
final class CreateExerciseTest extends TestCase
{
    use CatchesWhatIsThrown;

    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    private InMemoryExerciseRepository $exercises;
    private TransactionManagerSpy $transaction;
    private CreateExercise $createExercise;

    protected function setUp(): void
    {
        $this->exercises = new InMemoryExerciseRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->createExercise = new CreateExercise($this->exercises, $this->transaction);
    }

    #[Test]
    public function it_stores_the_exercise_for_its_owner_and_returns_it(): void
    {
        $created = $this->createExercise->execute(new CreateExerciseRequestDTO(self::ANA, ' Press de banca ', "Bajar en 3 s.\r\nNo rebotar.", 'https://example.com/press.gif', false));

        self::assertMatchesRegularExpression(UUIDv7Test::VERSION_7, $created->id());
        self::assertSame('Press de banca', $created->name());
        self::assertSame("Bajar en 3 s.\nNo rebotar.", $created->notes());
        self::assertSame('https://example.com/press.gif', $created->videoUrl());

        $stored = $this->exercises->findByIdAndOwner(ExerciseId::fromString($created->id()), OwnerId::fromString(self::ANA));
        self::assertNotNull($stored);
        self::assertSame('Press de banca', $stored->name()->value());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function it_stores_and_returns_whether_the_exercise_is_unilateral(): void
    {
        $curl = $this->createExercise->execute(new CreateExerciseRequestDTO(self::ANA, 'Curl a una mano', null, null, true));
        $press = $this->createExercise->execute(new CreateExerciseRequestDTO(self::ANA, 'Press', null, null, false));

        self::assertTrue($curl->unilateral());
        self::assertFalse($press->unilateral());
        self::assertTrue($this->exercises->findByIdAndOwner(ExerciseId::fromString($curl->id()), OwnerId::fromString(self::ANA))?->isUnilateral());
        self::assertFalse($this->exercises->findByIdAndOwner(ExerciseId::fromString($press->id()), OwnerId::fromString(self::ANA))?->isUnilateral());
    }

    #[Test]
    public function blank_notes_and_link_are_stored_as_absent(): void
    {
        $created = $this->createExercise->execute(new CreateExerciseRequestDTO(self::ANA, 'Dominadas', '  ', null, false));

        self::assertNull($created->notes());
        self::assertNull($created->videoUrl());
    }

    /** Un dato inválido sale como 400 antes de abrir la transacción, y no se guarda nada. */
    #[Test]
    public function an_invalid_field_is_client_input_and_nothing_is_stored(): void
    {
        $thrown = $this->catchFrom(fn() => $this->createExercise->execute(
            new CreateExerciseRequestDTO(self::ANA, 'Press', null, 'javascript:alert(1)', false),
        ));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame(0, $this->exercises->count());
        self::assertSame([], $this->transaction->calls());
    }

    #[Test]
    public function a_name_the_owner_already_uses_is_rejected_and_rolled_back(): void
    {
        $this->createExercise->execute(new CreateExerciseRequestDTO(self::ANA, 'Press de banca', null, null, false));

        $thrown = $this->catchFrom(fn() => $this->createExercise->execute(
            new CreateExerciseRequestDTO(self::ANA, 'PRESS DE BANCA', null, null, false),
        ));

        self::assertInstanceOf(ExerciseNameAlreadyExistsException::class, $thrown);
        self::assertSame(1, $this->exercises->count());
        self::assertSame(['begin', 'commit', 'begin', 'rollback'], $this->transaction->calls());
    }

    /** Los nombres son únicos por dueño, no en toda la app. */
    #[Test]
    public function another_owner_can_use_the_same_name(): void
    {
        $this->createExercise->execute(new CreateExerciseRequestDTO(self::ANA, 'Press de banca', null, null, false));
        $this->createExercise->execute(new CreateExerciseRequestDTO(self::BETO, 'Press de banca', null, null, false));

        self::assertCount(1, $this->exercises->findAllByOwner(OwnerId::fromString(self::BETO)));
        self::assertCount(1, $this->exercises->findAllByOwner(OwnerId::fromString(self::ANA)));
    }
}
