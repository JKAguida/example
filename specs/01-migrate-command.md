# SPEC 01 — Comando para consultar y aplicar migraciones

> **Estado:** Implementado
> **Depende de:** ninguno
> **Fecha:** 2026-12-14
> **Objetivo:** Saber desde `bin/cli.php` qué migraciones están aplicadas y cuáles pendientes, y decidir una por una si se aplican.

## Por qué existe este spec

Hoy las migraciones se aplican a mano y lo aplicado se apunta en `docs/migraciones.md`.
Nada en la base dice qué tiene puesto: el 2026-12-14 hubo que revisarla para descubrir que `009`-`013` ya estaban.
El comando `migrate` quedó pospuesto el 2026-12-07 (`docs/estado.md`) con una pregunta abierta: por dónde empezar en una base que ya existe.
Este spec la cierra.

## Alcance

**Dentro:**

- `php bin/cli.php migrate-status`: lista cada migración con su estado. No pregunta ni escribe en la base.
- `php bin/cli.php migrate`: muestra la misma lista y pregunta por cada pendiente, en orden numérico.
- Saltarse una pendiente, con una segunda confirmación, y continuar con la siguiente.
- `migrate --baseline=NNN`: registra como aplicadas, sin ejecutarlas, todas las migraciones hasta `NNN` incluida.
- `migrate --mark-applied=NNN` y `migrate --mark-pending=NNN`: resuelven una migración incompleta.
- Tabla `schema_migrations`, creada por el propio comando.
- Aviso, sin bloqueo, si cambió el archivo de una migración ya registrada.
- Mover la preparación del correo en `bin/cli.php` al comando `create-admin`.
- `TestDatabase` usa la clase nueva para listar y ordenar las migraciones.

**Fuera de alcance (para futuros specs):**

- Aplicar sin preguntar (`--yes`), para despliegues automáticos.
- Deshacer migraciones (`rollback`, archivos `down`).
- Generar archivos de migración.
- Hacer la copia de seguridad antes de migrar. Sigue siendo manual, con `mysqldump`.
- Soporte para PostgreSQL.

## Modelo de datos

### Tabla `schema_migrations`

La crea el comando y no es un archivo de `database/migrations/`: tiene que existir antes de registrar la primera.

