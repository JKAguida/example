<?php

declare(strict_types=1);

namespace Tests\Contracts\Training\Domain\Repository;

use App\Training\Domain\Entity\Exercise;
use App\Training\Domain\Exception\ExerciseNameAlreadyExistsException;
use App\Training\Domain\Repository\ExerciseRepositoryInterface;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de ExerciseRepositoryInterface: los mismos casos contra el adaptador de MySQL
 * (ExerciseRepositoryTest) y contra el fake (InMemoryExerciseRepositoryTest).
 *
 * Lo que se fija: toda lectura es "de este dueño", el nombre no se repite entre los ejercicios de un dueño
 * (sin distinguir mayúsculas, sí tildes) y guardar un id que ya existe lo actualiza sin cambiarle el dueño.
 *
 * Diferencia conocida que no se prueba aquí: el orden del listado. MySQL ordena con la collation (una "É"
 * va junto a la "E") y el fake por bytes en minúsculas (la "é" va después de la "z"). Con nombres sin tildes
 * coinciden, y eso es lo que fija el contrato.
 */
abstract class ExerciseRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const PRESS = '019aff3e-7c3d-7e4f-8a51-000000000001';
    protected const DOMINADAS = '019aff3e-7c3d-7e4f-8a51-000000000002';
    protected const UNKNOWN = '019aff3e-7c3d-7e4f-8a51-000000000009';

    protected ExerciseRepositoryInterface $exercises;

    protected function setUp(): void
    {
        $this->exercises = $this->createRepository();
        $this->registerOwner(self::ANA);
        $this->registerOwner(self::BETO);
    }

    /** Un repositorio sin ningún ejercicio guardado. */
    abstract protected function createRepository(): ExerciseRepositoryInterface;

    /** Que el dueño exista donde haga falta (en MySQL, la clave foránea pide una fila en users). */
    abstract protected function registerOwner(string $ownerId): void;

    #[Test]
    public function it_finds_nothing_for_an_id_that_was_not_saved(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));

        self::assertNull($this->exercises->findByIdAndOwner(ExerciseId::fromString(self::UNKNOWN), OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function a_saved_exercise_comes_back_with_all_its_data(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press de banca', "Bajar en 3 s.\nNo rebotar.", 'https://example.com/press.gif'));

        $found = $this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA));

        self::assertNotNull($found);
        self::assertSame(self::PRESS, $found->id()->value());
        self::assertSame(self::ANA, $found->ownerId()->value());
        self::assertSame('Press de banca', $found->name()->value());
        self::assertSame("Bajar en 3 s.\nNo rebotar.", $found->notes()?->value());
        self::assertSame('https://example.com/press.gif', $found->videoUrl()?->value());
    }

    #[Test]
    public function a_saved_exercise_comes_back_bilateral_or_unilateral_as_it_was_saved(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));
        $this->exercises->save(self::exercise(self::DOMINADAS, self::ANA, 'Curl a una mano', unilateral: true));

        $press = $this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA));
        $curl = $this->exercises->findByIdAndOwner(ExerciseId::fromString(self::DOMINADAS), OwnerId::fromString(self::ANA));

        self::assertFalse($press?->isUnilateral());
        self::assertTrue($curl?->isUnilateral());
    }

    /** El listado y la búsqueda por ids (la que usan las rutinas) también lo traen. */
    #[Test]
    public function the_list_and_the_search_by_ids_bring_whether_it_is_unilateral(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Curl a una mano', unilateral: true));

        $listed = $this->exercises->findAllByOwner(OwnerId::fromString(self::ANA));
        $byIds = $this->exercises->findByIdsAndOwner([ExerciseId::fromString(self::PRESS)], OwnerId::fromString(self::ANA));

        self::assertTrue($listed[0]->isUnilateral());
        self::assertTrue($byIds[0]->isUnilateral());
    }

    /** Es editable: guardar el mismo id lo cambia, en los dos sentidos. */
    #[Test]
    public function saving_an_existing_id_changes_whether_it_is_unilateral(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Zancada'));
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Zancada', unilateral: true));
        self::assertTrue($this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA))?->isUnilateral());

        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Zancada', unilateral: false));
        self::assertFalse($this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA))?->isUnilateral());
    }

    #[Test]
    public function notes_and_link_come_back_absent_when_they_were_not_given(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));

        $found = $this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA));

        self::assertNotNull($found);
        self::assertNull($found->notes());
        self::assertNull($found->videoUrl());
    }

    /** El IDOR: con el id de un ejercicio de Ana, Beto no encuentra nada. */
    #[Test]
    public function another_owner_does_not_find_it(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));

        self::assertNull($this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::BETO)));
        self::assertSame([], $this->exercises->findAllByOwner(OwnerId::fromString(self::BETO)));
    }

    #[Test]
    public function the_list_has_only_the_exercises_of_the_owner_by_name_ignoring_case(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'curl'));
        $this->exercises->save(self::exercise(self::DOMINADAS, self::ANA, 'Banca'));
        $this->exercises->save(self::exercise(self::UNKNOWN, self::BETO, 'Abdominales'));

        self::assertSame(['Banca', 'curl'], self::names($this->exercises->findAllByOwner(OwnerId::fromString(self::ANA))));
    }

    #[Test]
    public function saving_an_existing_id_replaces_its_data_and_keeps_a_single_exercise(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press', 'Notas', 'https://example.com/viejo'));

        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press inclinado'));

        $list = $this->exercises->findAllByOwner(OwnerId::fromString(self::ANA));
        self::assertCount(1, $list);
        self::assertSame('Press inclinado', $list[0]->name()->value());
        self::assertNull($list[0]->notes());
        self::assertNull($list[0]->videoUrl());
    }

    /**
     * Un id guardado conserva su dueño aunque llegue con otro: el dueño no cambia nunca. Defensa en
     * profundidad, porque los casos de uso solo guardan lo que cargaron "de este dueño".
     */
    #[Test]
    public function saving_an_existing_id_never_moves_it_to_another_owner(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));

        $this->exercises->save(self::exercise(self::PRESS, self::BETO, 'Robado'));

        self::assertNull($this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::BETO)));
        self::assertNotNull($this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function a_new_exercise_with_a_name_the_owner_uses_in_another_case_is_rejected(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press de banca'));

        $thrown = $this->catchFrom(fn() => $this->exercises->save(self::exercise(self::DOMINADAS, self::ANA, 'PRESS DE BANCA')));

        self::assertInstanceOf(ExerciseNameAlreadyExistsException::class, $thrown);
        self::assertSame(['Press de banca'], self::names($this->exercises->findAllByOwner(OwnerId::fromString(self::ANA))));
    }

    #[Test]
    public function renaming_to_the_name_of_another_of_its_exercises_is_rejected(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));
        $this->exercises->save(self::exercise(self::DOMINADAS, self::ANA, 'Dominadas'));

        $thrown = $this->catchFrom(fn() => $this->exercises->save(self::exercise(self::DOMINADAS, self::ANA, 'press')));

        self::assertInstanceOf(ExerciseNameAlreadyExistsException::class, $thrown);
        self::assertSame(['Dominadas', 'Press'], self::names($this->exercises->findAllByOwner(OwnerId::fromString(self::ANA))));
    }

    #[Test]
    public function changing_only_the_case_of_its_own_name_is_allowed(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'press'));

        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));

        self::assertSame(['Press'], self::names($this->exercises->findAllByOwner(OwnerId::fromString(self::ANA))));
    }

    /** Las tildes sí cuentan: "Extension" y "Extensión" son dos ejercicios. */
    #[Test]
    public function names_that_differ_only_in_an_accent_are_different(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Extension'));
        $this->exercises->save(self::exercise(self::DOMINADAS, self::ANA, 'Extensión'));

        self::assertCount(2, $this->exercises->findAllByOwner(OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function another_owner_can_use_the_same_name(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));
        $this->exercises->save(self::exercise(self::DOMINADAS, self::BETO, 'Press'));

        self::assertSame(['Press'], self::names($this->exercises->findAllByOwner(OwnerId::fromString(self::BETO))));
    }

    #[Test]
    public function delete_removes_only_that_exercise(): void
    {
        $press = self::exercise(self::PRESS, self::ANA, 'Press');
        $this->exercises->save($press);
        $this->exercises->save(self::exercise(self::DOMINADAS, self::ANA, 'Dominadas'));

        $this->exercises->delete($press);

        self::assertSame(['Dominadas'], self::names($this->exercises->findAllByOwner(OwnerId::fromString(self::ANA))));
    }

    /** Defensa en profundidad, como en save(): un ejercicio que llega con otro dueño no se borra. */
    #[Test]
    public function delete_does_not_remove_an_exercise_of_another_owner(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));

        $this->exercises->delete(self::exercise(self::PRESS, self::BETO, 'Press'));

        self::assertNotNull($this->exercises->findByIdAndOwner(ExerciseId::fromString(self::PRESS), OwnerId::fromString(self::ANA)));
    }

    /** Para las entradas de una rutina: de la lista pedida vienen solo los del dueño; ni ajenos ni inexistentes. */
    #[Test]
    public function find_by_ids_returns_only_the_ones_of_the_owner(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));
        $this->exercises->save(self::exercise(self::DOMINADAS, self::BETO, 'Dominadas'));

        $found = $this->exercises->findByIdsAndOwner(
            [ExerciseId::fromString(self::PRESS), ExerciseId::fromString(self::DOMINADAS), ExerciseId::fromString(self::UNKNOWN)],
            OwnerId::fromString(self::ANA),
        );

        self::assertSame(['Press'], self::names($found));
        self::assertSame(self::ANA, $found[0]->ownerId()->value());
    }

    #[Test]
    public function find_by_ids_with_an_empty_list_returns_nothing(): void
    {
        $this->exercises->save(self::exercise(self::PRESS, self::ANA, 'Press'));

        self::assertSame([], $this->exercises->findByIdsAndOwner([], OwnerId::fromString(self::ANA)));
    }

    protected static function exercise(string $id, string $owner, string $name, ?string $notes = null, ?string $url = null, bool $unilateral = false): Exercise
    {
        return Exercise::reconstitute(
            ExerciseId::fromString($id),
            OwnerId::fromString($owner),
            ExerciseName::create($name),
            ExerciseNotes::fromOptional($notes),
            VideoUrl::fromOptional($url),
            $unilateral,
        );
    }

    /**
     * @param list<Exercise> $exercises
     * @return list<string>
     */
    protected static function names(array $exercises): array
    {
        return array_map(static fn(Exercise $e): string => $e->name()->value(), $exercises);
    }
}
