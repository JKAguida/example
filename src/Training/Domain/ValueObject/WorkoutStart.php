<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Cuándo empezó una sesión que todavía está en curso, al segundo y en UTC. Lo mide el navegador al pulsar "Iniciar
 * rutina" (puede no haber red) y lo manda con cada guardado de la sesión en curso.
 *
 * Mismas reglas que el inicio de una sesión terminada (WorkoutPeriod), y con su misma lectura de la fecha: no en el
 * futuro (5 minutos de margen por relojes desajustados) y de los últimos 30 días. Al leerlo de la base no se compara
 * con hoy.
 */
final class WorkoutStart {
    private function __construct(private readonly DateTimeImmutable $value) {}

    /**
     * Lo que manda el cliente. La fracción de segundo se descarta.
     *
     * @param DateTimeImmutable $now el "ahora" del servidor (lo pasa el caso de uso)
     * @throws InvalidInputException
     */
    public static function create(string $value, DateTimeImmutable $now) : self {
        $start = WorkoutPeriod::clientInstant($value, 'inicio');
        $utcNow = $now->setTimezone(new DateTimeZone('UTC'));
        if ($start > $utcNow->modify('+' . WorkoutPeriod::FUTURE_MARGIN_SECONDS . ' seconds')) {
            throw new InvalidInputException("El inicio de la sesión está en el futuro");
        }
        if ($start < $utcNow->modify('-' . WorkoutPeriod::MAX_AGE_DAYS . ' days')) {
            throw new InvalidInputException("El inicio de la sesión es de hace más de " . WorkoutPeriod::MAX_AGE_DAYS . " días");
        }
        return new self($start);
    }

    /**
     * Lo guardado ("Y-m-d H:i:s", en UTC).
     *
     * @throws CorruptedPersistedDataException
     */
    public static function fromStored(string $value) : self {
        try {
            return new self(WorkoutPeriod::storedInstant($value, 'inicio'));
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"El inicio guardado de una sesión en curso no es una fecha válida. Motivo: ", previous:$e);
        }
    }

    public function value() : DateTimeImmutable {
        return $this->value;
    }
}
