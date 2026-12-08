-- El valor de los tokens (refresh y verificación) se compara exacto y es único.
--
-- Hasta aquí `tokenValue` usaba la collation de la tabla, utf8mb4_unicode_ci, que al comparar no distingue
-- mayúsculas, tildes ni espacios al final: un token escrito de otra forma encontraba la misma fila. Para un
-- secreto lo habitual es comparar byte a byte. utf8mb4_0900_bin compara por bytes y no rellena con
-- espacios (NO PAD), así que "valor " tampoco encuentra "valor". Se mantiene utf8mb4 y no ascii: el valor
-- que manda el cliente puede traer cualquier carácter y la comparación no debe mezclar juegos de caracteres.
--
-- El índice único sirve a la vez para buscar por valor (cada refresh, logout y confirmación lo hacía
-- recorriendo la tabla) y para que dos tokens no compartan valor. Los valores son 32 bytes aleatorios: en
-- una base real no debería haber repetidos; si los hubiera, el ALTER falla y no cambia nada de esa tabla.
--
-- Se puede aplicar antes o después de la 007: no tocan las mismas columnas.

ALTER TABLE verification_tokens
    MODIFY tokenValue CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
    ADD CONSTRAINT UQK_verification_tokens_tokenValue UNIQUE KEY (tokenValue);

ALTER TABLE refresh_tokens
    MODIFY tokenValue CHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_bin NOT NULL,
    ADD CONSTRAINT UQK_refresh_tokens_tokenValue UNIQUE KEY (tokenValue);
