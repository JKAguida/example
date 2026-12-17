<?php

declare(strict_types=1);

namespace Tests\Planning\Application\UseCase;

use App\Planning\Application\DTO\ActivityRequestDTO;
use App\Planning\Domain\Entity\DayTemplate;
use App\Planning\Domain\ValueObject\ActivityColor;
use App\Planning\Domain\ValueObject\ActivityDetails;
use App\Planning\Domain\ValueObject\ActivityTitle;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\DayTemplateName;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\TemplateActivity;
use App\Shared\Domain\Event\DomainEventInterface;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Contracts\CatchesWhatIsThrown;
use Tests\Doubles\Planning\Domain\Repository\InMemoryDayTemplateRepository;
use Tests\Doubles\Shared\Application\Port\EventDispatcherSpy;
use Tests\Doubles\Shared\Application\Port\TransactionManagerSpy;

/** Lo que comparten los tests de los casos de uso de plantillas: los fakes, los espías y ayudantes. */
abstract class DayTemplateUseCaseTestCase extends TestCase
{
    use CatchesWhatIsThrown;

    protected const ANA = '019aff3e-5a1b-7c2d-8e3f-4a5b6c7d8e9f';
    protected const BETO = '019aff3e-6b2c-7d3e-9f40-5b6c7d8e9fa0';
    protected const UNKNOWN = '019aff3e-7c3d-7e4f-8a51-0000000000a9';
    protected const ZONE = 'America/Mexico_City';

    protected InMemoryDayTemplateRepository $templates;
    protected TransactionManagerSpy $transaction;
    protected EventDispatcherSpy $events;

    protected function setUp(): void
    {
        $this->templates = new InMemoryDayTemplateRepository();
        $this->transaction = new TransactionManagerSpy();
        $this->events = new EventDispatcherSpy();
    }

    /** @param list<string> $titles una actividad sin hora por título */
    protected function store(string $owner, string $name, array $titles): string
    {
        $id = DayTemplateId::generate();
        $this->templates->save(DayTemplate::create($id, OwnerId::fromString($owner), DayTemplateName::create($name), array_map(
            static fn(string $title) => new ActivityDetails(ActivityTitle::create($title), null, null, ActivityColor::Green),
            $titles,
        )));

        return $id->value();
    }

    protected function stored(string $templateId, string $owner): ?DayTemplate
    {
        return $this->templates->findByIdAndOwnerForUpdate(DayTemplateId::fromString($templateId), OwnerId::fromString($owner));
    }

    /** @return array<string, string> id de cada actividad guardada, por su título */
    protected function activityIds(string $templateId, string $owner): array
    {
        $ids = [];
        foreach ($this->stored($templateId, $owner)?->activities()->all() ?? [] as $activity) {
            $ids[$activity->details()->title()->value()] = $activity->id()->value();
        }

        return $ids;
    }

    /** @return list<array{string, ?string, ?string, ?string, string}> título, notas, inicio, fin y color */
    protected static function describe(DayTemplate $template): array
    {
        return array_map(static fn(TemplateActivity $a) => [
            $a->details()->title()->value(),
            $a->details()->notes()?->value(),
            $a->details()->timeSlot()?->start(),
            $a->details()->timeSlot()?->end(),
            $a->details()->color()->value,
        ], $template->activities()->all());
    }

    protected static function activity(string $title, ?string $start = null, ?string $end = null, ?string $notes = null, string $color = 'blue'): ActivityRequestDTO
    {
        return new ActivityRequestDTO($title, $notes, $start, $end, $color);
    }

    /** Un despachador cuyo listener falla, como si los días no se pudieran actualizar. */
    protected static function failingDispatcher(): EventDispatcherSpy
    {
        return new class extends EventDispatcherSpy {
            public function dispatch(DomainEventInterface $event): void
            {
                throw new RuntimeException('falló el listener');
            }
        };
    }

    /** La fecha que es ahora en una zona, calculada sin pasar por el código que se prueba. */
    protected static function dateIn(string $zone): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($zone)))->format('Y-m-d');
    }
}
