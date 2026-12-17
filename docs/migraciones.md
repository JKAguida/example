# Migraciones

Movido de CLAUDE.md el 2026-12-14. Desde el 2026-12-15 se consultan y se aplican con `bin/cli.php` (spec `specs/01-migrate-command.md`;
el porqué, en `docs/decisiones/infraestructura.md`). Al añadir una migración, su nota va aquí.

## Cómo se usan

```bash
php bin/cli.php migrate-status                # qué hay aplicado y qué falta; no escribe en la base
php bin/cli.php migrate                       # pregunta por cada pendiente, en orden; necesita una terminal
php bin/cli.php migrate --baseline=NNN        # una vez, en una base que ya existía: registra hasta NNN sin ejecutar nada
php bin/cli.php migrate --mark-applied=NNN    # resuelve una incompleta: la terminaste a mano
php bin/cli.php migrate --mark-pending=NNN    # resuelve una incompleta: deshiciste a mano lo que se hizo
```

- **Equipo nuevo, base vacía**: `migrate` y aceptar todas. No hace falta SMTP ni `--baseline`
- **Base que ya tenía tablas** (aplicadas a mano): mirar cuál fue la última aplicada y registrarla con `--baseline`. El comando no
  puede comprobar el número. Si se puso uno demasiado alto: `DROP TABLE schema_migrations` y repetirlo
- **Antes de aplicar, copia de seguridad** con `mysqldump`: el comando no la hace
- **Una saltada sigue pendiente** y se vuelve a preguntar por ella. Antes de aplicarla más tarde, fuera de orden, leer su nota aquí abajo
- **Una que falla queda incompleta** y bloquea las demás. MySQL no deshace un `CREATE` ni un `ALTER`: revisar qué llegó a hacerse y
  elegir `--mark-applied` o `--mark-pending`
- **Archivo nuevo**: `NNN_descripcion.sql`, con tres cifras y un número que no exista. Si cambia la sesión de MySQL (`SET time_zone`),
  que la restaure: las siguientes usan la misma conexión
- **En la base de este equipo** están aplicadas las quince primeras, pero sin registrar todavía: falta ejecutar una vez
  `migrate --baseline=015` y después `migrate`, que preguntará por la `016`, la `017` y la `018`, en ese orden (las de Planning no
  dependen de la `016`, pero sin ella el login da 500 y no se llega a "Mi semana")

## Qué hace cada una

- **Migración `006`** (2026-12-07): añade `rotatedAt` a `refresh_tokens`. Sin ella el login y el refresh dan
  500. Aplicada en la base de este equipo el 2026-12-07
- **Migración `007`** (2026-12-07): corrige las fechas que la app escribió con la sesión de MySQL en la zona
  del servidor. **Una sola vez y junto con el código que conecta en UTC** (`MySqlConnection`): aplicada dos
  veces, o con el código viejo, mueve las fechas. Sin ella el código nuevo funciona, pero las fechas guardadas
    antes quedan corridas el desfase del servidor (aquí 6 h: las sesiones viven 6 h de más). Aplicada en la
  base de este equipo el 2026-12-07
- **Migración `008`** (2026-12-07): `tokenValue` de `refresh_tokens` y `verification_tokens` pasa a
  comparación exacta (`utf8mb4_0900_bin`) con índice único. Independiente de la `007`. Sin ella todo
    funciona, pero buscar un token recorre la tabla y lo encuentra escrito en mayúsculas. Aplicada en la base
  de este equipo el 2026-12-07
- **Migración `009`** (2026-12-07): crea `training_exercises` ("Mis ejercicios"). Sin ella las rutas de
  `/training/` dan 500. Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día)
- **Migración `010`** (2026-12-07): crea `training_routines` y `training_routine_entries`. Va después de la
  `009` (sus entradas apuntan a `training_exercises`). Sin ella las rutas de rutinas y **borrar un ejercicio**
  dan 500 (`DeleteExercise` pregunta a las rutinas). Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día). Con
  ella, MySQL no deja borrar a mano una cuenta que tenga rutinas (error 1451): antes hay que borrar sus
  rutinas (ver Decisiones → Training)
- **Migración `011`** (2026-12-07): crea `training_workouts` (sesiones de entrenamiento). Va después de la `010`
  (apunta a `training_routines`). Sin ella entrenar una rutina da 500 al guardar y al pedir las últimas
  sesiones. Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día)
- **Migración `012`** (2026-12-11): añade `unilateral` a `training_exercises` (`TINYINT(1) NOT NULL DEFAULT 0`:
  los ejercicios que ya había quedan bilaterales). Va después de la `009`. Sin ella todas las rutas de ejercicios y
  de rutinas dan 500 (el adaptador lee la columna). Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día)
