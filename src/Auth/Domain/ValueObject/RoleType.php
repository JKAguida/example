<?php

namespace App\Auth\Domain\ValueObject;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

enum RoleType : string {
    case User = 'user_role';
    case Admin = 'admin_role';

    /**
     * Para el valor guardado en la base (roles.roleType). Uno que el código no conoce es un dato corrupto (500
     * CORRUPTED_DATA), como en los demás fromString(). No usar el from() nativo con lo guardado: lanza
     * ValueError, que sale como un error inesperado (500 SERVER_ERROR). El mensaje no copia el valor.
     */
    public static function fromString(string $value) : self {
        return self::tryFrom($value) ?? throw new CorruptedPersistedDataException("El valor guardado no es ningún RoleType que conozca la app");
    }
}