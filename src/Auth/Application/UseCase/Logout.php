<?php

namespace App\Auth\Application\UseCase;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Shared\Application\Port\CookieManagerInterface;
use App\Auth\Application\Security\RefreshTokenCookie;


final class Logout {
    public function __construct(
        private readonly RefreshTokenRepositoryInterface $tokenRefreshRepository,
        private readonly CookieManagerInterface $cookieManager
    ){}

    public function logout():void {
        $refreshTokenValue = $this->cookieManager->get(RefreshTokenCookie::NAME);
        if(!$refreshTokenValue) return;
        $this->cookieManager->delete(RefreshTokenCookie::NAME);
        $refreshToken = $this->tokenRefreshRepository->findByTokenValue(TokenValue::fromString($refreshTokenValue));
        if(!$refreshToken) return;
        // Una cookie ya usada para renovar es una reutilización, como en Refresh: un navegador normal guarda
        // la cookie nueva al renovar, así que otro renovó con una copia. Se cierran todas las sesiones del
        // usuario; si solo se borrara esta, la del ladrón seguiría y nadie volvería a presentar este token.
        if($refreshToken->wasRotated()){
            $this->tokenRefreshRepository->deleteAll($refreshToken->userId());
            return;
        }
        $this->tokenRefreshRepository->delete($refreshToken->tokenId());
    }
}