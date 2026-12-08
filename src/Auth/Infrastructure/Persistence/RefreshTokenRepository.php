<?php

namespace App\Auth\Infrastructure\Persistence;

use App\Auth\Domain\Repository\RefreshTokenRepositoryInterface;
use App\Auth\Domain\Entity\RefreshToken;
use App\Auth\Domain\ValueObject\TokenId;
use App\Auth\Domain\ValueObject\TokenValue;
use App\Auth\Domain\ValueObject\RefreshTokenExpiration;
use App\Auth\Domain\ValueObject\UserId;
use App\Shared\Domain\Exception\CorruptedPersistedDataException;

use PDO;
use DateTimeImmutable;

final class RefreshTokenRepository implements RefreshTokenRepositoryInterface {
    public function __construct(private readonly PDO $pdo) {}

    public function save(RefreshToken $refreshToken):void{
        $data = [
            "tokenId"=>$refreshToken->tokenId()->value(),
            "tokenValue"=>$refreshToken->tokenValue()->value(),
            "refreshTokenExpiration"=>$refreshToken->refreshTokenExpiration()->value()->format("Y-m-d H:i:s"),
            "userId"=>$refreshToken->userId()->value(),
            "userAgent"=>$refreshToken->userAgent(),
            "ip"=>$refreshToken->ip(),
            "rotatedAt"=>$refreshToken->rotatedAt()?->format("Y-m-d H:i:s"),
        ];
        // Solo sesiones nuevas: una que ya está la rechaza la clave primaria. La marca de uso la pone
        // markAsRotated().
        $sql = "INSERT INTO refresh_tokens (tokenId, tokenValue, refreshTokenExpiration, userId, userAgent, ip, rotatedAt)
                VALUES (:tokenId, :tokenValue, :refreshTokenExpiration, :userId, :userAgent, :ip, :rotatedAt)";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
    }

    public function markAsRotated(TokenId $tokenId, DateTimeImmutable $at):bool{
        // Comprobar y marcar en una sola sentencia. InnoDB bloquea la fila: si otra transacción la está
        // marcando, esta espera a que termine y entonces ya no la encuentra sin marcar (0 filas).
        $sql = "UPDATE refresh_tokens SET rotatedAt = :at WHERE tokenId = :tokenId AND rotatedAt IS NULL";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "tokenId"=>$tokenId->value(),
            "at"=>$at->format("Y-m-d H:i:s"),
        ]);
        return $stmt->rowCount() === 1;
    }
    public function findByTokenValue(TokenValue $tokenValue):?RefreshToken{
        $data = [
            "tokenValue"=>$tokenValue->value()
        ];
        $sql = "SELECT * FROM refresh_tokens WHERE tokenValue = :tokenValue LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
        $refreshToken = $stmt->fetch(PDO::FETCH_ASSOC);
        if($refreshToken){
            return self::reconstitute($refreshToken);
        }else{
            return null;
        }
    }

    public function delete(TokenId $tokenId):void{
        $data = [
            "tokenId"=>$tokenId->value()
        ];
        $sql = "DELETE FROM refresh_tokens WHERE tokenId = :tokenId LIMIT 1";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
    }

    public function deleteAll(UserId $userId):void{
        $data = [
            "userId"=>$userId->value()
        ];
        $sql = "DELETE FROM refresh_tokens WHERE userId = :userId";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
    }

    // El "ahora" llega desde PHP y no se usa NOW(): la app escribe las fechas en UTC como texto y la
    // sesión de MySQL puede estar en otra zona horaria. Así se compara texto de la app contra texto de la app.
    //
    // Va en dos pasos: primero se buscan los caducados (una lectura, que no bloquea nada) y después se
    // borran por su clave primaria. Un DELETE directo por userId bloquea todas las filas del usuario,
    // también la que otra petición acaba de insertar, y dos renovaciones del mismo usuario a la vez se
    // quedan esperándose una a la otra: MySQL corta una con un deadlock.
    public function deleteExpired(UserId $userId, DateTimeImmutable $now):void{
        $data = [
            "userId"=>$userId->value(),
            "now"=>$now->format("Y-m-d H:i:s")
        ];
        $sql = "SELECT tokenId FROM refresh_tokens WHERE userId = :userId AND refreshTokenExpiration < :now";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
        $expiredIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if(!$expiredIds) return;

        $placeholders = implode(",", array_fill(0, count($expiredIds), "?"));
        $sql = "DELETE FROM refresh_tokens WHERE tokenId IN (".$placeholders.")";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($expiredIds);
    }

    // Igual que deleteExpired(), en dos pasos y sin bloquear filas vivas: un DELETE por caducidad recorrería
    // la tabla entera (la columna no tiene índice) y bloquearía cada fila que mira, también las sesiones que
    // otra petición está renovando. Se borra por clave primaria, en tandas para no armar una sentencia enorme.
    public function deleteAllExpired(DateTimeImmutable $now):int{
        $stmt = $this->pdo->prepare("SELECT tokenId FROM refresh_tokens WHERE refreshTokenExpiration < :now");
        $stmt->execute(["now"=>$now->format("Y-m-d H:i:s")]);
        $expiredIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $deleted = 0;
        foreach (array_chunk($expiredIds, 500) as $ids) {
            $placeholders = implode(",", array_fill(0, count($ids), "?"));
            $stmt = $this->pdo->prepare("DELETE FROM refresh_tokens WHERE tokenId IN (".$placeholders.")");
            $stmt->execute($ids);
            $deleted += $stmt->rowCount();
        }
        return $deleted;
    }

    /** @param array{tokenId:string,tokenValue:string,refreshTokenExpiration:string,userId:string,userAgent:string,ip:string,rotatedAt:?string } $refreshToken */
    private static function reconstitute(array $refreshToken):RefreshToken {
        return RefreshToken::reconstitute(
            TokenId::fromString($refreshToken["tokenId"]),
            TokenValue::fromString($refreshToken["tokenValue"]),
            RefreshTokenExpiration::fromString($refreshToken["refreshTokenExpiration"]),
            UserId::fromString($refreshToken["userId"]),
            $refreshToken["userAgent"],
            $refreshToken["ip"],
            self::rotatedAt($refreshToken["rotatedAt"])
        );
    }

    // Viene de la base: una fecha que no se entiende es un dato corrupto, igual que en RefreshTokenExpiration.
    private static function rotatedAt(?string $strDateTime):?DateTimeImmutable {
        if($strDateTime === null) return null;
        try {
            return new DateTimeImmutable($strDateTime);
        } catch (\Exception $e) {
            throw new CorruptedPersistedDataException(
                message:"La fecha de uso (rotatedAt) de la base de datos es inválida: " . $strDateTime,
                previous:$e
            );
        }
    }
}