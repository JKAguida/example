<?php

namespace App\Shared\Infrastructure\Persistence;

use App\Shared\Application\Port\AttemptLimiterInterface;
use App\Shared\Application\RateLimit\AttemptLimit;
use App\Shared\Application\RateLimit\TooManyAttemptsException;
use DateTimeImmutable;
use PDO;

final class AttemptLimiter implements AttemptLimiterInterface {
    public function __construct(private readonly PDO $pdo){}

    public function hit(AttemptLimit ...$limits):void{
        $now = new DateTimeImmutable();
        foreach($limits as $limit){
            if($this->countAttempt($limit, $now) > $limit->maxAttempts()){
                throw new TooManyAttemptsException($limit->name(), $this->secondsLeft($limit, $now));
            }
        }
    }

    // Caduca el contador en vez de borrar la fila: el siguiente intento empieza de cero igual. Borrarla mientras otras
    // peticiones cuentan en ella provoca deadlocks (error 1213), o sea un 500. La fila la quita después deleteExpired().
    public function clear(AttemptLimit $limit):void{
        $stmt = $this->pdo->prepare("UPDATE attempt_counters SET expiresAt = :now WHERE counterKey = :counterKey");
        $stmt->execute([
            "now"=>(new DateTimeImmutable())->format("Y-m-d H:i:s"),
            "counterKey"=>$limit->key(),
        ]);
    }

    // En dos pasos, como RefreshTokenRepository::deleteAllExpired(): se buscan las claves y se borran por clave primaria,
    // en tandas. El borrado vuelve a mirar la caducidad: entre los dos pasos otra petición pudo reiniciar el contador.
    public function deleteExpired(DateTimeImmutable $now):int{
        $strNow = $now->format("Y-m-d H:i:s");
        $stmt = $this->pdo->prepare("SELECT counterKey FROM attempt_counters WHERE expiresAt <= :now");
        $stmt->execute(["now"=>$strNow]);
        $expiredKeys = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $deleted = 0;
        foreach (array_chunk($expiredKeys, 500) as $keys) {
            $placeholders = implode(",", array_fill(0, count($keys), "?"));
            $stmt = $this->pdo->prepare("DELETE FROM attempt_counters WHERE counterKey IN (".$placeholders.") AND expiresAt <= ?");
            $stmt->execute([...$keys, $strNow]);
            $deleted += $stmt->rowCount();
        }
        return $deleted;
    }

    /**
     * Suma un intento y devuelve cuántos van en la ventana, en una sola sentencia: InnoDB bloquea la fila y cada petición
     * recibe su propio número. LAST_INSERT_ID(expr) guarda el valor en esta conexión; leerlo con un SELECT aparte podría
     * dar el de otra petición que sumó en medio.
     *
     * ON DUPLICATE KEY UPDATE es seguro aquí porque la tabla solo tiene una clave única (ver UserRepository::save()). MySQL
     * evalúa las asignaciones en orden: expiresAt va la última para que attempts mire la ventana anterior.
     */
    private function countAttempt(AttemptLimit $limit, DateTimeImmutable $now):int{
        $sql = "INSERT INTO attempt_counters (counterKey, attempts, expiresAt)
                VALUES (:counterKey, LAST_INSERT_ID(1), :firstExpiresAt)
                ON DUPLICATE KEY UPDATE
                    attempts = LAST_INSERT_ID(IF(expiresAt <= :now1, 1, attempts + 1)),
                    expiresAt = IF(expiresAt <= :now2, :nextExpiresAt, expiresAt)";
        $strNow = $now->format("Y-m-d H:i:s");
        $expiresAt = $now->modify("+".$limit->windowSeconds()." seconds")->format("Y-m-d H:i:s");
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            "counterKey"=>$limit->key(),
            "firstExpiresAt"=>$expiresAt,
            "now1"=>$strNow,
            "now2"=>$strNow,
            "nextExpiresAt"=>$expiresAt,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function secondsLeft(AttemptLimit $limit, DateTimeImmutable $now):int{
        $stmt = $this->pdo->prepare("SELECT expiresAt FROM attempt_counters WHERE counterKey = :counterKey");
        $stmt->execute(["counterKey"=>$limit->key()]);
        $expiresAt = $stmt->fetchColumn();
        // La limpieza lo borró en medio: ya se puede volver a intentar.
        if(!is_string($expiresAt)) return 1;
        return (new DateTimeImmutable($expiresAt))->getTimestamp() - $now->getTimestamp();
    }
}
