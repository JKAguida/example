<?php

namespace App\Planning\Domain\ValueObject;
use App\Shared\Domain\Exception\InvalidInputException;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

/**
 * Las actividades de una plantilla: de 1 a 50, cada id una vez. No tienen un orden propio: van siempre en el del día
 * (ActivityDetails::compareTo() y, si empatan, por id), se guarden o se lean en el que sea.
 */
final class TemplateActivities {
    public const MIN = 1;
    public const MAX = 50;

    /** @param list<TemplateActivity> $activities ya ordenadas */
    private function __construct(private readonly array $activities) {}

    /**
     * Las de una plantilla nueva: a cada una se le da su id aquí.
     *
     * @param list<ActivityDetails> $details
     * @throws InvalidInputException
     */
    public static function create(array $details) : self {
        return self::of(array_map(
            static fn(ActivityDetails $d) => new TemplateActivity(TemplateActivityId::generate(), $d),
            $details,
        ));
    }

    /**
     * @param list<TemplateActivity> $activities
     * @throws CorruptedPersistedDataException
     */
    public static function fromStored(array $activities) : self {
        try {
            return self::of($activities);
        } catch (InvalidInputException $e) {
            throw new CorruptedPersistedDataException(message:"Una plantilla guardada no cumple la regla de TemplateActivities. Motivo: ", previous:$e);
        }
    }

    /**
     * La lista que sustituye a esta al editar la plantilla. Las que ya estaban conservan su id, las nuevas reciben uno
     * y las que no vienen dejan de estar. Un id que no es de esta plantilla se rechaza: podría ser de otra persona.
     *
     * @param list<TemplateActivityDraft> $drafts
     * @throws InvalidInputException
     */
    public function edited(array $drafts) : self {
        $known = [];
        foreach ($this->activities as $activity) $known[$activity->id()->value()] = true;

        $activities = [];
        foreach ($drafts as $draft) {
            $id = $draft->id() ?? TemplateActivityId::generate();
            if ($draft->id() !== null && !isset($known[$id->value()])) {
                throw new InvalidInputException("Una de las actividades no es de la plantilla que se edita");
            }
            $activities[] = new TemplateActivity($id, $draft->details());
        }
        return self::of($activities);
    }

    /** @param list<TemplateActivity> $activities */
    private static function of(array $activities) : self {
        if (count($activities) < self::MIN || count($activities) > self::MAX) {
            throw new InvalidInputException("Una plantilla lleva de " . self::MIN . " a " . self::MAX . " actividades");
        }
        $ids = array_map(static fn(TemplateActivity $a) => $a->id()->value(), $activities);
        if (count(array_unique($ids)) !== count($ids)) {
            throw new InvalidInputException("Una actividad está dos veces en la plantilla");
        }
        usort($activities, static fn(TemplateActivity $a, TemplateActivity $b) =>
            $a->details()->compareTo($b->details()) ?: strcmp($a->id()->value(), $b->id()->value()));
        return new self($activities);
    }

    /** @return list<TemplateActivity> primero las que no tienen hora; después, por inicio */
    public function all() : array {
        return $this->activities;
    }
}
