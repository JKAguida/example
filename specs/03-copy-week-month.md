# SPEC 03 — Copiar lo planificado de una semana o de un mes

> **Estado:** Borrador
> **Depende de:** SPEC 02
> **Fecha:** 2026-12-16
> **Objetivo:** Copiar una semana planificada a otra, o un mes al siguiente, y poder deshacer la última copia.

## Por qué existe este spec

El spec 02 permite planificar, pero cada semana se llena desde cero.
Copiar sustituye a las plantillas de semana y de mes, que se descartaron allí.
El spec 02 está aprobado y sin implementar. Si su modelo cambia al escribirlo, este se repasa antes de aprobarse.

## Alcance

**Dentro:**

- Copiar la semana que se está viendo a otra semana, por defecto la siguiente.
- Copiar el mes de esa semana al mes siguiente, semana a semana.
- Elegir en cada copia si se incluyen las actividades sueltas.
- Sumar lo copiado a lo que ya hay en el destino, sin repetir lo que es igual.
- Confirmar antes, con las fechas de origen y de destino, y mostrar un resumen al terminar.
- Deshacer la última copia, también después de recargar o desde otro dispositivo.

**Fuera de alcance (para futuros specs):**

- Copiar un solo día.
- Copiar un mes a otro que no sea el siguiente.
- Copiar una semana a varias de una vez.
- Copias automáticas o repetición programada.
- Deshacer copias anteriores a la última, y rehacer.
- Vista de mes.

## Modelo de datos

### Conceptos nuevos en `Planning`

| Pieza | Qué es |
| --- | --- |
| `PlanCopy` | Agregado: la última copia de una persona. Guarda dueño, `CopyId`, tipo, origen, destino y cuándo |
| `CopyId` | UUIDv7 de una copia |
| `PlanningWeek` | Value object: siete fechas, de domingo a sábado |
| `PlanningMonth` | Value object: las semanas cuyo domingo cae en el mes |

Una persona tiene como mucho un `PlanCopy`. Otra copia lo sustituye.

`AppliedTemplate` y las `PlannedActivity` sueltas ganan dos datos:

- `copyId`: la copia que las añadió, o `null`.
- `copyTouched`: si se cambiaron a mano después de copiarse.

Las actividades de una plantilla no los llevan. Para ellas vale lo que diga su `AppliedTemplate`.

### Migración `019_create_planning_copies.sql`

```sql
CREATE TABLE planning_copies (
    ownerId CHAR(36) NOT NULL,
    copyId CHAR(36) NOT NULL,
    kind ENUM('week','month') NOT NULL,
    sourceStart DATE NOT NULL,
    sourceEnd DATE NOT NULL,
    targetStart DATE NOT NULL,
    targetEnd DATE NOT NULL,
    copiedAt TIMESTAMP NOT NULL,
    CONSTRAINT PK_planning_copies PRIMARY KEY (ownerId),
    CONSTRAINT FK_planning_copies_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

ALTER TABLE planning_applied_templates
    ADD COLUMN copyId CHAR(36) NULL,
    ADD COLUMN copyTouched TINYINT(1) NOT NULL DEFAULT 0,
    ADD INDEX IDX_planning_applied_templates_copy (ownerId, copyId);

ALTER TABLE planning_activities
    ADD COLUMN copyId CHAR(36) NULL,
    ADD COLUMN copyTouched TINYINT(1) NOT NULL DEFAULT 0,
    ADD INDEX IDX_planning_activities_copy (ownerId, copyId);
```

`copyId` no lleva clave foránea. Las marcas de copias anteriores se quedan y no significan nada, porque solo se busca la última.

## Comportamiento

### Qué día va a cuál

**Semana:** cada día va al mismo día de la semana elegida.

**Mes:**

- Un mes son las semanas cuyo domingo cae en él. La del 2026-12-27 al 2027-01-02 es de diciembre.
- La primera semana va a la primera del mes siguiente, la segunda a la segunda, y así.
- De un mes de 5 semanas a uno de 4, la quinta no se copia. El diálogo y el resumen lo dicen.
- De un mes de 4 a uno de 5, la quinta del destino no recibe nada.

| Origen | Destino |
| --- | --- |
| Semana del 2026-12-06 | Semana del 2027-01-03 |
| Semana del 2026-12-13 | Semana del 2027-01-10 |
| Semana del 2026-12-20 | Semana del 2027-01-17 |
| Semana del 2026-12-27 | Semana del 2027-01-24 |
| — | La del 2027-01-31 no recibe nada |

