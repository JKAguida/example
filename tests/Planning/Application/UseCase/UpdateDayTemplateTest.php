<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Application\DTO\DayTemplateResponseDTO;
use App\Planning\Application\DTO\TemplateActivityRequestDTO;
use App\Planning\Application\DTO\TemplateActivityResponseDTO;
use App\Planning\Application\DTO\UpdateDayTemplateRequestDTO;
use App\Planning\Application\Service\ActivityDetailsFromRequest;
use App\Planning\Application\UseCase\UpdateDayTemplate;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Events\DayTemplateUpdated;
use App\Planning\Domain\Exception\DayTemplateNameAlreadyExistsException;
use App\Planning\Domain\Exception\DayTemplateNotFoundException;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityNotes;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Planning\Domain\ValueObject\TemplateActivities;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Planning\Domain\ValueObject\TemplateActivityDraft;
use App\Planning\Domain\ValueObject\TemplateActivityId;
use App\Planning\Domain\ValueObject\TimeSlot;
use App\Shared\Domain\Event\DomainEventInterface;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\ValueObject\UUIDv7;
use App\Shared\Domain\ValueObject\UserTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;
use Tests\Doubles\Shared\Application\Port\EventDispatcherSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/**
 * Editar una plantilla: se manda entera y sustituye a la guardada. Las actividades que ya estaban conservan su id. Al
 * terminar sale DayTemplateUpdated, con el que se actualizan los días.
 */
