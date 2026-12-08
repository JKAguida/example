<?php

namespace App\Training\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * Las entradas de una rutina, en el orden en que se hacen: de 1 a 30. Una rutina vacía no sirve para
 * entrenar. Un mismo ejercicio puede repetirse (calentamiento y series fuertes).
 */
final class RoutineEntries {
    public const MIN = 1;
    public const MAX = 30;

    /** @param list<RoutineEntry> $entries */
    private function __construct(private readonly array $entries) {}

    /** @param list<RoutineEntry> $entries */
    public static function create(array $entries) : self {
        if (count($entries) < self::MIN || count($entries) > self::MAX) {
            throw new InvalidInputException("Una rutina lleva de " . self::MIN . " a " . self::MAX . " ejercicios");
        }
        return new self($entries);
    }

    /** @param list<RoutineEntry> $entries */
    public static function fromStored(array $entries) : self {
        try {
            return self::create($entries);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Una rutina guardada no cumple la regla de RoutineEntries. Motivo: ", previous:$e);
        }
    }

    /** @return list<RoutineEntry> en orden */
    public function all() : array {
        return $this->entries;
    }

    /** @return list<ExerciseId> cada ejercicio una vez, en el orden en que aparece por primera vez */
    public function exerciseIds() : array {
        $ids = [];
        foreach ($this->entries as $entry) {
            $ids[$entry->exerciseId()->value()] ??= $entry->exerciseId();
        }
        return array_values($ids);
    }
}
