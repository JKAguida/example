<?php

namespace App\Training\Infrastructure\Controllers;
use App\Shared\Domain\Exception\InvalidInputException;

/**
 * Lee del cuerpo JSON la versión de la sesión en curso de la que parte el dispositivo (`version`): un entero JSON, o
 * null (o ausente) si el dispositivo nunca la ha subido. Sin conversiones: "3" o 3.0 no valen. Desde qué número vale
 * lo decide el caso de uso.
 */
final class WorkoutVersionJson {
    private function __construct(){}

    /**
     * @param array<mixed> $body el cuerpo ya comprobado por PayloadValidator
     * @throws InvalidInputException si no es un entero ni null
     */
    public static function read(array $body):?int {
        $version = $body['version'] ?? null;
        if ($version !== null && !is_int($version)) throw new InvalidInputException("El campo version no es un entero ni null");
        return $version;
    }
}
