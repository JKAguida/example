<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;
use App\Shared\Domain\Exception\InvalidInputException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Cuándo empezó y terminó una sesión de entrenamiento, al segundo y en UTC. Lo mide el navegador (puede no
 * haber red en el gimnasio) y lo manda al terminar; aquí se comprueba que tenga sentido.
 *
 * Reglas: el fin va después del inicio y la sesión dura 6 h como mucho. Al guardarla, además, el fin no puede
 * estar en el futuro (5 minutos de margen por relojes desajustados) y el inicio es de los últimos 30 días: lo
 * que mande el cliente fuera de eso no es una sesión real, y además no cabría en un TIMESTAMP de MySQL.
 */
final class WorkoutPeriod {
    public const MAX_SECONDS = 6 * 60 * 60;
    public const FUTURE_MARGIN_SECONDS = 5 * 60;
    public const MAX_AGE_DAYS = 30;

    /** ISO 8601 en UTC, como Date.prototype.toISOString(): segundos obligatorios, fracción opcional, "Z". */
    private const CLIENT_FORMAT = '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.\d{1,6})?Z\z/';

    private function __construct(
        private readonly DateTimeImmutable $startedAt,
        private readonly DateTimeImmutable $endedAt,
    ) {}

    /**
     * Lo que manda el cliente. La fracción de segundo se descarta.
     *
     * @param DateTimeImmutable $now el "ahora" del servidor (lo pasa el caso de uso)
     * @throws InvalidInputException
     */
    public static function create(string $startedAt, string $endedAt, DateTimeImmutable $now) : self {
        $start = self::clientInstant($startedAt, 'inicio');
        $end = self::clientInstant($endedAt, 'fin');
        self::ensureRules($start, $end);

        $utcNow = $now->setTimezone(new DateTimeZone('UTC'));
        if ($end > $utcNow->modify('+' . self::FUTURE_MARGIN_SECONDS . ' seconds')) {
            throw new InvalidInputException("El fin de la sesión está en el futuro");
        }
        if ($start < $utcNow->modify('-' . self::MAX_AGE_DAYS . ' days')) {
            throw new InvalidInputException("El inicio de la sesión es de hace más de " . self::MAX_AGE_DAYS . " días");
        }
        return new self($start, $end);
    }

    /**
     * Lo guardado. No se compara con hoy: una sesión vieja sigue siendo válida.
     *
     * @throws CorruptedPersistedDataException
     */
    public static function fromStored(string $startedAt, string $endedAt) : self {
        try {
            $start = self::storedInstant($startedAt, 'inicio');
            $end = self::storedInstant($endedAt, 'fin');
            self::ensureRules($start, $end);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(
                message:"Una sesión de entrenamiento guardada no cumple la regla de WorkoutPeriod. Motivo: ",
                previous:$e
            );
        }
        return new self($start, $end);
    }

    /**
     * Un instante como lo manda el navegador (Date.prototype.toISOString()), al segundo. Lo usa también
     * WorkoutStart, el inicio de una sesión en curso, para no repetir la regla.
     *
     * @param string $which "inicio" o "fin", para el mensaje
     * @throws InvalidInputException
     */
    public static function clientInstant(string $value, string $which) : DateTimeImmutable {
        if (preg_match(self::CLIENT_FORMAT, $value, $parts) !== 1) {
            throw new InvalidInputException("El $which de la sesión no es una fecha ISO 8601 en UTC");
        }
        return self::existingDate($parts[1], 'Y-m-d\TH:i:s', $which);
    }

    /**
     * Como lo entrega MySQL para un TIMESTAMP: "2026-12-07 16:30:00". Lo usa también WorkoutStart.
     *
     * @throws InvalidInputException (quien llama decide si es un dato corrupto)
     */
    public static function storedInstant(string $value, string $which) : DateTimeImmutable {
        return self::existingDate($value, 'Y-m-d H:i:s', $which);
    }

    /**
     * La fecha escrita exactamente con $format, y que exista. createFromFormat es tolerante: acepta el 30 de
     * febrero (lo pasa al 2 de marzo), las 24:00, un mes sin cero delante o texto de más; si al volver a
     * escribirla no sale lo mismo, no vale. Esa vuelta ya fija el formato, sin una expresión regular aparte.
     */
    private static function existingDate(string $value, string $format, string $which) : DateTimeImmutable {
        // "!" pone a cero lo que no viene en el formato (en PHP 8.3 los microsegundos ya salen a cero; se deja
        // explícito).
        $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC'));
        if ($date === false || $date->format($format) !== $value) {
            throw new InvalidInputException("El $which de la sesión no es una fecha que exista");
        }
        return $date;
    }

    private static function ensureRules(DateTimeImmutable $start, DateTimeImmutable $end) : void {
        $seconds = $end->getTimestamp() - $start->getTimestamp();
        if ($seconds <= 0) throw new InvalidInputException("El fin de la sesión tiene que ir después del inicio");
        if ($seconds > self::MAX_SECONDS) {
            throw new InvalidInputException("Una sesión dura " . (self::MAX_SECONDS / 3600) . " horas como mucho");
        }
    }

    public function startedAt() : DateTimeImmutable {
        return $this->startedAt;
    }

    public function endedAt() : DateTimeImmutable {
        return $this->endedAt;
    }

    public function durationSeconds() : int {
        return $this->endedAt->getTimestamp() - $this->startedAt->getTimestamp();
    }
}
