<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\DeleteDayTemplateRequestDTO;
use App\Planning\Application\UseCase\DeleteDayTemplate;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\Events\DayTemplateDeleted;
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

/** Borrar una plantilla. Al terminar sale DayTemplateDeleted, con el que se limpian los días. */
#[CoversClass(DeleteDayTemplate::class)]
#[CoversClass(DeleteDayTemplateRequestDTO::class)]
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
#[UsesClass(PlanDate::class)]
#[UsesClass(UserTimeZone::class)]
#[UsesClass(DayTemplateDeleted::class)]
#[UsesClass(DayTemplateNotFoundException::class)]
final class DeleteDayTemplateTest extends DayTemplateUseCaseTestCase
{
    #[Test]
    public function it_deletes_only_that_template_and_announces_it(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);
        $casa = $this->store(self::ANA, 'Casa', ['Limpiar']);

        $this->useCase()->execute(new DeleteDayTemplateRequestDTO(self::ANA, $id, self::ZONE));

        self::assertNull($this->stored($id, self::ANA));
        self::assertNotNull($this->stored($casa, self::ANA));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
        self::assertCount(1, $this->events->dispatched());
        $event = $this->events->dispatched()[0];
        self::assertInstanceOf(DayTemplateDeleted::class, $event);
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

        $this->useCase()->execute(new DeleteDayTemplateRequestDTO(self::ANA, $id, $zone));

        $event = $this->events->dispatched()[0] ?? null;
        self::assertInstanceOf(DayTemplateDeleted::class, $event);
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

        $this->useCase()->execute(new DeleteDayTemplateRequestDTO(self::ANA, $id, self::ZONE));

        self::assertSame(['begin', 'commit'], $this->events->transactionAtDispatch);
    }

    #[Test]
    public function if_a_listener_fails_the_error_goes_up_with_the_template_already_deleted(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);
        $this->events = self::failingDispatcher();

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteDayTemplateRequestDTO(self::ANA, $id, self::ZONE)));

        self::assertInstanceOf(RuntimeException::class, $thrown);
        self::assertNull($this->stored($id, self::ANA));
        self::assertSame(['begin', 'commit'], $this->transaction->calls());
    }

    #[Test]
    public function the_template_of_another_owner_is_not_found_and_stays(): void
    {
        $id = $this->store(self::ANA, 'Oficina', ['Trabajar']);

        $thrown = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteDayTemplateRequestDTO(self::BETO, $id, self::ZONE)));

        self::assertInstanceOf(DayTemplateNotFoundException::class, $thrown);
        self::assertNotNull($this->stored($id, self::ANA));
        self::assertSame(['begin', 'rollback'], $this->transaction->calls());
        self::assertSame([], $this->events->dispatched());
    }

    #[Test]
    public function a_malformed_id_is_not_found_and_an_unknown_zone_is_client_input_before_the_transaction(): void
    {
        $malformed = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteDayTemplateRequestDTO(self::ANA, 'no-es-un-uuid', self::ZONE)));
        $badZone = $this->catchFrom(fn() => $this->useCase()->execute(new DeleteDayTemplateRequestDTO(self::ANA, 'no-es-un-uuid', 'Mars/Olympus')));

        self::assertInstanceOf(DayTemplateNotFoundException::class, $malformed);
        self::assertInstanceOf(InvalidInputException::class, $badZone);
        self::assertSame([], $this->transaction->calls());
    }

    private function useCase(): DeleteDayTemplate
    {
        return new DeleteDayTemplate($this->templates, $this->transaction, $this->events);
    }
}
