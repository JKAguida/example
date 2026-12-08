<?php

namespace App\Training\Domain\Exception;
use App\Shared\Domain\Exception\ExceptionContextInterface;
use Exception;

/**
 * No se borra un ejercicio que está en alguna rutina (409 EXERCISE_IN_USE). Lleva los nombres de las rutinas
 * del usuario que lo usan, para que el front diga de cuáles quitarlo; van en `data` de la respuesta y no en el
 * mensaje, que va al log. Si lo detecta la clave foránea (una rutina lo añadió mientras se borraba) no hay
 * nombres: la lista va vacía.
 *
 * @phpstan-import-type ArrayContextException from ExceptionContextInterface
 */
final class ExerciseInUseException extends Exception implements ExceptionContextInterface {
    /** @param ArrayContextException $routineNames */
    public function __construct(private readonly array $routineNames, string $message = "El ejercicio está en alguna rutina del usuario"){
        parent::__construct($message . " (" . count($routineNames) . " rutinas)");
    }

    /** @return array<string,ArrayContextException> */
    public function context():array{
        return ["routines" => $this->routineNames];
    }
}