### Días pasados

- El origen puede ser cualquier semana o mes, también pasados.
- En el destino solo se rellena de hoy en adelante, con "hoy" en la zona del navegador.
- Un destino que ya terminó entero responde 400. También una semana copiada sobre sí misma.

### Qué se copia de cada día

| En el origen | En el destino |
| --- | --- |
| Plantilla sin retocar | Se aplica su versión actual y queda enlazada |
| Plantilla retocada ese día | Se copian sus actividades como están y queda `customized` |
| Actividades sueltas | Se copian si la casilla está marcada |
| Actividades de una plantilla ya borrada | Cuentan como sueltas |

- Todo lo copiado llega como pendiente, aunque en el origen esté hecho.
- Las actividades copiadas tienen un id nuevo.
- Una actividad que cruza la medianoche se copia con su día de inicio.

### Qué pasa con lo que ya había

- Nada de lo que hay en el destino se borra ni se cambia.
- Si la plantilla ya está en ese día, se queda la del destino y no se copia la del origen.
- Una suelta no se añade si el destino ya tenía otra suelta con el mismo título y el mismo horario.
- Dos actividades sin hora tienen el mismo horario.
- Por eso, repetir una copia no añade nada.

### Todo o nada

- La copia es una sola transacción. Si algo falla, no cambia ningún día.
- Si algún día pasaría de 100 actividades, responde 409 `PLANNED_DAY_FULL`, con las fechas en `data.dates`.
- Bloquea primero las plantillas, por id, y después los días de destino, por fecha. `PlanCopy` se guarda al final.
- Solo se crean o se bloquean los días que reciben algo.
- Una copia que no añade nada responde 200 y no sustituye a la última que se puede deshacer.

### Qué cuenta como cambiar a mano

- Editar una suelta copiada la marca como `copyTouched`.
- Editar o borrar una actividad de una plantilla copiada marca esa plantilla en ese día. "Volver a aplicar" también.
- Marcar o desmarcar como hecha no cuenta.
- Que se propague un cambio de la plantilla tampoco cuenta.

### Deshacer la última copia

1. Busca los días que tienen algo con el `copyId` de la última copia y los bloquea por fecha.
2. Quita las sueltas de esa copia que siguen pendientes y sin cambiar.
3. Quita las plantillas de esa copia sin cambiar, con sus actividades pendientes. Las hechas quedan como sueltas.
4. Conserva entero lo que se cambió a mano.
5. Borra el `PlanCopy`, así que no se puede deshacer dos veces.

- También quita lo copiado en días que ya pasaron, si sigue pendiente.
- El resumen dice cuántas actividades se quitaron y cuántas se conservaron por estar hechas o cambiadas.
- La petición lleva el `copyId`. Si ya no es el de la última copia, responde 404 y no cambia nada.

### API

Todas las rutas llevan `CheckAuthMiddleware`.

| Ruta | Datos |
| --- | --- |
| `GET /planning/copies/last` | — |
| `POST /planning/copies/week` | `sourceDate`, `targetDate`, `includeLoose`, `timeZone` |
| `POST /planning/copies/month` | `sourceDate`, `includeLoose`, `timeZone` |
| `POST /planning/copies/undo` | `copyId` |

- `sourceDate` y `targetDate` son cualquier fecha de la semana, como en `GET /planning/week`.
- El mes es el del domingo de la semana de `sourceDate`.
- `GET /planning/copies/last` devuelve `copy: null` si no hay nada que deshacer.

Respuesta de una copia:

```json
{
  "copy": {
    "id": "…",
    "kind": "week",
    "source": { "start": "2026-12-13", "end": "2026-12-19" },
    "target": { "start": "2026-12-20", "end": "2026-12-26" },
    "copiedAt": "2026-12-16T18:00:00Z"
  },
  "summary": {
    "daysChanged": 5,
    "activitiesAdded": 23,
    "templatesAlreadyThere": 1,
    "looseAlreadyThere": 0,
    "pastDaysSkipped": 0,
    "weeksNotCopied": 0
  }
}
```

Si no se añadió nada, `copy` es `null`. Deshacer responde `{ "removed": 20, "kept": 3 }`.

### Errores

| Situación | status | code |
| --- | --- | --- |
| Fecha o zona que no vale, o destino fuera del rango de `PlanDate` | 400 | `INVALID_INPUT` |
| Semana copiada sobre sí misma, o destino que ya terminó | 400 | `INVALID_INPUT` |
| Un día pasaría de 100 actividades | 409 | `PLANNED_DAY_FULL` (+ fechas en `data.dates`) |
| `copyId` que no es el de la última copia del usuario | 404 | `NOT_FOUND` |

