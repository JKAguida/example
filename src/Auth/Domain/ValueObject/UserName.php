<?php

namespace App\Auth\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

final class UserName {
    private readonly string $value;

    private function __construct(string $name) {
        $this->value = $name;
    }

    public static function create(string $txt) : self {
        // Los espacios de los extremos no cuentan ni se guardan: así un nombre de solo espacios queda vacío.
        $name = trim($txt);
        // "u": la expresión lee letras UTF-8, no bytes, y un texto que no es UTF-8 válido no pasa.
        // Solo el espacio simple separa palabras: tabuladores, saltos de línea u otros espacios no son parte de un nombre.
        if(!preg_match('/^[a-zA-ZáéíóúÁÉÍÓÚñÑüÜ ]+$/u',$name)){
            throw new InvalidInputException("Solo se admiten letras");
        } else {
            // mb_strlen cuenta letras: "ñ" ocupa 2 bytes, y strlen la contaría dos veces.
            $letters = mb_strlen($name,'UTF-8');
            return $letters < 3 || $letters > 32 ? throw new InvalidInputException("El nombre debe tener al menos 3 letras y un máximo de 32") : new self($name);
        }
    }

    /**
     * Para el valor guardado en la base. Misma regla que create(), pero si no la cumple el problema es
     * del servidor y no del cliente: CorruptedPersistedDataException (500 + log), no InvalidInputException.
     * El mensaje no copia el nombre, que es un dato personal; la regla que falló va en la excepción previa.
     */
    public static function fromString(string $value) : self {
        try {
            return self::create($value);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(
                message:"Un nombre guardado en la base no cumple la regla de UserName. Motivo: ",
                previous:$e
            );
        }
    }

    public function value() : string{
        return $this->value;
    }
}