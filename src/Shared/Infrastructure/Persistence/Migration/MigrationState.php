<?php

namespace App\Shared\Infrastructure\Persistence\Migration;

/** En qué punto está una migración. Los dos primeros son los valores de schema_migrations.status. */
enum MigrationState:string {
    case Applied = 'applied';
    /** Se empezó y no consta que terminara: hay que revisar la base a mano. */
    case Incomplete = 'incomplete';
    /** No se guarda: es un archivo sin fila. */
    case Pending = 'pending';
}
