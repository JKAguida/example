<?php

namespace App\Shared\Infrastructure\Persistence\Migration;

/** Una línea del listado: una migración, su estado y los avisos, que no cambian el estado. */
final class MigrationStatus {
    public function __construct(
        private readonly string $number,
        private readonly string $name,
        private readonly MigrationState $state,
        private readonly bool $modified = false,
        private readonly bool $fileMissing = false
    ){}

    public function number():string {
        return $this->number;
    }

    public function name():string {
        return $this->name;
    }

    public function state():MigrationState {
        return $this->state;
    }

    /** El archivo ya no es el que se registró. */
    public function modified():bool {
        return $this->modified;
    }

    /** Está registrada, pero ningún archivo tiene su número. */
    public function fileMissing():bool {
        return $this->fileMissing;
    }
}
