<?php

namespace App\Training\Domain\Entity;
use App\Training\Domain\ValueObject\ExerciseId;
use App\Training\Domain\ValueObject\ExerciseName;
use App\Training\Domain\ValueObject\ExerciseNotes;
use App\Training\Domain\ValueObject\OwnerId;
use App\Training\Domain\ValueObject\VideoUrl;

/**
 * Un ejercicio de "mis ejercicios": lo crea un usuario y lo reutiliza en sus rutinas. Es un agregado propio;
 * una rutina lo nombra por su id. El id y el dueño no cambian nunca.
 * La regla "un nombre no se repite entre los ejercicios de un mismo dueño" abarca varios ejercicios, así que
 * no puede vivir aquí: la comprueba el caso de uso y la respalda un índice único en la base.
 */
final class Exercise {
    private function __construct(
        private readonly ExerciseId $id,
        private readonly OwnerId $ownerId,
        private ExerciseName $name,
        private ?ExerciseNotes $notes,
        private ?VideoUrl $videoUrl,
    ){}

    /** El id lo genera quien llama (el caso de uso), como User::register(). */
    public static function create(ExerciseId $id, OwnerId $ownerId, ExerciseName $name, ?ExerciseNotes $notes, ?VideoUrl $videoUrl) : self {
        return new self($id, $ownerId, $name, $notes, $videoUrl);
    }

    public static function reconstitute(ExerciseId $id, OwnerId $ownerId, ExerciseName $name, ?ExerciseNotes $notes, ?VideoUrl $videoUrl) : self {
        return new self($id, $ownerId, $name, $notes, $videoUrl);
    }

    /** Sustituye los tres datos de una vez: el formulario manda el ejercicio entero. */
    public function update(ExerciseName $name, ?ExerciseNotes $notes, ?VideoUrl $videoUrl) : void {
        $this->name = $name;
        $this->notes = $notes;
        $this->videoUrl = $videoUrl;
    }

    public function id(): ExerciseId { return $this->id; }
    public function ownerId(): OwnerId { return $this->ownerId; }
    public function name(): ExerciseName { return $this->name; }
    public function notes(): ?ExerciseNotes { return $this->notes; }
    public function videoUrl(): ?VideoUrl { return $this->videoUrl; }
}
