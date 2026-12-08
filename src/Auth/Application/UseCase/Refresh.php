<?php

namespace App\Auth\Application\UseCase;

use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\Exception\InvalidTokenException;
use App\Auth\Domain\Exception\TokenExpiredException;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Application\Security\TokenGeneratorInterface;
use App\Auth\Application\Security\RefreshTokenCookie;
use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Shared\Application\Port\TransactionManagerInterface;
use App\Auth\Application\DTO\LoginResponseDTO;
use App\Shared\Application\Port\CookieManagerInterface;
use DateTimeImmutable;


final class Refresh {
    public function __construct(
        private readonly RefreshTokenRepositoryInterface $refreshTokenRepository,
        private readonly TokenGeneratorInterface $tokenGenerator,
        private readonly TransactionManagerInterface $transactionManager,
        private readonly CookieManagerInterface $cookieManager
    ) {}

    public function refresh(string $userAgent,string $ip): LoginResponseDTO {
        $strRefresTokenValue = $this->cookieManager->get(RefreshTokenCookie::NAME);
        if(!$strRefresTokenValue) throw new InvalidTokenException();
        $oldRefreshToken = $this->refreshTokenRepository->findByTokenValue(TokenValue::fromString($strRefresTokenValue));
        if(!$oldRefreshToken) throw new InvalidTokenException();

        // Reutilización (ver closeEverySessionAfterReuse). Va antes que la caducidad: un token usado y
        // caducado también cuenta.
        if($oldRefreshToken->wasRotated()){
            $this->closeEverySessionAfterReuse(
                $oldRefreshToken,
                "ya se había usado el ".$oldRefreshToken->rotatedAt()?->format('Y-m-d H:i:s')." UTC"
            );
        }

        if($oldRefreshToken->isExpired()) throw new TokenExpiredException("El token ha expirado");
        
        $nwAccessToken = $this->tokenGenerator->generate($oldRefreshToken->userId());
        $nwRefreshToken = RefreshToken::generate($oldRefreshToken->userId(),$userAgent,$ip);

        $this->transactionManager->begin();
        try {
            // Lo primero, marcar el token viejo como usado (no se borra: así se reconoce si vuelve). La
            // comprobación de arriba no basta con dos peticiones a la vez: las dos lo leen sin usar. Marcar
            // es atómico, y solo una de las dos lo consigue.
            $claimed = $this->refreshTokenRepository->markAsRotated($oldRefreshToken->tokenId(), new DateTimeImmutable());
            if($claimed){
                $this->refreshTokenRepository->save($nwRefreshToken);
                // Limpieza: como los tokens usados ya no se borran al renovar, aquí se van los que caducaron.
                $this->refreshTokenRepository->deleteExpired($oldRefreshToken->userId(), new DateTimeImmutable());
            }
            // Sin marca no se escribió nada: se confirma igual, en vez de un rollback aquí dentro que, si
            // fallara, llevaría a un segundo rollback en el catch.
            $this->transactionManager->commit();
        } catch (\Throwable $th) {
            $this->transactionManager->rollback();
            throw $th;
        }

        if(!$claimed){
            // Otra petición con el mismo token renovó a la vez, o la sesión se cerró mientras tanto (un
            // logout-all): se trata como una reutilización.
            $this->closeEverySessionAfterReuse($oldRefreshToken, "lo usó otra petición a la vez o la sesión se cerró mientras se renovaba");
        }

        try {
            $this->cookieManager->set(
                RefreshTokenCookie::NAME,
                $nwRefreshToken->tokenValue()->value(),
                [
                    "expires" => time() + (7*24*60*60),
                    "httpOnly" => true,
                    "secure" => true,
                    "sameSite" => "Lax"
                ]
            );  
        } catch (\Throwable $th) {
            // El token nuevo no le llegó a nadie: se borra. El viejo también: el navegador se quedó con él
            // y ya está marcado, así que su siguiente intento contaría como reutilización y cerraría todas
            // las sesiones por un fallo del servidor. Borrado, ese intento sale como "no existe".
            // El viejo va primero: si esta limpieza se rompe a la mitad, que quede el que nadie puede usar.
            $this->refreshTokenRepository->delete($oldRefreshToken->tokenId());
            $this->refreshTokenRepository->delete($nwRefreshToken->tokenId());
            throw $th;
        }
        return new LoginResponseDTO($nwAccessToken);
    }

    /**
     * Reutilización: el refresh token ya se usó para renovar, así que lo tienen dos (el dueño y quien lo
     * robó) y no se sabe cuál renovó primero. Se cierran todas las sesiones del usuario.
     */
    private function closeEverySessionAfterReuse(RefreshToken $oldRefreshToken, string $how):never{
        $this->refreshTokenRepository->deleteAll($oldRefreshToken->userId());
        // La cookie se borra al final, como en LogoutAll: si cerrar las sesiones falla, se queda y el
        // siguiente intento vuelve a detectarlo.
        $this->cookieManager->delete(RefreshTokenCookie::NAME);
        // El cliente ve el TOKEN_INVALID de siempre. Este mensaje es para el log: no lleva el valor del token.
        throw new InvalidTokenException(
            "Refresh token reutilizado: el token ".$oldRefreshToken->tokenId()->value()
            ." del usuario ".$oldRefreshToken->userId()->value()
            ." ".$how.". Se cerraron todas las sesiones del usuario."
        );
    }
}