- **Migración `013`** (2026-12-12): crea `training_workout_entries` (la copia de cada entrada de la rutina en una
  sesión) y `training_workout_sets` (las series hechas, con su lado y sus repeticiones). Va después de la `011` y la
  `012`. Sin ella guardar una sesión y pedir las últimas dan 500. Las sesiones guardadas antes no tienen entradas y
  la página las pinta sin desplegable. Con ella, borrar un ejercicio deja sus entradas de sesión sin `exerciseId`
  (`SET NULL`), con su nombre. Aplicada en la base de este equipo antes del 2026-12-14 (encontrada así al revisarla ese día)
- **Migración `014`** (2026-12-12): añade `weightKg` (`DECIMAL(6,2) NULL`) a `training_workout_sets`, el peso que se
  levantó en cada serie. Va después de la `013`. Sin ella guardar una sesión y pedir las últimas dan 500. Las series
  guardadas antes quedan sin peso. Aplicada en la base de este equipo el 2026-12-14 por Claude, a petición del usuario, con una copia de seguridad antes (`mysqldump`); comprobado después leyendo con los casos de uso reales (ejercicios, rutinas, sesiones, estadísticas y progreso), sin errores
- **Migración `015`** (2026-12-14): crea `training_workouts_in_progress` (la sesión en curso, una por usuario: índice único
  en `ownerId`) y `training_workout_in_progress_sets` (sus casillas marcadas). Va después de la `014`. Sin ella **terminar
  una rutina da 500** (`RecordWorkout` mira la sesión en curso) y también las tres rutas de `/training/workouts/in-progress`.
  Borrar la rutina o la cuenta borra su sesión en curso (`CASCADE`); el `exerciseId` de las casillas no tiene clave
  foránea, así que un ejercicio se puede borrar igual. Aplicada en la base de este equipo el 2026-12-14 por Claude, a
  petición del usuario, con una copia de seguridad antes (`mysqldump`, en `~/jkapp-backups/`); comprobado después leyendo
  con los casos de uso reales (ejercicios, rutinas, sesiones, estadísticas, progreso y sesión en curso), sin errores
- **Migración `016`** (2026-12-15): crea `attempt_counters` (los contadores del límite de intentos). Independiente de las demás: no apunta a
  `users`, porque también se cuentan emails sin cuenta. **Sin ella dan 500 el login, el registro, recuperar la contraseña y reenviar la
  confirmación**, y `purge-expired-tokens` acaba en error. **Sin aplicar todavía** en la base de este equipo
- **Migración `017`** (2026-12-16): crea `planning_day_templates` y `planning_template_activities` ("Mis plantillas", spec 02).
  Solo necesita `users`: no depende de las de Training ni de la `016`. Sin ella las rutas de plantillas de `/planning/` dan 500.
  **Sin aplicar todavía** en la base de este equipo
- **Migración `018`** (2026-12-16): crea `planning_days`, `planning_applied_templates` y `planning_activities` ("Mi semana", spec 02).
  Solo necesita `users`: sus `templateId` no tienen clave foránea, para poder encontrar los días de una plantilla ya borrada. Sin ella
  fallan con 500 las rutas de la semana y de los días. **Sin aplicar todavía** en la base de este equipo

- Si el equipo usa una base que **ya tiene datos de antes del 2026-12-07**, revisar los ids: desde ese día
  `UUIDv7::fromString()` solo acepta v7 canónicos, y uno distinto da 500 al cargarse. Cada fila debe salir
  en 0 (consulta probada en MySQL 8.4; con la expresión en una variable `@v7` falla por mezcla de collations):

```sql
SELECT 'users.userId' AS columna, COUNT(*) AS fuera_de_regla FROM users WHERE NOT REGEXP_LIKE(userId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'roles.roleId', COUNT(*) FROM roles WHERE NOT REGEXP_LIKE(roleId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'user_roles.roleId', COUNT(*) FROM user_roles WHERE NOT REGEXP_LIKE(roleId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'user_roles.userId', COUNT(*) FROM user_roles WHERE NOT REGEXP_LIKE(userId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'verification_tokens.tokenId', COUNT(*) FROM verification_tokens WHERE NOT REGEXP_LIKE(tokenId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'verification_tokens.userId', COUNT(*) FROM verification_tokens WHERE NOT REGEXP_LIKE(userId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'refresh_tokens.tokenId', COUNT(*) FROM refresh_tokens WHERE NOT REGEXP_LIKE(tokenId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c')
UNION ALL SELECT 'refresh_tokens.userId', COUNT(*) FROM refresh_tokens WHERE NOT REGEXP_LIKE(userId, '^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$', 'c');
```
