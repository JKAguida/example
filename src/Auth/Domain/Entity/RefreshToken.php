<?php

namespace App\Auth\Domain\Entity;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\UserId;
use DateTimeImmutable;

final class RefreshToken {
    private function __construct(
        private readonly TokenId $tokenId,
        private readonly TokenValue $tokenValue,
        private readonly RefreshTokenExpiration $refreshTokenExpiration,
        private readonly UserId $userId,
        private readonly string $userAgent,
        private readonly string $ip,
        // Cuándo se usó para renovar la sesión. Nulo mientras no se haya usado.
        private ?DateTimeImmutable $rotatedAt = null
    ){}

    public static function generate(UserId $userId,string $userAgent,string $ip) : self {
        $tokenId = TokenId::generate();
        $tokenValue = TokenValue::generate();
        $refreshTokenExpiration = RefreshTokenExpiration::generate();
        return new self(
            $tokenId,
            $tokenValue,
            $refreshTokenExpiration,
            $userId,
            $userAgent,
            $ip,
        );
    }

    // $rotatedAt va al final y es opcional: quien no sabe de la rotación sigue llamando con seis datos.
    public static function reconstitute(
        TokenId $tokenId,
        TokenValue $tokenValue,
        RefreshTokenExpiration $refreshTokenExpiration,
        UserId $userId,
        string $userAgent,
        string $ip,
        ?DateTimeImmutable $rotatedAt = null
    ):self {
        return new self(
            $tokenId,
            $tokenValue,
            $refreshTokenExpiration,
            $userId,
            $userAgent,
            $ip,
            $rotatedAt
        );
    }

    public function isExpired() : bool {
        return $this->refreshTokenExpiration->isExpired();
    }

    // Un refresh token sirve para renovar una sola vez. La marca guarda cuándo se usó: si ya la tiene,
    // se queda con la fecha del primer uso.
    public function markAsRotated() : void {
        if($this->wasRotated()) return;
        $this->rotatedAt = new DateTimeImmutable();
    }

    public function wasRotated() : bool {
        return $this->rotatedAt !== null;
    }

    public function tokenId(): TokenId { return $this->tokenId; }
    public function tokenValue(): TokenValue { return $this->tokenValue; }
    public function refreshTokenExpiration(): RefreshTokenExpiration { return $this->refreshTokenExpiration; }
    public function userId(): UserId { return $this->userId; }
    public function userAgent(): string { return $this->userAgent; }
    public function ip(): string { return $this->ip; }
    public function rotatedAt(): ?DateTimeImmutable { return $this->rotatedAt; }
}