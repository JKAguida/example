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

    /**
     * La crea el propio comando y no un archivo de database/migrations: tiene que existir antes de registrar la
     * primera migración. MySQL confirma la transacción abierta al crear una tabla: llamar antes de abrirla.
     */
    public function createTable():void {
        $this->pdo->exec(
            "CREATE TABLE IF NOT EXISTS ".self::TABLE." (
                number CHAR(3) NOT NULL,
                fileName VARCHAR(255) NOT NULL,
                status ENUM('incomplete', 'applied') NOT NULL,
                checksum CHAR(64) NOT NULL,
                recordedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                CONSTRAINT PK_schema_migrations PRIMARY KEY (number)
            ) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        );
    }

    /** Inserta la fila de una migración. Falla si ya tenía una. */
    public function add(MigrationFile $file, MigrationState $state):void {
        $statement = $this->pdo->prepare(
            'INSERT INTO '.self::TABLE.' (number, fileName, status, checksum) VALUES (:number, :fileName, :status, :checksum)'
        );
        $statement->execute([
            'number' => $file->number(),
            'fileName' => $file->name(),
            'status' => $state->value,
            'checksum' => $file->checksum(),
        ]);
    }

    /** Pasa su fila a aplicada, con el checksum que tiene ahora el archivo. */
    public function markApplied(MigrationFile $file):void {
        $statement = $this->pdo->prepare(
            'UPDATE '.self::TABLE.' SET status = :status, checksum = :checksum WHERE number = :number'
        );
        $statement->execute([
            'status' => MigrationState::Applied->value,
            'checksum' => $file->checksum(),
            'number' => $file->number(),
        ]);
    }

    /** Borra su fila: sin ella, la migración vuelve a estar pendiente. */
    public function remove(string $number):void {
        $statement = $this->pdo->prepare('DELETE FROM '.self::TABLE.' WHERE number = :number');
        $statement->execute(['number' => $number]);
    }

    private function tableExists():bool {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :name'
        );
        $statement->execute(['name' => self::TABLE]);
        return (int)$statement->fetchColumn() > 0;
    }
}
