# Planning

Plantillas de día y planificación por horas (spec `specs/02-planning-week.md`, implementado del 2026-12-16 al 2026-12-17 en la rama
`spec-02-planning-week`). La spec guarda el modelo completo, las tablas y la lista entera de decisiones con lo descartado; aquí va lo que
conviene tener a mano antes de tocar Planning, más lo que se decidió al implementarla.

## Modelo

- **Contexto propio**, con rutas `/planning/...` y tablas `planning_*`. "Rutina" ya significaba otra cosa en Training. Su dominio no importa
  nada de Auth ni de Training: tiene su propio `OwnerId`
- **Dos agregados**: `DayTemplate` (dueño, nombre y de 1 a 50 actividades) y `PlannedDay` (dueño + fecha, con sus plantillas aplicadas y sus
  actividades). Se descartaron la actividad suelta, que reparte las reglas, y la semana, que es grande y no encaja con los meses
- **Un solo tipo, la actividad**, con título, notas, horario opcional y uno de ocho colores. Se marca como hecha. Se descartó separar tareas
  y eventos. Un color libre podía dejar el texto ilegible
- **Horario de reloj de pared**: fecha y horas locales, sin zona ni UTC. Un fin menor que el inicio es "día siguiente" (`23:00`-`07:00`);
  un fin `00:00` es la medianoche que cierra el día; inicio y fin iguales no valen. La actividad es del día en que empieza
- **Límite de 100 actividades por día**: se comprueba al añadir y al aplicar, nunca al propagar
- **La semana empieza el domingo** (`PlanWeek`, de 2000-01-02 a 2099-12-26). Training sigue de lunes a domingo hasta su propio spec. Precio:
  los domingos, "esta semana" significa cosas distintas en cada página
- **Sin clave foránea hacia la plantilla en los días**: el listener tiene que encontrar los días de una plantilla ya borrada. Precio: quedan
  referencias a plantillas que no existen, y al leer se tratan como si no hubiera plantilla
- **Los cruces se permiten y se avisan**, y los calcula solo el navegador (`frontend/Planning/shared/day-layout.js`). Así, propagar un cambio
  nunca falla por el horario

## Plantillas en los días

- **Varias plantillas por día**, cada una una vez. Aplicar copia sus actividades; las sueltas y las de otras plantillas no se tocan
- **Retocar una actividad de una plantilla la separa en ese día** (`customized`), solo esa plantilla y solo ese día. Marcarla como hecha no
  la separa. "Volver a aplicar" sustituye lo pendiente y quita la marca. Se descartó seguir cada actividad por su cuenta
- **Lo hecho no se toca nunca**: ni al volver a aplicar, ni al quitar (se queda como suelta), ni al propagar
- **Los cambios de una plantilla llegan de hoy en adelante**, a los días sin retocar, con un evento de dominio (`DayTemplateUpdated`,
  `DayTemplateDeleted`) y un listener que llama a un caso de uso (`SyncDaysWithTemplate`, `ClearDeletedTemplateFromDays`) con su propia
  transacción. Los casos de uso siguen sin llamarse entre sí. "Hoy" lo decide la zona del navegador, como en las estadísticas
- **Si el listener falla, la respuesta es 500** con la plantilla ya guardada, y los días cambian todos o ninguno. Se descartaron la misma
  transacción, calcular al leer y un éxito con aviso. Lo que queda atrasado, en `docs/deuda.md`

## Concurrencia (decidido al implementar)

- **Cada cambio bloquea la fila del día y gana el último.** Se descartó una versión con 409, que fallaba también con cambios sin relación.
  El día se crea y se bloquea en una sola sentencia: con un `SELECT … FOR UPDATE` antes, dos peticiones que estrenan el mismo día acababan
  en deadlock (2026-12-16)
