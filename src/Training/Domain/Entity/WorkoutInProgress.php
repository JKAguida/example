<?php

namespace App\Training\Domain\Entity;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Training\Domain\ValueObject\MarkedSet;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\RoutineEntries;
use App\Training\Domain\ValueObject\RoutineId;
use App\Training\Domain\ValueObject\Sets;
use App\Training\Domain\ValueObject\Side;
use App\Training\Domain\ValueObject\WorkoutId;
use App\Training\Domain\ValueObject\WorkoutStart;

/**
 * Una sesión que todavía no se ha terminado, guardada para poder continuarla en otro dispositivo. Es un agregado
 * aparte de Workout: una sesión terminada no cambia, y esta cambia con cada serie que se marca. Al terminarla,
 * RecordWorkout guarda un Workout con el mismo id y borra esta; desde ese momento ya no se puede continuar. Un usuario
 * tiene una como mucho (lo garantiza el repositorio).
 *
 * Lleva las casillas marcadas tal como las manda el navegador (entrada, ejercicio que cree que hay en ella, serie,
 * lado, repeticiones y peso), sustituidas enteras en cada guardado, y una versión que sube con cada cambio: un
 * dispositivo que guarda partiendo de una versión vieja (otro la cambió mientras tanto) recibe un conflicto.
 *
 * Aquí solo se exige que cada casilla esté en una posición posible y que no se repita. Que cuadre con la rutina
 * guardada se mira al terminar (Workout::record()), igual que antes de que existiera la sesión en curso.
 */
final class WorkoutInProgress {
    public const FIRST_VERSION = 1;

    /** @var list<MarkedSet> por entrada, serie y lado (la izquierda antes que la derecha) */
    private array $marked;

    /** @param list<MarkedSet> $marked */
    private function __construct(
        private readonly WorkoutId $id,
        private readonly OwnerId $ownerId,
        private readonly RoutineId $routineId,
        private readonly WorkoutStart $startedAt,
        array $marked,
        private int $version,
    ){
        $this->marked = self::sorted($marked);
    }

    /**
     * Una sesión recién empezada de esa rutina: el dueño es el de la rutina, así no puede ser de otro. El id lo genera
     * el navegador al pulsar "Iniciar rutina".
     *
     * @param list<MarkedSet> $marked las casillas que ya se marcaron (puede haber si se empezó sin red)
     * @throws InvalidInputException si una casilla no está en una posición posible o se repite
     */
    public static function start(WorkoutId $id, Routine $routine, WorkoutStart $startedAt, array $marked) : self {
        self::ensureMarks($marked);
        return new self($id, $routine->ownerId(), $routine->id(), $startedAt, $marked, self::FIRST_VERSION);
    }

    /** @param list<MarkedSet> $marked */
    public static function reconstitute(WorkoutId $id, OwnerId $ownerId, RoutineId $routineId, WorkoutStart $startedAt, array $marked, int $version) : self {
        return new self($id, $ownerId, $routineId, $startedAt, $marked, $version);
    }

    /**
     * Las casillas que manda un dispositivo, enteras: sustituyen a las de antes y la versión sube. Si no valen, no
     * cambia nada.
     *
     * @param list<MarkedSet> $marked
     * @throws InvalidInputException
     */
    public function replaceMarks(array $marked) : void {
        self::ensureMarks($marked);
        $this->marked = self::sorted($marked);
        $this->version++;
    }

    /**
     * La entrada y la serie, dentro de lo que puede tener una rutina (30 entradas, 20 series), y ninguna casilla dos
     * veces: son la clave de cada fila guardada.
     *
     * @param list<MarkedSet> $marked
     * @throws InvalidInputException
     */
    private static function ensureMarks(array $marked) : void {
        $seen = [];
        foreach ($marked as $i => $mark) {
            $entry = $mark->entry();
            $set = $mark->set()->setIndex();
            if ($entry < 0 || $entry >= RoutineEntries::MAX) {
                throw new InvalidInputException("La casilla $i es de la entrada $entry, y una rutina tiene de 0 a " . (RoutineEntries::MAX - 1));
            }
            if ($set < 0 || $set >= Sets::MAX) {
                throw new InvalidInputException("La casilla $i es de la serie $set, y una entrada tiene de 0 a " . (Sets::MAX - 1));
            }
            $key = $entry . '-' . $set . '-' . $mark->set()->side()->value;
            if (isset($seen[$key])) throw new InvalidInputException("La casilla $i está repetida");
            $seen[$key] = true;
        }
    }

    /**
     * @param list<MarkedSet> $marked
     * @return list<MarkedSet>
     */
    private static function sorted(array $marked) : array {
        usort($marked, static fn(MarkedSet $a, MarkedSet $b): int =>
            [$a->entry(), $a->set()->setIndex(), $a->set()->side() === Side::Right]
            <=> [$b->entry(), $b->set()->setIndex(), $b->set()->side() === Side::Right]);
        return $marked;
    }

    public function id(): WorkoutId { return $this->id; }
    public function ownerId(): OwnerId { return $this->ownerId; }
    public function routineId(): RoutineId { return $this->routineId; }
    public function startedAt(): WorkoutStart { return $this->startedAt; }
    /** @return list<MarkedSet> por entrada, serie y lado (la izquierda antes que la derecha) */
    public function marked(): array { return $this->marked; }
    /** Sube con cada cambio; la primera es la 1 */
    public function version(): int { return $this->version; }
}
