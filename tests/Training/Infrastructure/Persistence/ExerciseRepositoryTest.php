<?php

declare(strict_types=1);

namespace Tests\Training\Infrastructure\Persistence;

use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Infrastructure\Bootstrap\EnvironmentLoader;
use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use App\Training\Infrastructure\Persistence\ExerciseRepository;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use Tests\Contracts\Training\Domain\Repository\ExerciseRepositoryContractTestCase;
use Tests\Support\Database\Rows;
use Tests\Support\Database\TestDatabase;

/**
 * El adaptador de MySQL de los ejercicios, contra la base de tests (ver TestDatabase).
 *
 * Hereda los casos del contrato, que pasa también el fake (InMemoryExerciseRepositoryTest), y añade lo que
 * solo hace MySQL: en qué columna queda cada dato, la clave foránea con users y la cascada al borrar la
 * cuenta, qué índice dispara el "nombre repetido" y qué pasa con una fila que no cumple las reglas.
 */
#[CoversClass(ExerciseRepository::class)]
#[UsesClass(Exercise::class)]
#[UsesClass(ExerciseId::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(ExerciseName::class)]
#[UsesClass(ExerciseNotes::class)]
#[UsesClass(VideoUrl::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(ExerciseNameAlreadyExistsException::class)]
#[UsesClass(EnvironmentLoader::class)]
final class ExerciseRepositoryTest extends ExerciseRepositoryContractTestCase
{
    private const COLUMNS = 'SELECT exerciseId, ownerId, name, notes, videoUrl, unilateral FROM training_exercises ORDER BY exerciseId';
    private const INSERT_ROW = 'INSERT INTO training_exercises (exerciseId, ownerId, name, notes, videoUrl) VALUES (:exerciseId, :ownerId, :name, :notes, :videoUrl)';
    private const NO_ACCOUNT = '019aff3e-8d4e-7f50-9b62-7d8e9fa0b1c2';

    private PDO $pdo;

    protected function createRepository(): ExerciseRepositoryInterface
    {
        $this->pdo = TestDatabase::withEmptyTables();

        return new ExerciseRepository($this->pdo);
    }

    protected function registerOwner(string $ownerId): void
    {
        Rows::user($this->pdo, $ownerId, $ownerId . '@example.com');
    }

    #[Test]
    public function it_writes_each_field_to_its_own_column_and_absent_ones_as_null(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press', "Línea 1\nLínea 2", 'https://example.com/v'));
        $this->exercises->save(self::exercise(self::DOMINADAS, self::BETO, 'Dominadas', unilateral: true));

        self::assertSame(
            [
                ['exerciseId' => self::PRESS, 'ownerId' => self::ANA, 'name' => 'Press', 'notes' => "Línea 1\nLínea 2", 'videoUrl' => 'https://example.com/v', 'unilateral' => '0'],
                ['exerciseId' => self::DOMINADAS, 'ownerId' => self::BETO, 'name' => 'Dominadas', 'notes' => null, 'videoUrl' => null, 'unilateral' => '1'],
            ],
            Rows::read($this->pdo, self::COLUMNS),
        );
    }

