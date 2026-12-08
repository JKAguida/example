<?php

namespace App\Auth\Domain\Events;
use App\Shared\Domain\Event\DomainEventInterface;
use App\Auth\Domain\ValueObject\UserId;
use App\Auth\Domain\ValueObject\Email;
use App\Auth\Domain\ValueObject\UserName;
use App\Shared\Domain\ValueObject\UUIDv7;
use DateTimeImmutable;

/**
 * Alguien intentó registrarse con un email que ya tiene cuenta. No se creó nada.
 * Los datos son los de la cuenta que ya existía (los guardados), no los que tecleó quien lo intentó:
 * puede ser otra persona, y el aviso va para el dueño de la cuenta.
 */
final class RegistrationAttemptedWithExistingEmail implements DomainEventInterface {
    private function __construct(
        private readonly string $eventId,
        private readonly DateTimeImmutable $occurredAt,
        private readonly UserId $existingUserId,
        private readonly Email $email,
        private readonly UserName $userName,
    ) {}

    public static function create(UserId $existingUserId,Email $email,UserName $userName) : self {
        $eventId = UUIDv7::generate();
        $now = new DateTimeImmutable();
        return new self($eventId->value(),$now,$existingUserId,$email,$userName);
    }

    public function eventId() : string {
        return $this->eventId;
    }

    public function occurredAt() : DateTimeImmutable {
        return $this->occurredAt;
    }

    public function existingUserId() : UserId {
        return $this->existingUserId;
    }

    public function email() : Email {
        return $this->email;
    }

    public function userName() : UserName {
        return $this->userName;
    }
}