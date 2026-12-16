<?php

namespace App\Auth\Application\DTO;

final class ResendConfirmationRequestDTO {
    public function __construct(
        private readonly string $email,
        private readonly string $ip,
    ){}

    public function email() :string { return $this->email; }
    public function ip() :string { return $this->ip; }
}
