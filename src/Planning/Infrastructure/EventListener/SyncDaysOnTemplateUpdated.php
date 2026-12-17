<?php

namespace App\Planning\Infrastructure\EventListener;
use App\Planning\Application\DTO\SyncDaysWithTemplateRequestDTO;
use App\Planning\Application\UseCase\SyncDaysWithTemplate;
use App\Planning\Domain\Events\DayTemplateUpdated;
use App\Shared\Application\Port\EventListenerInterface;
use App\Shared\Domain\Event\DomainEventInterface;

/**
 * Al editar una plantilla, la lleva a los días que la usan. Solo traduce el evento y llama al caso de uso, que abre su transacción: los casos de uso no se llaman entre sí.
 * Si falla, la excepción sale y la petición responde 500 con la plantilla ya confirmada.
 */
final class SyncDaysOnTemplateUpdated implements EventListenerInterface {
    public function __construct(private readonly SyncDaysWithTemplate $useCase) {}

    public function handle(DomainEventInterface $event):void {
        if (!$event instanceof DayTemplateUpdated) return;

        $this->useCase->execute(new SyncDaysWithTemplateRequestDTO(
            $event->ownerId()->value(),
            $event->templateId()->value(),
            $event->today()->value(),
        ));
    }
}
