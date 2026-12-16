<?php

namespace App\Shared\Application\RateLimit;

/**
 * Un límite de intentos: `name` dice qué se limita ("login: ip") y `subject` a quién (un email, una ip). Caben
 * `maxAttempts` intentos en cada ventana de `windowSeconds`.
 */
final class AttemptLimit {
    public function __construct(
        private readonly string $name,
        private readonly string $subject,
        private readonly int $maxAttempts,
        private readonly int $windowSeconds
    ){}

    /** Va al log si se supera: no debe llevar datos del sujeto. */
    public function name():string { return $this->name; }
    public function maxAttempts():int { return $this->maxAttempts; }
    public function windowSeconds():int { return $this->windowSeconds; }

    /**
     * Con qué se guarda el contador: un hash, para que el email o la ip no queden escritos en la tabla y la clave mida
     * siempre lo mismo. No los anonimiza: quien tenga la tabla y un email puede calcular su clave.
     */
    public function key():string { return hash('sha256', $this->name."\0".$this->subject); }
}
