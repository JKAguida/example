<?php

namespace App\Shared\Infrastructure\Persistence\Migration;

use PDO;

/** Junta los archivos de migración con lo registrado en la base. */
final class Migrator {
    public function __construct(
        private readonly PDO $pdo,
        private readonly MigrationDirectory $directory,
        private readonly MigrationRegistry $registry
    ){}

    /**
     * Cada migración con su estado, en orden numérico: las que tienen archivo y las registradas que ya no lo
     * tienen. No escribe en la base. En una base sin registro salen todas como pendientes, y no se sabe si lo
     * están: preguntar antes a lacksRegistry().
     *
     * @return list<MigrationStatus>
     * @throws MigrationException si la carpeta de migraciones tiene algún error
     */
    public function status():array {
        $records = array_column($this->registry->records(), null, 'number');

        $statuses = [];
        foreach($this->directory->files() as $file){
            $record = $records[$file->number()] ?? null;
            unset($records[$file->number()]);

            $statuses[] = $record === null
                ? new MigrationStatus($file->number(), $file->name(), MigrationState::Pending)
                : new MigrationStatus(
                    $file->number(),
                    $file->name(),
                    $record['state'],
                    modified: $record['checksum'] !== $file->checksum()
                );
        }

        // Las que quedan están registradas y no tienen archivo.
        foreach($records as $record){
            $statuses[] = new MigrationStatus($record['number'], $record['fileName'], $record['state'], fileMissing: true);
        }

        usort($statuses, static fn(MigrationStatus $a, MigrationStatus $b):int => strcmp($a->number(), $b->number()));
        return $statuses;
    }

    /**
     * La base ya tiene tablas, pero nada dice qué migraciones las crearon. Una base vacía no es este caso:
     * ahí se sabe que están todas pendientes.
     */
    public function lacksRegistry():bool {
        return $this->registry->records() === [] && $this->databaseHasTables();
    }

    /**
     * Sin contar schema_migrations: si en una base vacía falla la primera migración y se devuelve a pendiente,
     * queda esa tabla sin filas y la base sigue estando vacía.
     */
    private function databaseHasTables():bool {
        $statement = $this->pdo->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME <> :registry"
        );
        $statement->execute(['registry' => MigrationRegistry::TABLE]);
        return (int)$statement->fetchColumn() > 0;
    }
}
