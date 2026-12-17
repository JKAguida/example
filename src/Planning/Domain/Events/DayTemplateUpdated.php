<?php

namespace App\Planning\Domain\Events;
use App\Planning\Domain\ValueObject\DayTemplateId;
use App\Planning\Domain\ValueObject\OwnerId;
use App\Planning\Domain\ValueObject\PlanDate;
use App\Shared\Domain\Event\DomainEventInterface;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;

/**
 * Una plantilla se guardó después de editarla. Los días que la usan, de hoy en adelante, tienen que actualizarse.
 * Lleva qué día era "hoy" para la persona: occurredAt es un instante del servidor y no lo dice.
 */
final class DayTemplateUpdated implements DomainEventInterface {
    private function __construct(
        private readonly string $eventId,
        private readonly DateTimeImmutable $occurredAt,
        private readonly OwnerId $ownerId,
        private readonly DayTemplateId $templateId,
        private readonly PlanDate $today,
    ){}

    public static function create(OwnerId $ownerId, DayTemplateId $templateId, PlanDate $today) : self {
        return new self(UUIDv7::generate()->value(), new DateTimeImmutable(), $ownerId, $templateId, $today);
    }

    public function eventId() : string { return $this->eventId; }
    public function occurredAt() : DateTimeImmutable { return $this->occurredAt; }
    public function ownerId() : OwnerId { return $this->ownerId; }
    public function templateId() : DayTemplateId { return $this->templateId; }
    public function today() : PlanDate { return $this->today; }
}
