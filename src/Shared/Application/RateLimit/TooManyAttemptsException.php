<?php

namespace App\Shared\Application\RateLimit;

use App\Shared\Domain\Exception\ExceptionContextInterface;
use Exception;

/**
 * Se superó un límite de intentos (429 TOO_MANY_ATTEMPTS). El mensaje, para el log, dice qué límite fue, sin el email
 * ni la ip; los segundos que faltan van en `data` para que el front diga cuánto esperar.
 */
final class TooManyAttemptsException extends Exception implements ExceptionContextInterface {
    private readonly int $retryAfterSeconds;

    public function __construct(string $limitName, int $retryAfterSeconds){
        parent::__construct("Límite de intentos superado: ".$limitName);
        $this->retryAfterSeconds = max(1, $retryAfterSeconds);
    }

    public function retryAfterSeconds():int { return $this->retryAfterSeconds; }

    /** @return array<string,int> */
    public function context():array{
        return ["retryAfterSeconds" => $this->retryAfterSeconds];
    }
}
