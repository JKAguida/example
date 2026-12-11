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
 * Unilateral: se hace con un lado y después con el otro (curl a una mano, zancada). Una rutina guarda sus
 * series por lado, y al entrenar se marca cada serie dos veces, una por lado.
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
        private bool $unilateral,
    ){}

    /** El id lo genera quien llama (el caso de uso), como User::register(). */
    public static function create(ExerciseId $id, OwnerId $ownerId, ExerciseName $name, ?ExerciseNotes $notes, ?VideoUrl $videoUrl, bool $unilateral) : self {
        return new self($id, $ownerId, $name, $notes, $videoUrl, $unilateral);
    }

    public static function reconstitute(ExerciseId $id, OwnerId $ownerId, ExerciseName $name, ?ExerciseNotes $notes, ?VideoUrl $videoUrl, bool $unilateral) : self {
        return new self($id, $ownerId, $name, $notes, $videoUrl, $unilateral);
    }

    /** Sustituye los datos de una vez: el formulario manda el ejercicio entero. */
    public function update(ExerciseName $name, ?ExerciseNotes $notes, ?VideoUrl $videoUrl, bool $unilateral) : void {
        $this->name = $name;
        $this->notes = $notes;
        $this->videoUrl = $videoUrl;
        $this->unilateral = $unilateral;
    }

    public function id(): ExerciseId { return $this->id; }
    public function ownerId(): OwnerId { return $this->ownerId; }
    public function name(): ExerciseName { return $this->name; }
    public function notes(): ?ExerciseNotes { return $this->notes; }
    public function videoUrl(): ?VideoUrl { return $this->videoUrl; }
    public function isUnilateral(): bool { return $this->unilateral; }
}
