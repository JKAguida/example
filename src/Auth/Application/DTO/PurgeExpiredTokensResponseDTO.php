<?php

namespace App\Auth\Application\DTO;

// Cuántos borró la limpieza de cada clase.
final class PurgeExpiredTokensResponseDTO {
    public function __construct(
        private readonly int $sessions,
        private readonly int $verificationTokens,
        private readonly int $attemptCounters,
    ){}

    public function sessions():int { return $this->sessions; }
    public function verificationTokens():int { return $this->verificationTokens; }
    public function attemptCounters():int { return $this->attemptCounters; }
}
