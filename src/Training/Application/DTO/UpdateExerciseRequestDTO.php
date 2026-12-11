<?php

namespace App\Training\Application\DTO;

final class UpdateExerciseRequestDTO {
    public function __construct(
        private readonly string $ownerId,
        private readonly string $exerciseId,
        private readonly string $name,
        private readonly ?string $notes,
        private readonly ?string $videoUrl,
        private readonly bool $unilateral,
    ){}

    public function ownerId():string { return $this->ownerId; }
    public function exerciseId():string { return $this->exerciseId; }
    public function name():string { return $this->name; }
    public function notes():?string { return $this->notes; }
    public function videoUrl():?string { return $this->videoUrl; }
    public function unilateral():bool { return $this->unilateral; }
}