    /** El "nombre repetido" del contrato es, en MySQL, el índice único (ownerId, name), y no queda nada escrito. */
    #[Test]
    public function a_repeated_name_is_stopped_by_the_unique_key_and_the_pdo_error_is_not_chained(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));

        $thrown = $this->catchFrom(fn() => $this->exercises->save(self::exercise(self::DOMINADAS, self::ANA, 'press')));

        self::assertInstanceOf(ExerciseNameAlreadyExistsException::class, $thrown);
        // El mensaje de PDO copia el nombre, que lo escribió el usuario: no tiene que llegar al log.
        self::assertNull($thrown->getPrevious());
        self::assertStringNotContainsString('press', $thrown->getMessage());
        self::assertSame(1, Rows::count($this->pdo, 'training_exercises'));
    }

    /** Un ejercicio de alguien sin cuenta lo para la clave foránea: no se traduce, es un error de verdad. */
    #[Test]
    public function an_owner_without_an_account_is_stopped_by_the_foreign_key(): void
    {
        $thrown = $this->catchFrom(fn() => $this->exercises->save(self::exercise(self::PRESS, self::NO_ACCOUNT, 'Press')));

        self::assertInstanceOf(PDOException::class, $thrown);
        self::assertStringContainsString('FK_training_exercises_users', $thrown->getMessage());
        self::assertSame(0, Rows::count($this->pdo, 'training_exercises'));
    }

    /** Borrar la cuenta borra sus ejercicios, y solo los suyos. */
    #[Test]
    public function deleting_the_account_deletes_its_exercises(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));
        $this->exercises->save(self::exercise(self::DOMINADAS, self::BETO, 'Dominadas'));

        Rows::write($this->pdo, 'DELETE FROM users WHERE userId = :userId', ['userId' => self::ANA]);

        self::assertSame([['exerciseId' => self::DOMINADAS]], Rows::read($this->pdo, 'SELECT exerciseId FROM training_exercises'));
    }

    /** Una fila que no cumple las reglas del dominio es un dato corrupto (500), venga como venga la lectura. */
    #[Test]
    #[DataProvider('rowsThatBreakTheDomainRules')]
    public function a_stored_row_that_breaks_the_domain_rules_is_corrupted_data(string $column, ?string $value): void
    {
        $row = ['exerciseId' => self::PRESS, 'ownerId' => self::ANA, 'name' => 'Press', 'notes' => null, 'videoUrl' => null];
        $row[$column] = $value;
        Rows::write($this->pdo, self::INSERT_ROW, $row);

        $byId = $this->catchFrom(fn() => $this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA)));
        $list = $this->catchFrom(fn() => $this->exercises->findAllByOwner(OwnerId::fromString(self::ANA)));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $byId);
        self::assertInstanceOf(CorruptedPersistedDataException::class, $list);
    }

    /** @return array<string, array{string, ?string}> */
    public static function rowsThatBreakTheDomainRules(): array
    {
        return [
            'nombre vacío'               => ['name', ''],
            'nombre con salto de línea'  => ['name', "Press\nbanca"],
            'notas vacías'               => ['notes', ''],
            'enlace javascript:'         => ['videoUrl', 'javascript:alert(1)'],
        ];
    }

    /** Los ejercicios guardados antes de la migración 012 quedan bilaterales: es el valor por defecto de la columna. */
    #[Test]
    public function a_row_written_without_the_unilateral_column_comes_back_bilateral(): void
    {
        Rows::write($this->pdo, self::INSERT_ROW, ['exerciseId' => self::PRESS, 'ownerId' => self::ANA, 'name' => 'Press', 'notes' => null, 'videoUrl' => null]);

        self::assertFalse($this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA))?->isUnilateral());
    }

    /** TINYINT(1) admite otros números: solo 0 y 1 tienen sentido, lo demás es un dato corrupto. */
    #[Test]
    public function a_stored_unilateral_value_other_than_0_or_1_is_corrupted_data(): void
    {
        Rows::write($this->pdo, self::INSERT_ROW, ['exerciseId' => self::PRESS, 'ownerId' => self::ANA, 'name' => 'Press', 'notes' => null, 'videoUrl' => null]);
        Rows::write($this->pdo, 'UPDATE training_exercises SET unilateral = 2 WHERE exerciseId = :id', ['id' => self::PRESS]);

        $thrown = $this->catchFrom(fn() => $this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA)));

        self::assertInstanceOf(CorruptedPersistedDataException::class, $thrown);
    }

    /** Un id guardado que no es un UUIDv7 solo se puede buscar por el listado: ahí también es dato corrupto. */
    #[Test]
    public function a_stored_id_that_is_not_a_uuid_v7_is_corrupted_data(): void
    {
        Rows::write($this->pdo, self::INSERT_ROW, ['exerciseId' => '019aff3e-7c3d-4e4f-8a51-000000000001', 'ownerId' => self::ANA, 'name' => 'Press', 'notes' => null, 'videoUrl' => null]);

        $this->expectException(CorruptedPersistedDataException::class);

        $this->exercises->findAllByOwner(OwnerId::fromString(self::ANA));
    }
}
