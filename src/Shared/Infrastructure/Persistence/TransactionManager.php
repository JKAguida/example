<?php

namespace App\Shared\Infrastructure\Persistence;
use App\Shared\Application\Port\TransactionManagerInterface;
use PDO;

final class TransactionManager implements TransactionManagerInterface {
    public function __construct(private readonly PDO $pdo){}

    public function begin():void{
        $this->pdo->beginTransaction();
    }

    public function beginReadingLatest():void{
        // Sin SESSION ni GLOBAL, MySQL lo aplica solo a la transacción siguiente: las demás siguen en REPEATABLE READ.
        $this->pdo->exec("SET TRANSACTION ISOLATION LEVEL READ COMMITTED");
        $this->pdo->beginTransaction();
    }

    public function commit():void{
        $this->pdo->commit();
    }

    public function rollback():void{
        $this->pdo->rollback();
    }
}