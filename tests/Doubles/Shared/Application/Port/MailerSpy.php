<?php

declare(strict_types=1);

namespace Tests\Doubles\Shared\Application\Port;

use App\Shared\Application\DTO\MailDTO;
use App\Shared\Application\Port\MailerInterface;

/**
 * Espía: no manda ningún correo, solo anota los que le piden mandar, en orden.
 *
 * No es final para que un test pueda provocar un fallo con una subclase anónima.
 */
class MailerSpy implements MailerInterface
{
    /** @var list<MailDTO> */
    private array $sent = [];

    public function send(MailDTO $data): void
    {
        $this->sent[] = $data;
    }

    /** @return list<MailDTO> los correos pedidos, en orden */
    public function sent(): array
    {
        return $this->sent;
    }
}
