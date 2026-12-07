<?php

namespace App\Auth\Infrastructure\Security;

use App\Auth\Domain\Service\PasswordHashInterface;
use App\Auth\Domain\ValueObject\Password;
use App\Auth\Domain\ValueObject\RawPassword;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

final class PasswordHash implements PasswordHashInterface {
    /** @var array<string,int> */
    private array $options = [
            'memory_cost' => PASSWORD_ARGON2_DEFAULT_MEMORY_COST, // Memoria en bytes
            'time_cost'   => PASSWORD_ARGON2_DEFAULT_TIME_COST,   // Número de iteraciones
            'threads'     => PASSWORD_ARGON2_DEFAULT_THREADS,     // Hilos de procesamiento
    ];

    public function hash(RawPassword $rawPassword):Password{
        $password = password_hash($rawPassword->value(),PASSWORD_ARGON2ID,$this->options);
        return Password::create($password);
    }

    public function verify(RawPassword $rawPassword, Password $passwordHashed):bool{
        // Lo guardado debe ser un hash que PHP reconozca (Argon2id o un algoritmo anterior, que el login rehace).
        // Si no lo es, password_verify() devolvería false y un dato corrupto pasaría por contraseña incorrecta.
        // Solo se mira el comienzo: un hash cortado con un comienzo correcto no se detecta.
        // El mensaje no copia el valor: si alguien guardó la contraseña en texto plano, acabaría en el log.
        if(password_get_info($passwordHashed->value())['algo'] === null){
            throw new CorruptedPersistedDataException("El hash de contraseña guardado no tiene un formato que PHP reconozca.");
        }
        return password_verify($rawPassword->value(),$passwordHashed->value());
    }

    public function needsRehash(Password $password): bool {
        return password_needs_rehash($password->value(),PASSWORD_ARGON2ID,$this->options);
    }
}