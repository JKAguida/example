<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * Peso de una entrada: más de 0 y hasta 1000 kg, con 2 decimales como mucho. Sin peso (peso corporal) no es
 * un Weight sino null. Se guarda en centésimas de kilo, un entero: 22,5 kg son 2250. Así no se arrastran los
 * errores de la coma flotante (0,1 no es exacto en binario) y la base lo guarda en DECIMAL(6,2).
 */
final class Weight {
    public const MAX_KG = 1000;

    private function __construct(private readonly int $hundredths) {}

    /** Lo que manda el cliente, en kilos (un número JSON: entero o con decimales). */
    public static function fromKg(int|float $kg) : self {
        // El rango va antes de multiplicar: un número enorme no cabe en un entero al pasarlo a centésimas.
        // NAN no es mayor que 0, así que también sale aquí; INF, por el máximo.
        if (!($kg > 0) || $kg > self::MAX_KG) {
            throw new InvalidInputException("El peso tiene que ser mayor que 0 y de " . self::MAX_KG . " kg como mucho");
        }
        $scaled = $kg * 100;
        $hundredths = (int) round($scaled);
        // Más de dos decimales: 12,125 kg son 1212,5 centésimas. El margen absorbe el error de la coma
        // flotante (0,1 * 100 = 10,000000000000002), que no es un decimal de más.
        if (abs($scaled - $hundredths) > 1e-6) throw new InvalidInputException("El peso admite como mucho 2 decimales");
        return new self($hundredths);
    }

    /** Lo guardado: MySQL entrega DECIMAL(6,2) como texto ("22.50"). */
    public static function fromStored(string $decimal) : self {
        if (preg_match('/^\d{1,4}\.\d{2}\z/', $decimal) !== 1) {
            throw new CorruptedPersistedDataException("Un peso guardado no tiene la forma de DECIMAL(6,2)");
        }
        try {
            return self::fromKg(((int) str_replace('.', '', $decimal)) / 100);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Un peso guardado no cumple la regla de Weight. Motivo: ", previous:$e);
        }
    }

    public function hundredths() : int {
        return $this->hundredths;
    }

    public function kg() : float {
        return $this->hundredths / 100;
    }
}
