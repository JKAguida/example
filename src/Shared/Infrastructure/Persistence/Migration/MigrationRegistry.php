<?php

namespace App\Shared\Infrastructure\Persistence\Migration;

use PDO;

/** La tabla schema_migrations: qué migraciones tiene puestas esta base. Una pendiente no tiene fila. */
final class MigrationRegistry {
    public const TABLE = 'schema_migrations';

    public function __construct(private readonly PDO $pdo){}

    /**
     * Lo registrado, en orden numérico. Sin la tabla no hay nada registrado: se devuelve vacío y no se crea,
     * porque consultar no escribe en la base.
     *
     * @return list<array{number:string, fileName:string, state:MigrationState, checksum:string}>
     */
    public function records():array {
        if(!$this->tableExists()) return [];

        $statement = $this->pdo->prepare('SELECT number, fileName, status, checksum FROM '.self::TABLE.' ORDER BY number');
        $statement->execute();

        $records = [];
        foreach($statement->fetchAll(PDO::FETCH_ASSOC) as $row){
            $records[] = [
                'number' => (string)$row['number'],
                'fileName' => (string)$row['fileName'],
                'state' => MigrationState::from((string)$row['status']),
                'checksum' => (string)$row['checksum'],
            ];
        }
        return $records;
    }

    private function tableExists():bool {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name'
        );
        $statement->execute(['name' => self::TABLE]);
        return (int)$statement->fetchColumn() > 0;
    }
}
