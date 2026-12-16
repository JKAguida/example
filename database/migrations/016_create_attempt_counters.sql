-- Contadores de intentos (login, registro, recuperar contraseña y reenviar la confirmación), para limitarlos.
-- Independiente de las demás: no apunta a users, porque también se cuentan emails que no tienen cuenta.
--
-- counterKey es el SHA-256 de qué se limita y a quién (App\Shared\Application\RateLimit\AttemptLimit): el email y la ip no
-- quedan escritos. attempts cuenta también los intentos rechazados. expiresAt es el fin de la ventana, en UTC: pasado
-- ese momento el contador empieza de cero, y `php bin/cli.php purge-expired-tokens` puede borrar la fila (usa el índice).
CREATE TABLE attempt_counters (
    counterKey CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempts INT UNSIGNED NOT NULL,
    expiresAt TIMESTAMP NOT NULL,
    CONSTRAINT PK_attempt_counters PRIMARY KEY (counterKey),
    INDEX IDX_attempt_counters_expires_at (expiresAt)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