Excepciones nuevas en `HandlerExceptions::$code_map`: `PlannedDayFullException` y `PlanCopyNotFoundException`.

### En "Mi semana"

- Botones "Copiar semana" y "Copiar mes". Si hay una copia que deshacer, también "Deshacer última copia".
- El diálogo de la semana muestra el origen y un selector de fecha para el destino, con la semana siguiente puesta.
- Si la semana siguiente ya terminó, el selector empieza en la semana actual.
- Al elegir una fecha, muestra su semana completa, de domingo a sábado. No deja elegir fechas anteriores a hoy.
- El diálogo del mes muestra cada semana de origen con su destino, y la que no se copia.
- Los dos llevan la casilla "Incluir actividades sueltas", marcada al abrir.
- El botón se apaga mientras responde el servidor.
- Al terminar se ve el resumen, con un enlace a la semana de destino.
- "Deshacer última copia" pide confirmación y dice qué copia es, con sus fechas.

## Plan de implementación

Requiere el spec 02 implementado. Su migración `018` tiene que estar aplicada.

1. **Semanas y meses.** Crear `PlanningWeek` y `PlanningMonth`, o ampliar lo que el spec 02 haya dejado para la semana. Prueba: tests de dominio con meses de 4 y 5 semanas y con el cambio de año.
2. **Recibir una copia.** Añadir a `PlannedDay` recibir lo copiado, las marcas y el límite, con `PlannedDayFullException`. Prueba: tests de dominio de cada fila de "Qué se copia de cada día".
3. **Quitar una copia.** Añadir a `PlannedDay` marcar lo cambiado a mano y deshacer por `copyId`. Prueba: tests de dominio con lo hecho, lo editado y lo propagado.
4. **Guardar las marcas.** Crear la migración `019` y ampliar el repositorio de días, su doble y su contrato. Prueba: tests de integración, y los del spec 02 siguen en verde.
5. **Guardar la última copia.** Crear `PlanCopy`, su repositorio, su doble y su contrato. Prueba: una segunda copia sustituye a la primera.
6. **Copiar la semana.** Crear `CopyWeek`, el colaborador `DayCopier`, su controller y su ruta. Prueba: `curl`, repitiendo la copia y con un destino ocupado.
7. **Copiar el mes.** Crear `CopyMonth` sobre `DayCopier`, su controller y su ruta. Prueba: `curl` de diciembre a enero y de enero a febrero.
8. **Deshacer.** Crear `GetLastCopy` y `UndoLastCopy`, sus controllers y rutas. Prueba: deshacer dos veces da 404 la segunda.
9. **Fechas en el navegador.** Crear `frontend/Planning/copy-range.js`, que calcula los rangos que enseña el diálogo. Prueba: tests en Node con los mismos casos del paso 1.
10. **Copiar desde "Mi semana".** Añadir los dos botones, sus diálogos y el resumen. Prueba: tests en Node y recorrido en el navegador.
11. **Deshacer desde "Mi semana".** Añadir el botón, su confirmación y su resumen. Prueba: copiar, recargar y deshacer en el navegador.
12. **Documentación.** Actualizar `docs/decisiones/planning.md`, `docs/decisiones/errores.md`, `docs/migraciones.md`, `docs/estado.md` y `CLAUDE.md`.

`DayCopier` no abre transacción ni despacha eventos, como `CreateUserService`. Lo comparten `CopyWeek` y `CopyMonth`.

## Criterios de aceptación

**Semana**

- [ ] Copiar la semana del 2026-12-13 a la del 2026-12-20 deja cada día en el mismo día de la semana.
- [ ] Se puede elegir como destino una semana que no es la siguiente.
- [ ] Copiar una semana sobre sí misma, o a una que ya terminó, responde 400.
- [ ] Copiar a la semana en curso un miércoles no cambia el domingo, el lunes ni el martes.

**Mes**

- [ ] Copiar diciembre de 2026 llena las semanas del 2027-01-03, 01-10, 01-17 y 01-24, y no toca la del 01-31.
- [ ] Copiar enero de 2027 a febrero no copia la semana del 2027-01-31, y el resumen lo dice.
- [ ] Desde la semana del 2026-12-27, "Copiar mes" copia diciembre.

**Qué se copia**

