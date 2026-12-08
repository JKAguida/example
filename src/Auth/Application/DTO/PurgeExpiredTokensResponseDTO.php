<?php

namespace App\Auth\Application\DTO;

// Cuántos borró la limpieza de cada clase de token.
final class PurgeExpiredTokensResponseDTO {
    public function __construct(
        private readonly int $sessions,
        private readonly int $verificationTokens,
    ){}

    public function sessions():int { return $this->sessions; }
    public function verificationTokens():int { return $this->verificationTokens; }
}
