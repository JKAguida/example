<?php

declare(strict_types=1);

namespace Tests\Doubles\Shared\Application\Port;

use App\Shared\Application\Port\EventDispatcherInterface;
use App\Shared\Application\Port\EventListenerInterface;
use App\Shared\Domain\Event\DomainEventInterface;

/**
 * Espía: no entrega los eventos a ningún listener (así ningún test manda un correo), solo anota los que le
 * piden despachar, en orden.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class EventDispatcherSpy implements EventDispatcherInterface
{
    /** @var list<DomainEventInterface> */
    private array $dispatched = [];

    public function dispatch(DomainEventInterface $event): void
    {
        $this->dispatched[] = $event;
    }

    /** Los listeners los registra el bootstrap, no los casos de uso: aquí no se guardan. */
    public function addListener(string $eventName, EventListenerInterface $listener): void
    {
    }

    /** @return list<DomainEventInterface> los eventos despachados, en orden */
    public function dispatched(): array
    {
        return $this->dispatched;
    }
}