- [ ] Una plantilla sin retocar llega con su versión actual y recibe los cambios posteriores.
- [ ] Una retocada llega tal como estaba y no recibe cambios.
- [ ] Con la casilla sin marcar no se copia ninguna actividad suelta.
- [ ] Una actividad hecha llega como pendiente.

**Destino ocupado**

- [ ] Nada de lo que había en el destino cambia ni desaparece.
- [ ] Repetir la misma copia no añade ninguna actividad.
- [ ] Copiar un mes después de copiar una de sus semanas al mismo destino no duplica nada.
- [ ] Si un solo día pasaría de 100 actividades, responde 409 con su fecha y no cambia ningún día.

**Deshacer**

- [ ] Deshacer justo después de copiar deja el destino como estaba.
- [ ] Conserva las actividades hechas y las cambiadas, y el resumen da el número.
- [ ] Sigue disponible al recargar y desde otro navegador con la misma cuenta.
- [ ] Deshacer quita también las actividades que llegaron al propagar un cambio de la plantilla copiada.
- [ ] Un `copyId` antiguo, ajeno o ya deshecho responde 404 y no cambia nada.
- [ ] Una copia que no añade nada no hace perder la posibilidad de deshacer la anterior.

**Lo que ya había**

- [ ] Los criterios de aceptación del spec 02 se siguen cumpliendo.
- [ ] `composer test` y `composer test-frontend` terminan bien, y `vendor/bin/phpstan analyse` no da errores.

## Decisiones

**Decididas por el usuario**

- **Sí:** el mes se copia semana a semana. Se descartaron la misma fecha, que cambia el día de la semana, y el enésimo día, que mezcla semanas.
- **Sí:** sumar a lo que ya hay. Se descartaron saltarse los días ocupados y sustituirlos.
- **Sí:** no repetir una suelta igual. Precio: si la renombraste en el destino, otra copia la vuelve a añadir.
- **Sí:** elegir en cada copia si van las sueltas. Se descartaron siempre y nunca.
- **Sí:** las plantillas llegan enlazadas, y las retocadas siguen separadas. Es coherente con el spec 02.
- **Sí:** elegir la semana de destino. El mes va solo al siguiente.
- **Sí:** todo o nada. Precio: una transacción toca hasta 35 días y los bloquea mientras copia.
- **Sí:** rellenar solo de hoy en adelante. El pasado cuenta lo que ocurrió.
- **Sí:** confirmar antes y poder deshacer.
- **Sí:** deshacer conserva lo hecho y lo cambiado a mano.
- **Sí:** solo la última copia, sin plazo. Se descartaron el límite de 24 horas y el botón solo en el resumen.
- **Sí:** marcar lo copiado en cada día. Se descartó una lista de ids en `PlanCopy`: los ids cambian al propagar una plantilla.

**Propuestas por Claude (revisables)**

- **Sí:** `copyTouched` en vez de borrar la marca al cambiar algo. Sin ella, el resumen no puede contar lo conservado.
- **Sí:** un `code` propio, `PLANNED_DAY_FULL`. La página tiene que nombrar los días que lo impiden.
- **Sí:** una migración nueva, sin tocar la `018` del spec 02, que ya está aprobado.
- **Sí:** mandar el `copyId` al deshacer. Una pestaña vieja no deshace otra copia.
- **Sí:** un selector de fecha normal. El de semana del navegador (`type="week"`) empieza en lunes.
- **Sí:** calcular los rangos también en el navegador, solo para enseñarlos. Precio: la regla está escrita dos veces, y los mismos casos de prueba la vigilan.

## Riesgos

| Riesgo | Mitigación |
| --- | --- |
| El spec 02 cambia al implementarlo | Este sigue en borrador y se repasa antes de aprobarlo. |
| Copiar un mes choca con otra petición sobre los mismos días | Mismo orden de bloqueo que el spec 02: plantillas y después días, por fecha. |
| Deshacer una copia antigua quita planificación que ya se daba por buena | La confirmación muestra el tipo, las fechas y cuándo se copió. |
| Los diálogos enseñan un rango distinto del que copia el servidor | Los mismos casos en los tests de PHP y de Node. El resumen usa las fechas del servidor. |
| La zona del navegador está mal puesta | "Hoy" se desplaza un día. Se acepta, como en el spec 02. |

## Lo que **no** está en este spec

- Copiar un solo día.
- Copiar un mes a otro que no sea el siguiente.
- Copiar una semana a varias de una vez.
- Copias automáticas.
- Deshacer más de una copia, o rehacer.
- Vista de mes.

Cada una, si llega, va en su propio spec.
