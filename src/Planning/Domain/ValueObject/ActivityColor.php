<?php

namespace App\Planning\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * El color de una actividad, de una paleta fija: con uno libre el texto podría quedar ilegible. Aquí solo está el
 * nombre, que es también como se guarda; los tonos los pone el CSS.
 */
enum ActivityColor : string {
    case Gray = 'gray';
    case Red = 'red';
    case Orange = 'orange';
    case Yellow = 'yellow';
    case Green = 'green';
    case Teal = 'teal';
    case Blue = 'blue';
    case Purple = 'purple';

    /** Lo que manda el cliente, sin tolerar mayúsculas ni otras formas. */
    public static function fromRequest(string $value) : self {
        return self::tryFrom($value) ?? throw new InvalidInputException("El color no es uno de los de la paleta");
    }

    /**
     * Para el valor guardado. Uno que el código no conoce es un dato corrupto; no se usa el from() nativo, que lanza
     * ValueError. El mensaje no copia el valor.
     */
    public static function fromString(string $value) : self {
        return self::tryFrom($value) ?? throw new CorruptedPersistedDataException("El valor guardado no es ningún ActivityColor que conozca la app");
    }
}
