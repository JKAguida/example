# SPEC 02 — Plantillas de día y planificación semanal por horas

> **Estado:** Implementado
> **Depende de:** ninguno
> **Fecha:** 2026-12-16
> **Objetivo:** Planificar cada semana, de domingo a sábado, aplicando plantillas de día y añadiendo actividades sueltas con su horario.

## Por qué existe este spec

La app sabe qué ejercicios tocan, pero no ayuda a organizar el día.
La idea completa incluye también copiar semanas y meses, y no cabe en un solo spec.
Este deja la planificación utilizable por sí sola. El spec 03 añadirá las copias sobre este modelo.

Dos decisiones se apartan de lo que ya hay y conviene tenerlas presentes:

- La semana empieza el domingo. Las estadísticas de Training siguen contando de lunes a domingo hasta que tengan su propio spec.
- Un cambio en una plantilla llega a los días ya planificados, con un evento de dominio. Es el primero que no manda un correo.

## Alcance

**Dentro:**

- Bounded context nuevo `Planning`, con rutas `/planning/...` y tablas `planning_*`.
- Crear, listar, editar y borrar plantillas de día.
- Ver un día con su horario y elegir otro desde la tira de su semana, de domingo a sábado, o desde el calendario del mes.
- Aplicar varias plantillas a un día, volver a aplicarlas y quitarlas.
- Añadir, editar y borrar actividades de un día que no vienen de una plantilla.
- Actividades con inicio y fin, o sin hora. Pueden cruzar la medianoche.
- Un color por actividad, elegido de una paleta fija.
- Marcar y desmarcar una actividad como hecha.
- Actualizar los días de hoy en adelante al editar o borrar una plantilla.
- Avisar de los cruces de horario sin impedirlos.
- Páginas "Mi semana", con la línea de tiempo de un día, y "Mis plantillas", y sus enlaces en la navegación.
- Llevar a `Shared` la parte común de `UserTimeZone`.

**Fuera de alcance (para futuros specs):**

- Copiar una semana a la siguiente y un mes al siguiente (spec 03).
- Plantillas de semana o de mes con nombre. Se descartaron a favor de copiar.
- Pasar las estadísticas de Training a semanas de domingo a sábado.
- Recordatorios por correo o del navegador.
- Enlazar una actividad con una rutina de Training.
- Arrastrar actividades para moverlas o cambiar su duración.
- Cambiar una actividad de fecha. Se borra y se crea en el otro día.
- Vista de mes con las actividades. El calendario del mes solo sirve para elegir el día.

## Modelo de datos

### Agregados

| Agregado | Identidad | Qué contiene |
| --- | --- | --- |
| `DayTemplate` | `DayTemplateId` | Dueño, nombre y de 1 a 50 `TemplateActivity` |
| `PlannedDay` | Dueño + `PlanDate` | Sus `AppliedTemplate` y sus `PlannedActivity` |

- `TemplateActivity`: id propio y `ActivityDetails`.
- `PlannedActivity`: id propio, `ActivityDetails`, si está hecha y, si vino de una plantilla, `templateId` y `templateActivityId`.
- `AppliedTemplate`: `templateId` y `customized` (si se retocó a mano ese día).
- `ActivityDetails`: título, notas, `TimeSlot` opcional y `ActivityColor`. Es lo que se copia de la plantilla al día.

Planning tiene su propio `OwnerId`, como Training. Su dominio no importa nada de Auth ni de Training.

### Reglas de los valores

| Valor | Regla |
| --- | --- |
| `DayTemplateName` | De 1 a 60 caracteres, único por usuario, misma collation que el nombre de una rutina |
| `ActivityTitle` | De 1 a 100 caracteres |
| `ActivityNotes` | Opcional, hasta 500 caracteres |
| `TimeSlot` | Inicio y fin `HH:MM`, de 00:00 a 23:59. Van los dos o ninguno |
| `ActivityColor` | `gray`, `red`, `orange`, `yellow`, `green`, `teal`, `blue` o `purple` |
| `PlanDate` | Fecha real `YYYY-MM-DD`, de 2000-01-02 (domingo) a 2099-12-26 (sábado) |

Convenciones del horario:

