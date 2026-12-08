<?php

namespace App\Auth\Application\UseCase;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Shared\Application\Port\CookieManagerInterface;
use App\Auth\Application\Security\RefreshTokenCookie;
use App\Auth\Domain\ValueObject\TokenValue;



final class LogoutAll {
    public function __construct(
        private readonly RefreshTokenRepositoryInterface $tokenRefreshRepository,
        private readonly CookieManagerInterface $cookieManager
    ){}

    // Idempotente, como Logout: sin cookie, o con una sesión que ya no existe, no falla.
    public function logoutAll():void {
        $refreshTokenValue = $this->cookieManager->get(RefreshTokenCookie::NAME);
        if(!$refreshTokenValue) return;
        $refreshToken = $this->tokenRefreshRepository->findByTokenValue(TokenValue::fromString($refreshTokenValue));
        // Sin la sesión no se sabe de quién son las demás, así que no se cierra ninguna.
        // Una sesión ya usada para renovar sigue guardada (marcada) y también vale: dice de quién son.
        if($refreshToken) $this->tokenRefreshRepository->deleteAll($refreshToken->userId());
        // La cookie se borra al final: si cerrar las sesiones falla, se queda y un segundo intento
        // todavía sabe de quién son. Borrada antes, ese segundo intento respondería "cerradas" sin cerrar nada.
        $this->cookieManager->delete(RefreshTokenCookie::NAME);
    }
}
