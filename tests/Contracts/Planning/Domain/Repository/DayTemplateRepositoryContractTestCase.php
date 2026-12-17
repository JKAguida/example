<?php

declare(strict_types=1);

namespace Tests\Contracts\Planning\Domain\Repository;

use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException;
use App\Planning\Domain\Repository\DayTemplateRepositoryInterface;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Contracts\CatchesWhatIsThrown;

/**
 * Contrato de DayTemplateRepositoryInterface: los mismos casos contra el adaptador de MySQL (DayTemplateRepositoryTest)
 * y contra el fake (InMemoryDayTemplateRepositoryTest).
 *
 * Lo que se fija: toda lectura es "de este dueño"; la plantilla vuelve entera, con los ids de sus actividades; guardar
 * un id que ya existe cambia el nombre y sustituye la lista sin cambiar el dueño; y el nombre no se repite entre las
 * plantillas de un dueño (sin distinguir mayúsculas). El bloqueo lo prueba solo el adaptador.
 *
 * El orden del listado solo se fija con nombres sin tildes: MySQL las ordena por su letra y el fake no.
 */
abstract class DayTemplateRepositoryContractTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const OFICINA = '019aff3e-7c3d-7e4f-8a51-0000000000a1';
    protected const CASA = '019aff3e-7c3d-7e4f-8a51-0000000000a2';
    protected const DE_BETO = '019aff3e-7c3d-7e4f-8a51-0000000000a3';
    protected const UNKNOWN = '019aff3e-7c3d-7e4f-8a51-0000000000a9';
    protected const ACT_1 = '019aff3e-7c3d-7e4f-8a51-000000000001';
    protected const ACT_2 = '019aff3e-7c3d-7e4f-8a51-000000000002';
    protected const ACT_3 = '019aff3e-7c3d-7e4f-8a51-000000000003';
    protected const ACT_4 = '019aff3e-7c3d-7e4f-8a51-000000000004';

    protected DayTemplateRepositoryInterface $templates;

    protected function setUp(): void
    {
        $this->templates = $this->createRepository();
        $this->registerOwner(self::ANA);
        $this->registerOwner(self::BETO);
    }

    /** Un repositorio sin ninguna plantilla guardada. */
    abstract protected function createRepository(): DayTemplateRepositoryInterface;

    /** Que el dueño exista donde haga falta (en MySQL, la clave foránea pide una fila en users). */
    abstract protected function registerOwner(string $ownerId): void;

    #[Test]
    public function it_finds_nothing_for_an_id_that_was_not_saved(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));

        self::assertNull($this->find(self::UNKNOWN, self::ANA));
    }

    #[Test]
    public function a_saved_template_comes_back_with_all_the_details_of_its_activities(): void
    {
        $this->templates->save(DayTemplate::reconstitute(
            DayTemplateId::fromString(self::OFICINA),
            OwnerId::fromString(self::ANA),
            DayTemplateName::create('Día de oficina'),
            TemplateActivities::fromStored([
                new TemplateActivity(TemplateActivityId::fromString(self::ACT_1), new ActivityDetails(
                    ActivityTitle::create('Dormir'), ActivityNotes::create("Sin pantallas\nNi café"), TimeSlot::create('23:00', '07:00'), ActivityColor::Blue,
                )),
                new TemplateActivity(TemplateActivityId::fromString(self::ACT_2), new ActivityDetails(
                    ActivityTitle::create('Cenar'), null, TimeSlot::create('21:30', '00:00'), ActivityColor::Orange,
                )),
                new TemplateActivity(TemplateActivityId::fromString(self::ACT_3), new ActivityDetails(
                    ActivityTitle::create('Comprar pan 🥖'), null, null, ActivityColor::Gray,
                )),
            ]),
        ));

        $found = $this->find(self::OFICINA, self::ANA);

        self::assertNotNull($found);
        self::assertSame(self::OFICINA, $found->id()->value());
        self::assertSame(self::ANA, $found->ownerId()->value());
        self::assertSame('Día de oficina', $found->name()->value());
        self::assertSame(
            [
                [self::ACT_3, 'Comprar pan 🥖', null, null, null, 'gray'],
                [self::ACT_2, 'Cenar', null, '21:30', '00:00', 'orange'],
                [self::ACT_1, 'Dormir', "Sin pantallas\nNi café", '23:00', '07:00', 'blue'],
            ],
            self::describe($found),
        );
    }

    #[Test]
    public function another_owner_does_not_find_it(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));

        self::assertNull($this->find(self::OFICINA, self::BETO));
    }

    #[Test]
    public function the_list_has_only_the_templates_of_the_owner_by_name_ignoring_case_with_their_activities(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'oficina', [self::ACT_1 => 'Trabajar', self::ACT_2 => 'Comer fuera']));
        $this->templates->save(self::template(self::CASA, self::ANA, 'Casa', [self::ACT_3 => 'Limpiar']));
        $this->templates->save(self::template(self::DE_BETO, self::BETO, 'Campo', [self::ACT_4 => 'Pasear']));

        $mine = $this->templates->findAllByOwner(OwnerId::fromString(self::ANA));

        self::assertSame(['Casa', 'oficina'], self::names($mine));
        self::assertSame([self::ACT_3 => 'Limpiar'], self::titles($mine[0]));
        self::assertSame([self::ACT_2 => 'Comer fuera', self::ACT_1 => 'Trabajar'], self::titles($mine[1]));
    }

    #[Test]
    public function without_templates_the_list_is_empty(): void
    {
        self::assertSame([], $this->templates->findAllByOwner(OwnerId::fromString(self::ANA)));
    }

    #[Test]
    public function the_names_are_those_of_the_owner_by_id(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar', self::ACT_2 => 'Comer']));
        $this->templates->save(self::template(self::CASA, self::ANA, 'Casa', [self::ACT_3 => 'Limpiar']));
        $this->templates->save(self::template(self::DE_BETO, self::BETO, 'Campo', [self::ACT_4 => 'Pasear']));

        $names = array_map(static fn(DayTemplateName $n) => $n->value(), $this->templates->findNamesByOwner(OwnerId::fromString(self::ANA)));
        ksort($names);

        self::assertSame([self::OFICINA => 'Oficina', self::CASA => 'Casa'], $names);
        self::assertSame([], $this->templates->findNamesByOwner(OwnerId::fromString(self::UNKNOWN)));
    }

    #[Test]
    public function saving_an_existing_id_renames_it_and_replaces_the_list_keeping_the_ids_that_stay(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar', self::ACT_2 => 'Comer']));

        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina (verano)', [self::ACT_2 => 'Comer en casa', self::ACT_3 => 'Nadar']));

        $found = $this->find(self::OFICINA, self::ANA);
        self::assertNotNull($found);
        self::assertSame('Oficina (verano)', $found->name()->value());
        self::assertSame([self::ACT_2 => 'Comer en casa', self::ACT_3 => 'Nadar'], self::titles($found));
        self::assertCount(1, $this->templates->findAllByOwner(OwnerId::fromString(self::ANA)));
    }

    /** Al editar, una actividad puede perder sus notas y su hora, y cambiar de color. */
    #[Test]
    public function every_detail_of_an_activity_that_stays_is_replaced(): void
    {
        $save = fn(ActivityDetails $details) => $this->templates->save(DayTemplate::reconstitute(
            DayTemplateId::fromString(self::OFICINA),
            OwnerId::fromString(self::ANA),
            DayTemplateName::create('Oficina'),
            TemplateActivities::fromStored([new TemplateActivity(TemplateActivityId::fromString(self::ACT_1), $details)]),
        ));
        $save(new ActivityDetails(ActivityTitle::create('Comer'), ActivityNotes::create('Con Beto'), TimeSlot::create('14:00', '15:00'), ActivityColor::Red));

        $save(new ActivityDetails(ActivityTitle::create('Cenar'), null, null, ActivityColor::Teal));

        $found = $this->find(self::OFICINA, self::ANA);
        self::assertNotNull($found);
        self::assertSame([[self::ACT_1, 'Cenar', null, null, null, 'teal']], self::describe($found));
    }

    /** Defensa en profundidad: aunque llegue con otro dueño, una plantilla guardada conserva el suyo. */
    #[Test]
    public function saving_an_existing_id_never_moves_it_to_another_owner(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));

        $this->templates->save(self::template(self::OFICINA, self::BETO, 'Robada', [self::ACT_1 => 'Trabajar']));

        self::assertNull($this->find(self::OFICINA, self::BETO));
        self::assertNotNull($this->find(self::OFICINA, self::ANA));
    }

    #[Test]
    public function a_new_template_with_a_name_the_owner_uses_in_another_case_is_rejected_and_not_saved(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));

        $thrown = $this->catchFrom(fn() => $this->templates->save(self::template(self::CASA, self::ANA, 'OFICINA', [self::ACT_2 => 'Limpiar'])));

        self::assertInstanceOf(DayTemplateNameAlreadyExistsException::class, $thrown);
        self::assertNull($this->find(self::CASA, self::ANA));
    }

    #[Test]
    public function renaming_to_the_name_of_another_of_its_templates_is_rejected(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));
        $this->templates->save(self::template(self::CASA, self::ANA, 'Casa', [self::ACT_2 => 'Limpiar']));

        $thrown = $this->catchFrom(fn() => $this->templates->save(self::template(self::CASA, self::ANA, 'oficina', [self::ACT_2 => 'Limpiar'])));

        self::assertInstanceOf(DayTemplateNameAlreadyExistsException::class, $thrown);
    }

    #[Test]
    public function changing_only_the_case_an_accent_and_another_owner_are_not_a_repeated_name(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Dia libre', [self::ACT_1 => 'Pasear']));

        $this->templates->save(self::template(self::OFICINA, self::ANA, 'DIA LIBRE', [self::ACT_1 => 'Pasear']));
        $this->templates->save(self::template(self::CASA, self::ANA, 'Día libre', [self::ACT_2 => 'Leer']));
        $this->templates->save(self::template(self::DE_BETO, self::BETO, 'Dia libre', [self::ACT_3 => 'Nadar']));

        self::assertSame('DIA LIBRE', $this->find(self::OFICINA, self::ANA)?->name()->value());
        self::assertSame('Día libre', $this->find(self::CASA, self::ANA)?->name()->value());
        self::assertSame('Dia libre', $this->find(self::DE_BETO, self::BETO)?->name()->value());
    }

    #[Test]
    public function delete_removes_only_that_template_and_not_one_of_another_owner(): void
    {
        $this->templates->save(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));
        $this->templates->save(self::template(self::CASA, self::ANA, 'Casa', [self::ACT_2 => 'Limpiar']));

        $this->templates->delete(self::template(self::OFICINA, self::ANA, 'Oficina', [self::ACT_1 => 'Trabajar']));
        $this->templates->delete(self::template(self::CASA, self::BETO, 'Casa', [self::ACT_2 => 'Limpiar']));

        self::assertSame(['Casa'], self::names($this->templates->findAllByOwner(OwnerId::fromString(self::ANA))));
    }

    protected function find(string $id, string $owner): ?DayTemplate
    {
        return $this->templates->findByIdAndOwnerForUpdate(DayTemplateId::fromString($id), OwnerId::fromString($owner));
    }

    /** @param non-empty-array<string, string> $titles título de cada actividad, por su id; sin hora */
    protected static function template(string $id, string $owner, string $name, array $titles): DayTemplate
    {
        $activities = [];
        foreach ($titles as $activityId => $title) {
            $activities[] = new TemplateActivity(
                TemplateActivityId::fromString($activityId),
                new ActivityDetails(ActivityTitle::create($title), null, null, ActivityColor::Green),
            );
        }

        return DayTemplate::reconstitute(
            DayTemplateId::fromString($id),
            OwnerId::fromString($owner),
            DayTemplateName::create($name),
            TemplateActivities::fromStored($activities),
        );
    }

    /** @return array<string, string> título de cada actividad, por su id y en orden */
    protected static function titles(DayTemplate $template): array
    {
        return array_column(self::describe($template), 1, 0);
    }

    /**
     * @param list<DayTemplate> $templates
     *
     * @return list<string>
     */
    private static function names(array $templates): array
    {
        return array_map(static fn(DayTemplate $t) => $t->name()->value(), $templates);
    }

    /** @return list<array{string, string, ?string, ?string, ?string, string}> id, título, notas, inicio, fin y color */
    private static function describe(DayTemplate $template): array
    {
        return array_map(static fn(TemplateActivity $a) => [
            $a->id()->value(),
            $a->details()->title()->value(),
            $a->details()->notes()?->value(),
            $a->details()->timeSlot()?->start(),
            $a->details()->timeSlot()?->end(),
            $a->details()->color()->value,
        ], $template->activities()->all());
    }
}