```sql
CREATE TABLE schema_migrations (
    number CHAR(3) NOT NULL,
    fileName VARCHAR(255) NOT NULL,
    status ENUM('incomplete', 'applied') NOT NULL,
    checksum CHAR(64) NOT NULL,
    recordedAt TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT PK_schema_migrations PRIMARY KEY (number)
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Convenciones:

- `number` son las tres cifras con las que empieza el archivo (`015`). Es lo que se escribe en las opciones.
- `checksum` es el SHA-256 del contenido del archivo al registrarlo.
- `recordedAt` es cuándo se registró. En una migración marcada con `--baseline` no es cuándo se aplicó.
- Una migración pendiente no tiene fila.
- `migrate-status` nunca crea la tabla. La crean `--baseline` y la primera migración que se acepta.

### Estados que se muestran

| Estado | Condición |
| --- | --- |
| aplicada | Fila con `status = 'applied'` |
| incompleta | Fila con `status = 'incomplete'`: se empezó y no consta que terminara |
| pendiente | Archivo sin fila |

Avisos que acompañan a una fila, sin cambiar su estado:

- **modificada después de registrarse**: el SHA-256 del archivo no coincide con `checksum`.
- **falta el archivo**: hay fila, pero ningún archivo tiene ese número.

### Clases nuevas

En `src/Shared/Infrastructure/Persistence/Migration/`:

| Clase | Responsabilidad |
| --- | --- |
| `MigrationFile` | Un archivo: número, nombre, SQL y checksum |
| `MigrationDirectory` | Lee la carpeta y devuelve los archivos en orden numérico |
| `MigrationState` | Enum: `Applied`, `Incomplete`, `Pending` |
| `MigrationStatus` | Una línea del listado: número, nombre, estado y avisos |
| `MigrationRegistry` | Lee y escribe `schema_migrations` |
| `Migrator` | Estado, baseline, aplicar y resolver incompletas |
| `MigrationException` | Todo rechazo o fallo, con un mensaje que dice qué hacer |

`bin/cli.php` solo lee argumentos, pregunta e imprime.

## Comportamiento

### Reglas de la carpeta

- Cada `.sql` debe llamarse `NNN_descripcion.sql`. Uno con otro formato es un error que lo nombra.
- Dos archivos con el mismo número son un error que nombra a los dos.
- Una carpeta sin migraciones es un error.

### Base sin registro

Una base está "sin registro" si tiene tablas y `schema_migrations` no existe o está vacía.

- `migrate` termina con código 1 sin aplicar nada y explica `--baseline`.
- `migrate-status` lista los archivos, avisa de que no se sabe cuáles están aplicados y termina con código 0.
- `--baseline=NNN` solo funciona en este caso. Con filas ya registradas, o con la base vacía, se niega.
- `NNN` tiene que ser el número de un archivo que existe.

En una base vacía no hace falta baseline: todas las migraciones salen como pendientes.

### Recorrido de `migrate`

1. Si hay una incompleta, termina con código 1 y muestra las dos opciones para resolverla.
2. Si la base está sin registro, termina con código 1 (ver arriba).
3. Muestra el listado. Si no hay pendientes, lo dice y termina con código 0.
4. Si la entrada no es una terminal, termina con código 1 sin aplicar nada.
5. Por cada pendiente, pregunta:

```
¿Aplicar 016_ejemplo.sql? [y/N]
```

6. Con `y` o `Y`, la aplica. Cualquier otra respuesta, también Enter, lleva a la segunda pregunta:

```
¿Seguro que quieres saltarte 016_ejemplo.sql? Las siguientes pueden depender de ella. [y/N]
```

7. Con `y` o `Y`, pasa a la siguiente y la saltada sigue pendiente. Con otra respuesta, vuelve a la pregunta del paso 5 para la misma migración.
8. Al final muestra cuántas se aplicaron y cuántas se saltaron, y termina con código 0.

Ctrl+D cancela con código 1, como en `create-admin`. Lo ya aplicado queda aplicado y registrado.

### Aplicar una migración

1. Inserta su fila con `status = 'incomplete'` y su checksum.
2. Ejecuta el archivo entero.
3. Cambia la fila a `applied`.

Si el SQL falla, la fila queda `incomplete` y el comando se detiene con código 1, sin preguntar por las siguientes.
El mensaje lleva el nombre del archivo, el error de MySQL y las dos opciones para resolverla.

### Resolver una incompleta

- `--mark-applied=NNN`: la terminaste a mano. La fila pasa a `applied` con el checksum actual del archivo.
- `--mark-pending=NNN`: deshiciste a mano lo que se hizo. Se borra la fila y `migrate` vuelve a preguntar por ella.
- Las dos se niegan si la migración no está incompleta.
- Ninguna ejecuta SQL de la migración. `migrate` acepta una sola opción por ejecución.

## Plan de implementación

1. **Listado de archivos.** Crear `MigrationException`, `MigrationFile` y `MigrationDirectory`, con sus tests en `tests/Shared/Infrastructure/Persistence/Migration/`. Prueba: devuelve `001`-`015` en orden.
2. **Tests sobre el listado nuevo.** `TestDatabase::migrations()` usa `MigrationDirectory`. Sigue ejecutando el SQL por su cuenta. Prueba: `composer test` en verde.
3. **Correo solo en `create-admin`.** Mover el `addListener()` de `UserRegistered` a ese `case` de `bin/cli.php`. Prueba: `seed-roles` funciona sin variables SMTP y `create-admin` sigue mandando el correo.
4. **Consultar el estado.** Crear `MigrationState`, `MigrationStatus`, la lectura de `MigrationRegistry` y el estado en `Migrator`. Registrar `MigrationDirectory` en `SharedContainerConfig` con su ruta. Prueba: tests contra MySQL.
5. **`migrate-status`.** Añadir el comando a `bin/cli.php` y a los dos mensajes de argumentos válidos. Prueba: en la base de este equipo avisa de que no hay registro y no crea la tabla.
6. **Baseline.** Añadir la creación de la tabla, `Migrator::baseline()` y `migrate --baseline=NNN`. `migrate` sin opciones muestra el estado y todavía no aplica. Prueba: tras `--baseline=015`, `migrate-status` da las quince como aplicadas.
7. **Aplicar y resolver.** Añadir a `Migrator` aplicar, marcar como aplicada y marcar como pendiente, con sus tests. Conectar `--mark-applied` y `--mark-pending`. Prueba: una migración de dos sentencias cuya segunda falla queda incompleta.
8. **Preguntas de `migrate`.** Conectar el recorrido interactivo y el rechazo sin terminal. Prueba: recorrerlo en una terminal sobre una base desechable.
9. **Documentación.** Actualizar `docs/decisiones/infraestructura.md`, `docs/migraciones.md`, `docs/estado.md` y, en `CLAUDE.md`, la sección Comandos y la línea de "Pospuesto".

Los tests que necesitan una base vacía o con migraciones de mentira usan una base propia.
Su nombre pasa por `TestDatabaseName`, y sus archivos `.sql` van en una carpeta temporal. No tocan el esquema que comparten los demás tests.

## Criterios de aceptación

**Consultar**

- [x] `migrate-status` muestra cada archivo de `database/migrations/` con su estado, en orden numérico.
- [x] `migrate-status` en una base sin `schema_migrations` no crea la tabla.
- [x] Al cambiar un archivo ya registrado, sale como "modificada después de registrarse" y `migrate` sigue funcionando.

**Primera vez**

- [x] `migrate` en una base con tablas y sin registro termina con código 1 y no ejecuta ninguna migración.
- [x] `migrate --baseline=015` registra quince filas `applied` y no ejecuta el SQL de ninguna.
- [x] Un segundo `--baseline` se niega y no cambia ninguna fila.
- [x] `--baseline=999` se niega porque ese archivo no existe.
- [x] En una base vacía, aceptar las quince migraciones crea las mismas tablas que aplicarlas a mano.

**Decidir una por una**

- [x] Contestar `y` aplica la migración y la registra como `applied`.
- [x] Pulsar Enter no aplica nada y lleva a la pregunta de saltar.
- [x] Confirmar el salto pasa a la siguiente, y la saltada sigue saliendo como pendiente en `migrate-status`.
- [x] No confirmar el salto vuelve a preguntar por la misma migración.
- [x] `echo y | php bin/cli.php migrate` con pendientes termina con código 1 y no aplica nada.

**Fallos**

- [x] Si falla la segunda sentencia de una migración, queda `incomplete` y no se pregunta por las siguientes.
- [x] Con una incompleta, `migrate` termina con código 1 y muestra `--mark-applied` y `--mark-pending`.
- [x] `--mark-applied` la deja aplicada, y `--mark-pending` la devuelve a pendiente.
- [x] Las dos opciones se niegan con una migración que no está incompleta.

**Lo que ya había**

- [x] `seed-roles`, `purge-expired-tokens`, `migrate` y `migrate-status` funcionan sin variables SMTP en el `.env`.
- [x] `create-admin` sigue enviando el correo de confirmación.
- [x] `composer test` termina en "OK" y `vendor/bin/phpstan analyse` no da errores.

## Decisiones

- **Sí:** marcar la base existente con `--baseline=NNN`. Es explícito y se hace una vez por equipo.
- **No:** deducir lo aplicado mirando el esquema. No sirve para la `007`, que solo cambia datos.
- **No:** dar todas por aplicadas la primera vez. Un equipo atrasado se saltaría migraciones en silencio.
- **No:** preguntar de forma interactiva cuál fue la última. Es fácil contestar a la ligera.
- **Sí:** confirmar cada migración y poder saltarse una, con segunda confirmación. Lo pidió el usuario en lugar de aplicar todas con una sola respuesta.
- **Sí:** una saltada sigue pendiente. Evita guardar otro estado y no deja que se olvide. Precio: vuelve a preguntar cada vez.
- **Sí:** `migrate-status` aparte. Consultar no obliga a contestar una pregunta por cada pendiente.
- **Sí:** registrar la migración como incompleta antes de ejecutarla y bloquear si falla. MySQL no deshace un `CREATE` ni un `ALTER`, y repetir la `007` mueve las fechas.
- **No:** reintentar sola la que falló. Puede chocar con lo ya creado o repetir cambios de datos.
- **Sí:** resolver con `--mark-applied` y `--mark-pending`. Quien revisó la base dice cuál de las dos cosas hizo.
- **Sí:** lógica en `Shared/Infrastructure`, sin caso de uso ni puertos. Archivos SQL y tablas son detalle técnico, sin regla de negocio. Precio: se prueba contra MySQL, sin fakes.
- **Sí:** avisar de un archivo modificado sin bloquear. Precio: corregir un comentario también hace saltar el aviso, y no se puede silenciar.
- **Sí:** negarse sin terminal. `--yes` llegará, si llega, con el despliegue automático.
- **Sí:** preparar el correo solo en `create-admin`, el único comando que lo usa. Un equipo nuevo puede crear sus tablas sin SMTP.
- **Sí:** compartir con `TestDatabase` solo el listado. Un fallo al registrar o aplicar no tumba los demás tests de integración.

## Riesgos

| Riesgo | Mitigación |
| --- | --- |
| Saltarse una migración de la que depende otra | La segunda pregunta lo avisa. Si la siguiente falla por eso, queda incompleta y bloquea. |
| Aplicar más tarde una saltada, ya fuera de orden | No se detecta. Quien la aplica revisa su nota en `docs/migraciones.md`. |
| `--baseline` con un número demasiado alto da por aplicado lo que no está | El comando no puede saberlo. Se corrige borrando `schema_migrations` a mano y repitiendo el baseline. |
| Una migración mezcla sentencias que sí se aplicaron con una que falló | Queda incompleta. El mensaje pide revisar la base antes de elegir una opción. |
| Dos `migrate` a la vez sobre la misma base | La clave primaria rechaza el segundo `INSERT` antes de ejecutar el SQL, y ese proceso se detiene. |
| La migración de un archivo cambia la sesión (`SET time_zone`) | Las siguientes usan la misma conexión. Una migración que cambie la sesión a otro valor debe restaurarlo. |

## Lo que **no** está en este spec

- Aplicar sin preguntar (`--yes`).
- Deshacer migraciones.
- Generar archivos de migración.
- Copias de seguridad automáticas.
- PostgreSQL.

Cada una, si llega, va en su propio spec.
