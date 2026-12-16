<?php

namespace App\Shared\Application\Port;

use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use DateTimeImmutable;

// Cuenta intentos por ventanas de tiempo. Los límites concretos (cuántos y de qué) los pone cada contexto.
interface AttemptLimiterInterface {
    /**
     * Cuenta un intento en cada límite, en el orden recibido, y se para en el primero superado: los de detrás no
     * cuentan ese intento. Contar y comprobar es una sola operación, así que dos peticiones a la vez no se cuelan.
     *
     * Se llama fuera de una transacción (antes de begin()): un rollback desharía la cuenta.
     *
     * @throws TooManyAttemptsException
     */
    public function hit(AttemptLimit ...$limits):void;

    /** Vuelve a cero ese contador. */
    public function clear(AttemptLimit $limit):void;

    /** Borra los contadores cuya ventana ya pasó y dice cuántos. Es solo limpieza: caducados ya no limitan. */
    public function deleteExpired(DateTimeImmutable $now):int;
}
