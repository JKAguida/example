<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * El lado de una serie hecha. En un ejercicio unilateral cada serie se hace con un lado y después con el otro
 * (Left, Right); en uno bilateral la serie es una sola (Both). El valor es como se guarda en la base.
 */
enum Side : string {
    case Both = 'both';
    case Left = 'left';
    case Right = 'right';

    /**
     * Lo que manda el cliente: "left", "right" o null (un ejercicio bilateral, sin lado). "both" no: es la forma
     * de guardarlo. Sin tolerar mayúsculas ni otras formas.
     */
    public static function fromRequest(?string $value) : self {
        return match ($value) {
            null => self::Both,
            'left' => self::Left,
            'right' => self::Right,
            default => throw new InvalidInputException('El lado de una serie es "left", "right" o null'),
        };
    }

    /**
     * Para el valor guardado (training_workout_sets.side). Uno que el código no conoce es un dato corrupto, como
     * en RoleType::fromString(); no se usa el from() nativo, que lanza ValueError. El mensaje no copia el valor.
     */
    public static function fromString(string $value) : self {
        return self::tryFrom($value) ?? throw new CorruptedPersistedDataException("El valor guardado no es ningún Side que conozca la app");
    }
}
