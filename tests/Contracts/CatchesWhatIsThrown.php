<?php

declare(strict_types=1);

namespace Tests\Contracts;

use Throwable;

/**
 * Para los casos en los que, además de que algo falle, hay que comprobar cómo quedó todo después del
 * fallo. Con expectException() el test termina en la excepción y lo de después no se ejecuta.
 */
trait CatchesWhatIsThrown
{
    /** Ejecuta la acción y devuelve lo que lanzó, o null si no lanzó nada. */
    protected function catchFrom(callable $action): ?Throwable
    {
        try {
            $action();
        } catch (Throwable $thrown) {
            return $thrown;
        }

        return null;
    }
}
