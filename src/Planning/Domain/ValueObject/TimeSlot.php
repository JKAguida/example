<?php

namespace App\Planning\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * El horario de una actividad, de 00:00 a 23:59, en hora local y sin zona: "09:00" sigue siendo las 09:00 si viajas.
 *
 * - Un fin menor que el inicio es del día siguiente: 23:00-07:00.
 * - Un fin 00:00 es la medianoche con la que acaba el día.
 * - Inicio y fin iguales no valen, así que ninguna actividad llega a 24 horas.
 *
 * Una actividad sin hora no lleva TimeSlot (null).
 */
final class TimeSlot {
    private const MIDNIGHT = '00:00';

    private function __construct(
        private readonly string $start,
        private readonly string $end,
    ){}

    /** @throws InvalidInputException */
    public static function create(string $start, string $end) : self {
        foreach ([$start, $end] as $time) {
            // \z y no $, que deja pasar un salto de línea al final.
            if (preg_match('/\A(?:[01][0-9]|2[0-3]):[0-5][0-9]\z/', $time) !== 1) {
                throw new InvalidInputException("Las horas se escriben HH:MM, de 00:00 a 23:59");
            }
        }
        if ($start === $end) throw new InvalidInputException("El inicio y el fin no pueden ser la misma hora");
        return new self($start, $end);
    }

    /**
     * Lo que manda el cliente: las dos horas, o ninguna (una actividad sin hora). Solo null es "ninguna".
     *
     * @throws InvalidInputException
     */
    public static function fromOptional(?string $start, ?string $end) : ?self {
        if ($start === null && $end === null) return null;
        if ($start === null || $end === null) {
            throw new InvalidInputException("Una actividad lleva inicio y fin, o ninguno de los dos");
        }
        return self::create($start, $end);
    }

    /**
     * Para lo guardado: dos columnas TIME, que MySQL da con segundos ("09:00:00"). La app siempre los guarda en cero.
     *
     * @throws CorruptedPersistedDataException
     */
    public static function fromStored(?string $start, ?string $end) : ?self {
        try {
            return self::fromOptional(self::withoutSeconds($start), self::withoutSeconds($end));
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Un horario guardado no cumple la regla de TimeSlot. Motivo: ", previous:$e);
        }
    }

    /** "09:00:00" a "09:00". Unos segundos que no son cero no los guardó la app. */
    private static function withoutSeconds(?string $stored) : ?string {
        if ($stored === null) return null;
        if (preg_match('/\A[0-9]{2}:[0-9]{2}:00\z/', $stored) !== 1) {
            throw new InvalidInputException("La hora guardada no tiene la forma HH:MM:00");
        }
        return substr($stored, 0, 5);
    }

    /** Si ocupa parte del día siguiente. Acabar a medianoche (22:00-00:00) no es seguir en él. */
    public function continuesNextDay() : bool {
        // Con HH:MM, el orden alfabético es el del reloj.
        return $this->end < $this->start && $this->end !== self::MIDNIGHT;
    }

    /** HH:MM */
    public function start() : string { return $this->start; }
    /** HH:MM */
    public function end() : string { return $this->end; }
}
