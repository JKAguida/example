<?php

namespace App\Auth\Application\Security;

/**
 * La cookie httpOnly que lleva el refresh token. El nombre lo comparten Login (la crea), Refresh (la lee y la
 * renueva) y los dos Logout (la leen y la borran).
 *
 * Cambiarlo deja fuera a todas las sesiones abiertas: los navegadores seguirían mandando la cookie vieja. Por
 * eso los tests escriben el nombre literal en vez de usar esta constante.
 */
final class RefreshTokenCookie {
    public const NAME = 'refreshTokenJKApp';

    private function __construct(){}
}
