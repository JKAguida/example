-- 007 (2026-12-07): las fechas que escribe la app pasan a guardarse como el instante UTC que quieren decir.
--
-- Hasta ahora la sesión de MySQL iba en la zona del servidor (SYSTEM) y la app mandaba "12:00" queriendo
-- decir UTC: MySQL guardaba el instante 12:00 hora local. Desde el 2026-12-07 la app conecta con la sesión
-- en UTC (MySqlConnection), así que esas filas hay que corregirlas: CONVERT_TZ(col, '+00:00', 'SYSTEM')
-- devuelve, para cada instante guardado, la hora local que la app escribió, y con la sesión en UTC eso se
-- guarda como ese instante UTC. Usa las reglas de la zona del servidor fila a fila (también el horario de
-- verano, si lo hay). En un servidor que ya está en UTC no cambia nada; en una base vacía, tampoco. El SET
-- del principio no cambia el resultado con zonas de desfase fijo (lo que se lee desplazado se escribe
-- desplazado igual); se deja para que la migración trabaje con la misma sesión que la app.
--
-- Solo toca las columnas que escribe la app. Los createdAt de los tokens y los updatedAt de las tablas de
-- tokens los rellena MySQL y ya eran el instante real: `updatedAt = updatedAt` evita que ON UPDATE
-- CURRENT_TIMESTAMP les ponga la hora de ahora.
--
-- APLICAR UNA SOLA VEZ, y junto con el código que conecta en UTC: aplicada dos veces mueve las fechas otra
-- vez; con el código viejo, las mueve en sentido contrario.

SET time_zone = '+00:00';

UPDATE users
SET createdAt = CONVERT_TZ(createdAt, '+00:00', 'SYSTEM'),
    updatedAt = CONVERT_TZ(updatedAt, '+00:00', 'SYSTEM');

UPDATE verification_tokens
SET tokenExpiration = CONVERT_TZ(tokenExpiration, '+00:00', 'SYSTEM'),
    updatedAt = updatedAt;

UPDATE refresh_tokens
SET refreshTokenExpiration = CONVERT_TZ(refreshTokenExpiration, '+00:00', 'SYSTEM'),
    rotatedAt = CONVERT_TZ(rotatedAt, '+00:00', 'SYSTEM'),
    updatedAt = updatedAt;
