<?php

declare(strict_types=1);

namespace Tests\Training\Application\UseCase;

use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Training\Application\DTO\ExerciseResponseDTO;
use App\Training\Application\DTO\UpdateExerciseRequestDTO;
use App\Training\Application\UseCase\UpdateExercise;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Training\Domain\Exception\ExerciseNotFoundException;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;
use Tests\Doubles\Training\Domain\Repository\InMemoryExerciseRepository;

/**
 * Cambiar un ejercicio: el formulario manda los tres datos y sustituyen a los guardados. El id llega del
 * cliente; si no es de un ejercicio de quien lo pide (ajeno, inexistente o mal escrito) sale 404 y no
 * cambia nada.
 */
#[CoversClass(UpdateExercise::class)]
#[UsesClass(UpdateExerciseRequestDTO::class)]
#[UsesClass(ExerciseResponseDTO::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(ExerciseNotes::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(ExerciseNotFoundException::class)]
final class UpdateExerciseTest extends TestCase
{
    use CatchesWhatIsThrown;

    private const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    private const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';

    private InMemoryExerciseRepository $exercises;
    private TransactionManagerSpy $transaction;
    private UpdateExercise $updateExercise;

    protected function setUp(): void
    {
        $this->exercises = new InMemoryExerciseRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->updateExercise = new UpdateExercise($this->exercises, $this->transaction);
    }

    #[Test]
    public function it_replaces_the_data_and_returns_the_exercise(): void
    {
        $id = $this->store(self::ANA, 'Press', 'Notas viejas', 'https://example.com/viejo');

        $updated = $this->updateExercise->execute(new UpdateExerciseRequestDTO(self::ANA, $id, 'Press inclinado', '', 'https://example.com/nuevo', false));

        self::assertSame($id, $updated->id());
        self::assertSame('Press inclinado', $updated->name());
        self::assertNull($updated->notes());
        $stored = $this->stored(self::ANA, $id);
        self::assertSame('Press inclinado', $stored->name()->value());
        self::assertNull($stored->notes());
        self::assertSame('https://example.com/nuevo', $stored->videoUrl()?->value());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** Es editable en los dos sentidos: lo guardado y lo devuelto cambian. */
    #[Test]
    #[DataProvider('unilateralChanges')]
    public function it_changes_whether_the_exercise_is_unilateral(bool $before, bool $after): void
    {
        $id = $this->store(self::ANA, 'Zancada', null, null, $before);

        $updated = $this->updateExercise->execute(new UpdateExerciseRequestDTO(self::ANA, $id, 'Zancada', null, null, $after));

        self::assertSame($after, $updated->unilateral());
        self::assertSame($after, $this->stored(self::ANA, $id)->isUnilateral());
    }

    /** @return array<string, array{bool, bool}> */
    public static function unilateralChanges(): array
    {
        return [
            'de bilateral a unilateral' => [false, true],
            'de unilateral a bilateral' => [true, false],
        ];
    }

    /** Cambiar solo las mayúsculas del propio nombre no choca consigo mismo. */
    #[Test]
    public function it_can_change_only_the_case_of_its_own_name(): void
    {
        $id = $this->store(self::ANA, 'press de banca', null, null);

        $this->updateExercise->execute(new UpdateExerciseRequestDTO(self::ANA, $id, 'Press de banca', null, null, false));

        self::assertSame('Press de banca', $this->stored(self::ANA, $id)->name()->value());
    }

    #[Test]
    public function a_name_of_another_of_its_exercises_is_rejected_and_rolled_back(): void
    {
        $this->store(self::ANA, 'Dominadas', null, null);
        $id = $this->store(self::ANA, 'Press', null, null);

        $thrown = $this->catchFrom(fn() => $this->updateExercise->execute(new UpdateExerciseRequestDTO(self::ANA, $id, 'dominadas', null, null, false)));

        self::assertInstanceOf(ExerciseNameAlreadyExistsException::class, $thrown);
        self::assertSame('Press', $this->stored(self::ANA, $id)->name()->value());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
    }

    /** El IDOR: Beto manda el id de un ejercicio de Ana. Sale como si no existiera y el de Ana no cambia. */
    #[Test]
    public function the_exercise_of_another_owner_is_not_found_and_stays_as_it_was(): void
    {
        $id = $this->store(self::ANA, 'Press', 'Notas de Ana', null);

        $thrown = $this->catchFrom(fn() => $this->updateExercise->execute(new UpdateExerciseRequestDTO(self::BETO, $id, 'Robado', null, null, false)));

        self::assertInstanceOf(ExerciseNotFoundException::class, $thrown);
        $stored = $this->stored(self::ANA, $id);
        self::assertSame('Press', $stored->name()->value());
        self::assertSame('Notas de Ana', $stored->notes()?->value());
        self::assertNull($this->exercises->findByIdAndOwner(ExerciseId::fromString($id), OwnerId::fromString(self::BETO)));
    }

    /** Un id que no existe o que no es un UUIDv7 bien escrito es un 404, no un 500 de dato corrupto. */
    #[Test]
    #[DataProvider('idsThatAreNotExercises')]
    public function an_id_that_is_not_an_exercise_is_not_found(string $id): void
    {
        $this->store(self::ANA, 'Press', null, null);

        $thrown = $this->catchFrom(fn() => $this->updateExercise->execute(new UpdateExerciseRequestDTO(self::ANA, $id, 'Otro', null, null, false)));

        self::assertInstanceOf(ExerciseNotFoundException::class, $thrown);
        self::assertSame(1, $this->exercises->count());
    }

    /** @return array<string, array{string}> */
    public static function idsThatAreNotExercises(): array
    {
        return [
            'no existe'      => ['019aff3e-7c3d-7e4f-8a51-6c7d8e9fa0b1'],
            'mal escrito'    => ['no-es-un-uuid'],
            'en mayúsculas'  => ['019AFF3E-7C3D-7E4F-8A51-6C7D8E9FA0B1'],
            'vacío'          => [''],
        ];
    }

    /** Los datos se validan antes de buscar nada: un dato inválido no abre la transacción. */
    #[Test]
    public function an_invalid_field_is_client_input_and_nothing_changes(): void
    {
        $id = $this->store(self::ANA, 'Press', null, null);

        $thrown = $this->catchFrom(fn() => $this->updateExercise->execute(new UpdateExerciseRequestDTO(self::ANA, $id, '   ', null, null, false)));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame('Press', $this->stored(self::ANA, $id)->name()->value());
        self::assertSame([], $this->transaction->calls());
    }

    private function store(string $owner, string $name, ?string $notes, ?string $url, bool $unilateral = false): string
    {
        $id = ExerciseId::generate();
        $this->exercises->save(Exercise::create($id, OwnerId::fromString($owner), ExerciseName::create($name), ExerciseNotes::fromOptional($notes), VideoUrl::fromOptional($url), $unilateral));

        return $id->value();
    }

    private function stored(string $owner, string $id): Exercise
    {
        $stored = $this->exercises->findByIdAndOwner(ExerciseId::fromString($id), OwnerId::fromString($owner));
        self::assertNotNull($stored);

        return $stored;
    }
}