- La fecha y las horas son locales, sin zona ni UTC. "09:00" sigue siendo las 09:00 si viajas.
- Si el fin es menor que el inicio, la actividad termina al día siguiente: `23:00`-`07:00`.
- Un fin `00:00` es la medianoche con la que acaba ese día.
- Inicio y fin iguales no valen. Así, ninguna actividad llega a 24 horas.
- La actividad pertenece al día en que empieza.

Límite por día: 100 actividades. Se comprueba al añadir una y al aplicar una plantilla, nunca al propagar un cambio.

### Tablas

`017_create_planning_templates.sql`:

```sql
CREATE TABLE planning_day_templates (
    templateId CHAR(36) NOT NULL,
    ownerId CHAR(36) NOT NULL,
    name VARCHAR(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci NOT NULL,
    createdAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updatedAt TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT PK_planning_day_templates PRIMARY KEY (templateId),
    CONSTRAINT UQK_planning_day_templates_owner_name UNIQUE KEY (ownerId, name),
    CONSTRAINT FK_planning_day_templates_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE planning_template_activities (
    activityId CHAR(36) NOT NULL,
    templateId CHAR(36) NOT NULL,
    title VARCHAR(100) NOT NULL,
    notes VARCHAR(500) NULL,
    startTime TIME NULL,
    endTime TIME NULL,
    color ENUM('gray','red','orange','yellow','green','teal','blue','purple') NOT NULL,
    CONSTRAINT PK_planning_template_activities PRIMARY KEY (activityId),
    INDEX IDX_planning_template_activities_template (templateId),
    CONSTRAINT FK_planning_template_activities_templates FOREIGN KEY (templateId) REFERENCES planning_day_templates(templateId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

`018_create_planning_days.sql`:

```sql
CREATE TABLE planning_days (
    ownerId CHAR(36) NOT NULL,
    planDate DATE NOT NULL,
    CONSTRAINT PK_planning_days PRIMARY KEY (ownerId, planDate),
    CONSTRAINT FK_planning_days_users FOREIGN KEY (ownerId) REFERENCES users(userId) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE planning_applied_templates (
    ownerId CHAR(36) NOT NULL,
    planDate DATE NOT NULL,
    templateId CHAR(36) NOT NULL,
    customized TINYINT(1) NOT NULL,
    CONSTRAINT PK_planning_applied_templates PRIMARY KEY (ownerId, planDate, templateId),
    INDEX IDX_planning_applied_templates_template (ownerId, templateId, planDate),
    CONSTRAINT FK_planning_applied_templates_days FOREIGN KEY (ownerId, planDate) REFERENCES planning_days(ownerId, planDate) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE TABLE planning_activities (
    activityId CHAR(36) NOT NULL,
    ownerId CHAR(36) NOT NULL,
    planDate DATE NOT NULL,
    title VARCHAR(100) NOT NULL,
    notes VARCHAR(500) NULL,
    startTime TIME NULL,
    endTime TIME NULL,
    color ENUM('gray','red','orange','yellow','green','teal','blue','purple') NOT NULL,
    done TINYINT(1) NOT NULL,
    templateId CHAR(36) NULL,
    templateActivityId CHAR(36) NULL,
    CONSTRAINT PK_planning_activities PRIMARY KEY (activityId),
    INDEX IDX_planning_activities_day (ownerId, planDate),
    CONSTRAINT FK_planning_activities_days FOREIGN KEY (ownerId, planDate) REFERENCES planning_days(ownerId, planDate) ON DELETE CASCADE
) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

`templateId` no tiene clave foránea en las tablas del día. El listener necesita encontrar los días de una plantilla que ya se borró.

### Cambio en `Shared`

- `UserTimeZone` pasa a `App\Shared\Domain\ValueObject`, con `create()`, `value()` y un `dateOf()` nuevo, que da la fecha local de un instante.
- `weekOf()`, que cuenta de lunes a domingo, pasa a `App\Training\Domain\ValueObject\TrainingWeek`. Su resultado no cambia.

## Comportamiento

### Aplicar y quitar una plantilla

- Aplicar copia sus actividades al día. Las sueltas y las de otras plantillas no se tocan.
- Una plantilla está como mucho una vez en cada día.
- Volver a aplicarla sustituye sus actividades pendientes por las actuales de la plantilla y quita la marca `customized`.
- Quitarla borra sus actividades pendientes. Las hechas se quedan como sueltas.

### Retocar un día

- Editar o borrar una actividad que vino de una plantilla marca esa plantilla como `customized` en ese día.
- Marcarla como hecha, o desmarcarla, no la separa.
- La separación es de esa plantilla en ese día. Las demás del mismo día siguen actualizándose.
- La página muestra "Modificada este día" y el botón "Volver a aplicar".

### Editar una plantilla

1. `UpdateDayTemplate` guarda la plantilla, confirma la transacción y despacha `DayTemplateUpdated`.
2. El evento lleva el dueño, el id de la plantilla y la fecha de hoy en la zona del navegador.
3. El listener llama al caso de uso `SyncDaysWithTemplate`, que abre su propia transacción.
4. En cada día desde hoy que la tiene sin retocar, sustituye las actividades pendientes por las actuales.
5. Una actividad hecha no se toca, y la de la plantilla con el mismo `templateActivityId` no se vuelve a añadir.

Las actividades de una plantilla conservan su id al editarla. El formulario manda el `id` de las que ya existían y `null` en las nuevas.

### Borrar una plantilla

1. `DeleteDayTemplate` la borra, confirma y despacha `DayTemplateDeleted`, con los mismos datos.
2. El listener llama a `ClearDeletedTemplateFromDays`.
3. En cada día desde hoy que la tenía sin retocar, borra las actividades pendientes. Las hechas se quedan como sueltas.
4. Los días pasados y los retocados conservan todas sus actividades.

Al leer, una referencia a una plantilla que ya no existe se trata como si no hubiera plantilla.
La página pide confirmación antes de borrar y explica qué pasa con los días futuros.

### Si falla el listener

La petición responde 500 y la plantilla ya está guardada o borrada. Los días se actualizan todos o ninguno.

- Al editar, guardar otra vez la plantilla pone los días al día.
- Al borrar, no se puede repetir: los días futuros conservan sus actividades y se quitan a mano.

### Dos peticiones a la vez

- Cada petición cambia una sola cosa y bloquea la fila del día (`SELECT … FOR UPDATE`) hasta guardar. Si el día no existe, antes lo crea vacío.
- Cambios en actividades distintas se conservan los dos. En la misma actividad gana el último.
- Aplicar y propagar bloquean primero la plantilla y después los días, por fecha. Así no se guarda una versión vieja ni se bloquean entre sí.

### API

Todas las rutas llevan `CheckAuthMiddleware`.

| Ruta | Datos |
| --- | --- |
| `GET /planning/templates` | — |
| `POST /planning/templates/create` | `name`, `activities` |
| `POST /planning/templates/update` | `templateId`, `name`, `activities`, `timeZone` |
| `POST /planning/templates/delete` | `templateId`, `timeZone` |
| `GET /planning/week?date=YYYY-MM-DD` | La semana que contiene esa fecha |
| `POST /planning/days/templates/apply` | `date`, `templateId` |
| `POST /planning/days/templates/remove` | `date`, `templateId` |
| `POST /planning/activities/create` | `date` y los datos de la actividad |
| `POST /planning/activities/update` | `date`, `activityId` y los datos de la actividad |
| `POST /planning/activities/done` | `date`, `activityId`, `done` |
| `POST /planning/activities/delete` | `date`, `activityId` |

- Los datos de una actividad son `title`, `notes`, `start`, `end` y `color`.
- Las rutas que cambian un día devuelven el día entero, y la página lo repinta.
- La semana trae siempre siete días, aunque estén vacíos, y `carriedOver`: las actividades del sábado anterior que siguen en el domingo.

```json
{
  "start": "2026-12-13",
  "carriedOver": [],
  "days": [
    {
      "date": "2026-12-13",
      "templates": [{ "id": "…", "name": "Día de oficina", "customized": false }],
      "activities": [
        {
          "id": "…", "title": "Dormir", "notes": null,
          "start": "23:00", "end": "07:00", "color": "blue",
          "done": false, "templateId": null
        }
      ]
    }
  ]
}
```

Las actividades salen primero las que no tienen hora. Después van por inicio, título e id.

### Errores

| Situación | status | code |
| --- | --- | --- |
| Plantilla inexistente, ajena o con el id mal escrito | 404 | `NOT_FOUND` |
| Actividad que no está en ese día del usuario | 404 | `NOT_FOUND` |
| Nombre de plantilla que el usuario ya usa | 409 | `UNIQUE_EXCEPTION` |
| Valor que no cumple las reglas, zona desconocida o límite superado | 400 | `INVALID_INPUT` |
| `id` de actividad que no es de la plantilla que se edita | 400 | `INVALID_INPUT` |

Excepciones nuevas en `HandlerExceptions::$code_map`: `DayTemplateNotFoundException`, `PlannedActivityNotFoundException` y `DayTemplateNameAlreadyExistsException`.

### Páginas

**"Mi semana"** (`frontend/Planning/Week/week.html`):

- Arriba, una tira con los siete días de la semana, de domingo a sábado. Al abrir, el día elegido es hoy.
  "‹" y "›" cambian de semana y "Hoy" vuelve al día de hoy.
- "Ver mes" despliega el calendario del mes del día elegido, de domingo a sábado, con "‹" y "›" para cambiar de mes.
  Elegir un día lo cierra y muestra ese día. Escape también lo cierra y devuelve el foco al botón.
- Debajo, la línea de tiempo del día elegido, de 00:00 a 24:00. El alto de cada bloque es su duración.
  Es igual en el móvil y en el ordenador.
- Las actividades sin hora van en una zona encima de la línea de tiempo.
- Un clic en un hueco abre el formulario con esa hora, redondeada a 30 minutos, y una hora de duración.
- Un clic en una actividad abre el formulario para editarla. Cada día tiene también un botón "Añadir".
- Una actividad que cruza la medianoche se pinta en los dos días. La segunda parte indica que viene del día anterior.
- Las que se cruzan se pintan lado a lado, con un aviso en texto que nombra a la otra.

**"Mis plantillas"** (`frontend/Planning/Templates/templates.html`):

- Lista de plantillas con crear, editar y borrar, según el patrón de "Mis rutinas".
- Las actividades se añaden y editan con el mismo formulario que en la semana.

Los cruces los calcula el navegador, que ya los necesita para colocar los bloques. El servidor ni los rechaza ni los informa.

## Plan de implementación

1. **Zona horaria compartida.** Mover `UserTimeZone` a `Shared`, añadir `dateOf()` y crear `TrainingWeek`. Prueba: los tests de Training siguen en verde con los mismos resultados.
2. **Valores de Planning.** Crear los value objects y `ActivityDetails`, y añadir `tests/Planning/` a las tres suites de `phpunit.xml`. Prueba: tests de dominio, con medianoche y fechas imposibles.
3. **`DayTemplate`.** Crear la entidad, sus dos eventos, las excepciones y la interfaz del repositorio. Prueba: tests de dominio.
4. **Guardar plantillas.** Crear la migración `017`, el repositorio de MySQL, su doble en memoria y el contrato que comparten. Prueba: tests de integración.
5. **API de plantillas.** Crear los casos de uso de crear, listar, editar y borrar, sus controllers, `PlanningRouter` y la configuración de DI. Registrar el router, el contenedor y los errores. Prueba: `curl` con sesión y `RouterTest`.
6. **Página "Mis plantillas".** Crear la página, el formulario de actividad compartido, la paleta de colores y el enlace en `jk-navigation`. Prueba: tests en Node y recorrido en el navegador.
7. **`PlannedDay`.** Crear la entidad con aplicar, quitar, sincronizar, limpiar y los cambios de actividades. Prueba: tests de dominio de cada regla de "Comportamiento".
8. **Guardar días.** Crear la migración `018`, el repositorio con bloqueo, su doble y su contrato. Prueba: dos conexiones a la vez sobre el mismo día no pierden cambios.
9. **Semana y actividades.** Crear `GetPlannedWeek` y los cuatro casos de uso de actividades, con sus controllers y rutas. Prueba: `curl`, con una actividad del sábado que sigue el domingo.
10. **Aplicar y quitar plantillas.** Crear los dos casos de uso, sus controllers y rutas. Prueba: aplicar dos plantillas al mismo día y quitar una.
11. **Propagar cambios.** Crear `SyncDaysWithTemplate`, `ClearDeletedTemplateFromDays` y sus listeners, y registrarlos en `public/index.php`. Prueba: editar y borrar por HTTP, con días pasados, retocados y con actividades hechas.
12. **Colocar los bloques.** Crear la función pura que calcula posición, columnas y cruces. Prueba: tests en Node.
13. **"Mi semana".** Crear la página con la tira de la semana, el calendario del mes, la línea de tiempo del día y el formulario. Prueba: tests en Node y recorrido en el navegador.
14. **Plantillas en "Mi semana".** Añadir aplicar, volver a aplicar y quitar. Prueba: recorrido en el navegador a 375px y a 1280px.
15. **Documentación.** Crear `docs/decisiones/planning.md`. Actualizar `docs/decisiones/errores.md`, `docs/migraciones.md`, `docs/deuda.md`, `docs/estado.md` y `CLAUDE.md`.

## Criterios de aceptación

**Plantillas**

- [x] Se puede crear una plantilla con actividades con hora y sin hora, cada una con su color.
- [x] Crear otra con el mismo nombre responde 409 `UNIQUE_EXCEPTION`.
- [x] Una plantilla sin actividades, o con 51, responde 400.
- [x] Editar o borrar una plantilla de otro usuario responde 404.

**Semana**

- [x] `GET /planning/week?date=2026-12-16` devuelve siete días, del 2026-12-13 al 2026-12-19.
- [x] "‹", "›" y "Hoy" cambian de semana sin errores en la consola, y debajo se ve el día elegido.
- [x] "Ver mes" permite elegir un día de otro mes, y se abre y se cierra con el teclado.
- [x] A 375px y a 1280px se ve un solo día y se puede cambiar a cualquier otro.

**Actividades**

- [x] Una de `23:00` a `07:00` se pinta en su día y en el siguiente.
- [x] Una del sábado que cruza la medianoche aparece en el domingo de la semana siguiente.
- [x] Inicio y fin iguales, o solo uno de los dos, responde 400.
- [x] Dos que se cruzan se guardan, y la página avisa en las dos.
- [x] Una de `09:00` a `10:00` y otra de `10:00` a `11:00` no se avisan como cruce.
- [x] Recargar la página conserva lo marcado como hecho.
- [x] Se puede añadir, editar, marcar y borrar una actividad solo con el teclado.

**Aplicar plantillas**

- [x] Un día admite dos plantillas y actividades sueltas a la vez.
- [x] Quitar una plantilla conserva las sueltas, las de la otra plantilla y las ya hechas.
- [x] "Volver a aplicar" sustituye lo retocado y conserva lo hecho, sin duplicarlo.

**Propagar cambios**

- [x] Editar una plantilla cambia hoy y los días futuros que no se retocaron.
- [x] Editarla no cambia ningún día pasado ni ninguno retocado.
- [x] Una actividad hecha hoy sigue igual después de editar o borrar su plantilla.
- [x] Borrarla quita sus actividades pendientes de hoy en adelante, salvo en los días retocados.
- [x] Si el listener falla, la respuesta es 500, la plantilla queda guardada y ningún día cambia a medias.
- [x] Guardar otra vez la plantilla después de ese fallo actualiza los días.
- [x] Con la zona `America/Mexico_City`, a las 23:30 locales "hoy" es la fecha local y no la de UTC.

**Lo que ya había**

- [x] Las estadísticas y las rachas de Training dan los mismos números que antes.
- [x] `composer test` y `composer test-frontend` terminan bien, y `vendor/bin/phpstan analyse` no da errores.

## Decisiones

**Decididas por el usuario**

- **Sí:** dos specs, con las copias en el 03. Se definen mejor cuando el modelo ya se haya usado.
- **No:** plantillas de semana y de mes con nombre. Copiar al periodo siguiente cubre lo que se busca con menos pantallas.
- **Sí:** los cambios de una plantilla llegan de hoy en adelante. Se descartaron la copia independiente y el enlace que también cambia el pasado.
- **Sí:** retocar una plantilla en un día la separa de ella. Se descartó seguir cada actividad por su cuenta, por las reglas que añade.
- **Sí:** lo hecho no se toca nunca al propagar.
- **Sí:** varias plantillas por día. Precio: la separación se guarda por plantilla y día, no por día.
- **Sí:** al borrar una plantilla se limpian los días futuros sin retocar. Se descartaron conservarlo todo e impedir el borrado.
- **Sí:** un solo tipo, la actividad, que se marca como hecha. Se descartó separar tareas y eventos.
- **Sí:** inicio y fin, o sin hora. Un pendiente como "comprar pan" no obliga a inventar un horario.
- **Sí:** permitir los cruces y avisar. Así, propagar un cambio nunca falla por el horario.
- **Sí:** cruzar la medianoche. Precio: pintar dos días y leer también el sábado anterior.
- **Sí:** un color por actividad. Se descartó el color por plantilla.
- **Sí:** cuadrícula horaria con clic y formulario. Arrastrar ya se descartó en las rutinas por accesibilidad.
- **Sí:** un día cada vez, en el móvil y en el ordenador, elegido desde la tira de la semana o el calendario del mes.
  Precio: la semana no se ve entera de un vistazo. Se descartaron las siete columnas desde 768px y un calendario
  de mes siempre a la vista, que en el móvil empuja el día hacia abajo (cambiado el 2026-12-17, al diseñar la página).
- **Sí:** contexto `Planning` propio. "Rutina" ya significa otra cosa en Training.
- **Sí:** `PlannedDay` como agregado. Se descartaron la actividad suelta, que reparte las reglas, y la semana, que es grande y no encaja con los meses.
- **Sí:** propagar con un evento de dominio. Precio: los días pueden quedar atrasados si falla. Se descartaron la misma transacción y calcular al leer.
- **Sí:** un fallo del listener responde 500, como los correos. Se descartó un éxito con aviso y una ruta para reintentar.
- **Sí:** bloquear el día y que gane el último. Se descartó la versión con 409, que falla también con cambios sin relación.
- **Sí:** la zona del navegador decide qué día es hoy, como en las estadísticas.
- **Sí:** los días pasados se pueden editar.
- **Sí:** Training cambia de semana en otro spec. Precio: hasta entonces, los domingos "esta semana" significa cosas distintas en cada página.

**Propuestas por Claude (revisables)**

- **Sí:** paleta fija de ocho colores. Un color libre puede dejar el texto ilegible.
- **Sí:** el color nunca informa solo. El cruce y lo hecho llevan además texto o icono.
- **Sí:** un fin menor que el inicio significa "día siguiente", sin otro campo.
- **Sí:** fecha y horas locales, sin UTC. Un plan es de reloj de pared, no un instante.
- **Sí:** los listeners llaman a un caso de uso, que abre su transacción. Los casos de uso siguen sin llamarse entre sí.
- **Sí:** sin clave foránea hacia la plantilla en los días. Precio: quedan referencias a plantillas borradas, que se ignoran al leer.
- **Sí:** calcular los cruces solo en el navegador. Es un aviso visual, no una regla que el servidor haga cumplir.

## Riesgos

| Riesgo | Mitigación |
| --- | --- |
| El listener falla y los días futuros quedan atrasados | Es repetible: guardar otra vez la plantilla los actualiza. Se anota en `docs/deuda.md`. |
| El listener falla al borrar, y ya no se puede repetir | Las actividades se quedan como sueltas y se quitan a mano. Se anota en `docs/deuda.md`. |
| Una plantilla aplicada a muchos días alarga la petición | El índice por dueño, plantilla y fecha acota la búsqueda. Solo se tocan los días desde hoy. |
| Mover `UserTimeZone` cambia las rachas de Training | Va solo en el paso 1, con los tests actuales como red. |
| La zona del navegador está mal puesta | "Hoy" se calcula mal y la propagación empieza un día antes o después. Se acepta. |
| La migración `016` sigue pendiente en la base de este equipo | `migrate` pregunta en orden. Se aplica antes que la `017` y la `018`. |

## Lo que **no** está en este spec

- Copiar semanas y meses (spec 03).
- Plantillas de semana o de mes con nombre.
- Semanas de domingo a sábado en Training.
- Recordatorios.
- Enlazar actividades con rutinas de Training.
- Arrastrar actividades o cambiarlas de fecha.
- Vista de mes con las actividades.

Cada una, si llega, va en su propio spec.
