<?php

namespace App\Planning\Application\DTO;

/** Una plantilla aplicada a un día, con el nombre que tiene ahora. */
final class AppliedTemplateResponseDTO {
    public function __construct(
        private readonly string $id,
        private readonly string $name,
        private readonly bool $customized,
    ){}

    public function id():string { return $this->id; }
    public function name():string { return $this->name; }
    /** Si se cambió a mano alguna de sus actividades ese día */
    public function customized():bool { return $this->customized; }
}
