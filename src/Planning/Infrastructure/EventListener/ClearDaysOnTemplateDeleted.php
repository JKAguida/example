<?php

namespace App\Planning\Infrastructure\EventListener;
use App\Planning\Application\DTO\ClearDeletedTemplateFromDaysRequestDTO;
use App\Planning\Application\UseCase\ClearDeletedTemplateFromDays;
use App\Planning\Domain\Events\DayTemplateDeleted;
use App\Shared\Application\Port\EventListenerInterface;
use App\Shared\Domain\Event\DomainEventInterface;

/**
 * Al borrar una plantilla, la quita de los días que la usaban. Solo traduce el evento y llama al caso de uso, que abre su transacción: los casos de uso no se llaman entre sí.
 * Si falla, la excepción sale y la petición responde 500 con la plantilla ya confirmada.
 */
final class ClearDaysOnTemplateDeleted implements EventListenerInterface {
    public function __construct(private readonly ClearDeletedTemplateFromDays $useCase) {}

    public function handle(DomainEventInterface $event):void {
        if (!$event instanceof DayTemplateDeleted) return;

        $this->useCase->execute(new ClearDeletedTemplateFromDaysRequestDTO(
            $event->ownerId()->value(),
            $event->templateId()->value(),
            $event->today()->value(),
        ));
    }
}
