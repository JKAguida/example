<?php

declare(strict_types=1);

namespace Tests\Support\Database;

use LogicException;

/**
 * El nombre pedido para la base de tests no garantiza que sea una base de tests: no se ejecuta nada.
 */
final class UnsafeTestDatabaseException extends LogicException
{
}
