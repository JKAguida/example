<?php

namespace App\Auth\Domain\Repository;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\UserId;
use DateTimeImmutable;

interface RefreshTokenRepositoryInterface {
    // Guarda un token nuevo. De uno que ya está guardado solo cambia la marca de uso (rotatedAt):
    // el resto de sus datos no cambia nunca.
    public function save(RefreshToken $refreshToken):void;
    // Marca la sesión como usada para renovar, solo si nadie la marcó antes, de forma atómica: entre dos
    // peticiones a la vez con el mismo token, solo una recibe true. Devuelve false si ya estaba marcada o
    // si ya no existe (se cerró mientras tanto). Es lo que hace que una renovación cuente una sola vez.
    public function markAsRotated(TokenId $tokenId, DateTimeImmutable $at):bool;
    // Devuelve también los tokens ya usados (marcados): quien llama decide qué hacer con ellos.
    public function findByTokenValue(TokenValue $tokenValue):?RefreshToken;
    public function delete(TokenId $tokenId):void;
    public function deleteAll(UserId $userId):void;
    // Limpieza: borra los tokens de ese usuario que caducaron antes de $now, usados o no.
    // El "ahora" lo pone quien llama; no se le pregunta la hora a la base.
    public function deleteExpired(UserId $userId, DateTimeImmutable $now):void;
}