- **Orden de bloqueo**: primero la plantilla, después los días por fecha. Así aplicar y propagar no se bloquean entre sí
- **Las filas hijas se escriben una a una, por su clave primaria**, en los dos repositorios. Borrar todas y volver a insertarlas bloqueaba
  los huecos del índice hasta la plantilla vecina, y dos ediciones de plantillas distintas acababan en deadlock (comprobado en MySQL el
  2026-12-16)
- **Aplicar y propagar leen en `READ COMMITTED`** con `beginReadingLatest()`, solo esa transacción; el porqué está en
  `docs/decisiones/infraestructura.md` (decidido por el usuario el 2026-12-16)
- **Datos y fechas se validan antes que los ids**: un 400 sale antes que un 404. Un id mal escrito es un 404 sin abrir la transacción

## Páginas (decidido al implementar, 2026-12-17)

- **Paleta propia de Planning, 60 · 30 · 10**, pedida por el usuario a partir de una referencia de lavanda y un estilo bento:
  `frontend/Planning/shared/planning.css`, que solo vale con `<body class="planning">`. Niebla `#F5F2FF` y blanco (60 %), Lavanda
  `#DDD0FF` y Uva `#4B2E83` (30 %), Violeta `#6C44D9` solo para "Añadir", hoy y el foco (10 %), texto Tinta `#2B1A4F`. Losetas blancas
  sin sombra, con menos radio cuanto más dentro. Contraste medido: 13.96:1 el texto, 6.06:1 el blanco sobre Violeta. Se descartaron
  aplicarla a toda la app (sería otro spec) y solo a "Mi semana" (las dos páginas del contexto se verían distintas)
- **Toasts con los colores estándar** (verde, amarillo, rojo; info en Violeta), solo en Planning. Fuera de Planning `toast--warning` sigue
  sin estilo (ver `docs/deuda.md`)
- **Fuente del sistema** y horas con cifras de ancho fijo: sin descargas ni cambios en la CSP
- **"Mi semana" enseña un día a la vez**, en el móvil y en el ordenador, con una tira de domingo a sábado y "Ver mes" para saltar a otra
  fecha. El usuario cambió así la spec el 2026-12-17 (eran siete columnas desde 768px), a partir de dos referencias. Se eligió la tira con
  el mes desplegable frente al mes siempre a la vista (empuja el día hacia abajo en el móvil) y a tira en el móvil con mes en el ordenador
  (dos componentes). Precio: la semana no se ve entera de un vistazo
- **Marcar y borrar con iconos en la tarjeta**, con nombre accesible ("Hecha: Correr" con `aria-pressed`, "Borrar Correr"); borrar pide
  confirmación (pedido por el usuario). Lo hecho se tacha y rellena el círculo: no depende solo del color
- **Propuesto por Claude y aceptado sin cambios**: un clic en un hueco cuenta la media hora en la que cae (09:50 → 09:30–10:30); 6.4rem
  por hora; un alto mínimo de 2.8rem para que quepan los iconos (las de menos de unos 26 minutos se ven algo más altas); "Volver a aplicar"
  solo en una plantilla "Modificada este día", como dice la spec; quitar una plantilla también pide confirmación
- **La continuación de ayer es de ayer**: marcar o editar la parte que viene del día anterior manda esa fecha. El domingo, la del sábado
  anterior sale de `carriedOver`
- **Una semana que llega tarde se descarta** si ya se eligió otra cosa, y una que no contiene el día pedido no se pinta
- **"Hoy" sale del reloj local, no de `toISOString()`**: a las 23:30 en México, UTC ya es el día siguiente

## Lo que hace la spec al pie de la letra y conviene saber

- **Quitar una plantilla y volver a aplicarla duplica lo hecho**: la hecha se queda como suelta y la plantilla trae otra pendiente con el
  mismo título (visto el 2026-12-16 y otra vez el 2026-12-17). Cambiarlo sería un cambio de spec
- **"Volver a aplicar" no existe en un día que no se retocó**: un día pasado no puede traer la versión nueva de su plantilla
