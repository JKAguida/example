<?php

namespace App\Auth\Domain\ValueObject;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

enum TokenType: string {
    case EmailConfirmation = 'email_confirmation';
    case PasswordRecovery = 'password_recovery';

    /**
     * Para el valor guardado en la base (verification_tokens.tokenType). Uno que el código no conoce es un
     * dato corrupto (500 CORRUPTED_DATA), como en los demás fromString(). No usar el from() nativo con lo
     * guardado: lanza ValueError, que sale como un error inesperado (500 SERVER_ERROR). El mensaje no copia
     * el valor.
     */
    public static function fromString(string $value) : self {
        return self::tryFrom($value) ?? throw new CorruptedPersistedDataException("El valor guardado no es ningún TokenType que conozca la app");
    }
}