#[CoversClass(UpdateDayTemplate::class)]
#[CoversClass(UpdateDayTemplateRequestDTO::class)]
#[CoversClass(TemplateActivityRequestDTO::class)]
#[UsesClass(DayTemplateResponseDTO::class)]
#[UsesClass(TemplateActivityResponseDTO::class)]
#[UsesClass(ActivityRequestDTO::class)]
#[UsesClass(ActivityDetailsFromRequest::class)]
#[UsesClass(DayTemplate::class)]
#[UsesClass(ActivityColor::class)]
#[UsesClass(ActivityDetails::class)]
#[UsesClass(ActivityNotes::class)]
#[UsesClass(ActivityTitle::class)]
#[UsesClass(DayTemplateId::class)]
#[UsesClass(DayTemplateName::class)]
#[UsesClass(OwnerId::class)]
#[UsesClass(TemplateActivities::class)]
#[UsesClass(TemplateActivity::class)]
#[UsesClass(TemplateActivityId::class)]
#[UsesClass(TimeSlot::class)]
#[UsesClass(UUIDv7::class)]
#[UsesClass(TemplateActivityDraft::class)]
#[UsesClass(PlanDate::class)]
#[UsesClass(UserTimeZone::class)]
#[UsesClass(DayTemplateUpdated::class)]
#[UsesClass(DayTemplateNotFoundException::class)]
#[UsesClass(DayTemplateNameAlreadyExistsException::class)]
final class UpdateDayTemplateTest extends DayTemplateUseCaseTestCase
{
    #[Test]
    public function it_replaces_the_template_keeping_the_ids_that_stay(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar', 'Comer']);
        $ids = $this->activityIds($id, self::ANA);

        $updated = $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, $id, 'Oficina (verano)', [
            self::item('Trabajar menos', $ids['Trabajar'], '08:00', '15:00'),
            self::item('Nadar'),
        ], self::ZONE));

        $stored = $this->stored($id, self::ANA);
        self::assertNotNull($stored);
        self::assertSame('Oficina (verano)', $stored->name()->value());
        self::assertSame([['Nadar', null, null, null, 'blue'], ['Trabajar menos', null, '08:00', '15:00', 'blue']], self::describe($stored));
        $now = $this->activityIds($id, self::ANA);
        self::assertSame($ids['Trabajar'], $now['Trabajar menos']);
        self::assertNotContains($now['Nadar'], $ids);
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertSame([$id, 'Oficina (verano)'], [$updated->id(), $updated->name()]);
        self::assertSame([$now['Nadar'], $now['Trabajar menos']], array_map(static fn(TemplateActivityResponseDTO $a) => $a->id(), $updated->activities()));
    }

    #[Test]
    public function it_announces_the_change_once_with_the_owner_and_the_template(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);

        $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, $id, 'Oficina', [self::item('Comer')], self::ZONE));

        self::assertCount(1, $this->events->dispatched());
        $event = $this->events->dispatched()[0];
        self::assertInstanceOf(DayTemplateUpdated::class, $event);
        self::assertSame([self::ANA, $id], [$event->ownerId()->value(), $event->templateId()->value()]);
    }

    /**
     * "Hoy" es el de la zona que manda el navegador. Estas dos zonas están a 26 horas: nunca es el mismo día en las dos,
     * así que al menos una no coincide con la fecha del servidor, sea la hora que sea.
     */
    #[Test]
    #[DataProvider('farApartZones')]
    public function the_event_carries_the_date_it_is_in_the_zone_of_the_browser(string $zone): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);
        $before = self::dateIn($zone);

        $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, $id, 'Oficina', [self::item('Comer')], $zone));

        $event = $this->events->dispatched()[0] ?? null;
        self::assertInstanceOf(DayTemplateUpdated::class, $event);
        self::assertContains($event->today()->value(), [$before, self::dateIn($zone)]);
    }

    /** @return array<string, array{string}> */
    public static function farApartZones(): array
    {
        return ['UTC+14' => ['Pacific/Kiritimati'], 'UTC-12' => ['Etc/GMT+12']];
    }

    /** Un efecto que no se puede deshacer va después del commit. */
    #[Test]
    public function the_event_goes_out_after_the_commit(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);
        $this->events = new class($this->transaction) extends EventDispatcherSpy {
            /** @var list<string> */
            public array $transactionAtDispatch = [];

            public function __construct(private readonly TransactionManagerSpy $transaction)
            {
            }

            public function dispatch(DomainEventInterface $event): void
            {
                $this->transactionAtDispatch = $this->transaction->calls();
            }
        };

        $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, $id, 'Oficina', [self::item('Comer')], self::ZONE));

        self::assertSame(['begin', 'commit'], $this->events->transactionAtDispatch);
    }

    /** El error sale (500) pero la plantilla ya está guardada: no se deshace ni se pide un rollback. */
    #[Test]
    public function if_a_listener_fails_the_error_goes_up_with_the_template_already_saved(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);
        $this->events = self::failingDispatcher();

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, $id, 'Casa', [self::item('Comer')], self::ZONE)));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertSame('Casa', $this->stored($id, self::ANA)?->name()->value());
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    /** El IDOR: Beto manda el id de una plantilla de Ana. Sale como si no existiera y la de Ana no cambia. */
    #[Test]
    public function the_template_of_another_owner_is_not_found_and_does_not_change(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::BETO, $id, 'Robada', [self::item('Nada')], self::ZONE)));

        self::assertInstanceOf(DayTemplateNotFoundException::class, $thrown);
        self::assertSame('Oficina', $this->stored($id, self::ANA)?->name()->value());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    #[Test]
    public function a_malformed_id_is_not_found_before_the_transaction(): void
    {
        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, 'no-es-un-uuid', 'Oficina', [self::item('Comer')], self::ZONE)));

        self::assertInstanceOf(DayTemplateNotFoundException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    /**
     * Un 400 no depende de si el id existe: aquí además está mal escrito.
     *
     * @param list<TemplateActivityRequestDTO> $activities
     */
    #[Test]
    #[DataProvider('invalidData')]
    public function invalid_data_is_client_input_even_with_a_malformed_id(string $name, array $activities, string $zone): void
    {
        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, 'no-es-un-uuid', $name, $activities, $zone)));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame([], $this->transaction->calls());
    }

    /** @return array<string, array{string, list<TemplateActivityRequestDTO>, string}> */
    public static function invalidData(): array
    {
        return [
            'nombre vacío'                    => ['', [self::item('Comer')], self::ZONE],
            'solo fin'                        => ['Oficina', [self::item('Comer', null, null, '10:00')], self::ZONE],
            'id de actividad mal escrito'     => ['Oficina', [self::item('Comer', 'no-es-un-uuid')], self::ZONE],
            'zona desconocida'                => ['Oficina', [self::item('Comer')], 'Mars/Olympus'],
        ];
    }

    /** El id de una actividad de otra plantilla, aunque sea de otra persona, no se puede traer a esta. */
    #[Test]
    public function an_activity_of_another_template_is_client_input_and_nothing_changes(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);
        $foreign = $this->activityIds($this->store(self::BETO, 'Campo', ['Pasear']), self::BETO)['Pasear'];

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, $id, 'Casa', [self::item('Robada', $foreign)], self::ZONE)));

        self::assertInstanceOf(InvalidInputException::class, $thrown);
        self::assertSame('Oficina', $this->stored($id, self::ANA)?->name()->value());
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    #[Test]
    public function renaming_to_another_of_its_templates_is_rejected_and_announces_nothing(): void
    {
        $this->store(self::ANA, 'Casa', ['Limpiar']);
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new UpdateDayTemplateRequestDTO(self::ANA, $id, 'casa', [self::item('Comer')], self::ZONE)));

        self::assertInstanceOf(DayTemplateNameAlreadyExistsException::class, $thrown);
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    private static function item(string $title, ?string $id = null, ?string $start = null, ?string $end = null): TemplateActivityRequestDTO
    {
        return new TemplateActivityRequestDTO($id, self::activity($title, $start, $end));
    }

    private function useCase(): UpdateDayTemplate
    {
        return new UpdateDayTemplate($this->templates, $this->transaction, $this->events);
    }
}
