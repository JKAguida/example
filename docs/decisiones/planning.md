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

- **Paleta 60 · 30 · 10**, pedida por el usuario a partir de una referencia de lavanda y un estilo bento. Nació solo para Planning; desde
  el spec 04 (2026-12-17) es la de toda la app y vive en `frontend/shared/app.css` (ver `docs/decisiones/frontend.md`). En
  `planning.css` queda lo propio de Planning: el radio de los bloques y detalles del formulario de actividad. Contraste medido: 13.96:1
  el texto, 6.06:1 el blanco sobre Violeta
- **Toasts con los colores estándar** (verde, amarillo, rojo; info en Violeta), en toda la app desde el spec 04
- **Fuente del sistema** y horas con cifras de ancho fijo: sin descargas ni cambios en la CSP
- **"Mi semana" enseña un día a la vez**, en el móvil y en el ordenador, con una tira de domingo a sábado y "Ver mes" para saltar a otra
  fecha. El usuario cambió así la spec el 2026-12-17 (eran siete columnas desde 768px), a partir de dos referencias. Se eligió la tira con
  el mes desplegable frente al mes siempre a la vista (empuja el día hacia abajo en el móvil) y a tira en el móvil con mes en el ordenador
  (dos componentes). Precio: la semana no se ve entera de un vistazo
- **Marcar y borrar con iconos en la tarjeta**, con nombre accesible ("Hecha: Correr" con `aria-pressed`, "Borrar Correr"); borrar pide
  confirmación (pedido por el usuario). Lo hecho se tacha y rellena el círculo: no depende solo del color
- **Propuesto por Claude y aceptado sin cambios**: un clic en un hueco cuenta la media hora en la que cae (09:50 → 09:30–10:30); 6.4rem
  por hora; un alto mínimo de 2.8rem para que quepan los iconos (subió a 4.4rem con el spec 04, abajo); "Volver a aplicar" solo en una
  plantilla "Modificada este día", como dice la spec; quitar una plantilla también pide confirmación
- **La continuación de ayer es de ayer**: marcar o editar la parte que viene del día anterior manda esa fecha. El domingo, la del sábado
  anterior sale de `carriedOver`
- **Una semana que llega tarde se descarta** si ya se eligió otra cosa, y una que no contiene el día pedido no se pinta
- **"Hoy" sale del reloj local, no de `toISOString()`**: a las 23:30 en México, UTC ya es el día siguiente
- **"Mis plantillas" con el diseño de "Mis ejercicios"** (decidido por el usuario el 2026-12-23; el detalle, en Decisiones → Training):
  buscador por el nombre de la plantilla (no por sus actividades), botón flotante, formulario plegado y una fila con `<details>` que
  despliega los bloques de actividad. Editar y Borrar quedan en la fila, como en ejercicios. Sin plantillas, el formulario sale abierto

## Un día legible (spec 04, 2026-12-17)

Spec `specs/04-readable-day-and-app-palette.md`, con lo descartado de cada decisión.

- **Alto mínimo de 4.4rem** para cada actividad con hora: título y hora caben en dos líneas. La escala sigue en 6.4rem por hora. Las de
  menos de 45 minutos van compactas (sin huecos de más). `MIN_BLOCK_MINUTES` en `day-layout.js` (41.25) es ese alto en minutos: si
  cambia uno de los dos valores de `week.css`, cambia también. Se descartaron subir la escala (el día se alarga) y las dos cosas a la vez
- **Cruces: columnas en el ordenador, cascada en el móvil.** Por debajo de 768px, las que se cruzan se desplazan 1.6rem por columna y
  ocupan el resto del carril. Encima queda la que empieza más tarde y, a igual inicio, la más corta (`stack`, que cuenta en todo el día,
  no en cada grupo). `week.js` pasa posiciones como propiedades CSS (`--top`, `--pushed-top`, `--column`, `--cascade`, `--stack`…) y
  `week.css` elige con una media query, sin JavaScript que mire el ancho. Precio: en cascada una tarjeta puede quedar casi tapada; el
  detalle llega a ella
- **Las que solo se tocan por el alto mínimo se apartan** (17:00–17:10 y 17:10–18:00): con "encima la que empieza más tarde", la segunda
  tapaba casi entera a la primera. En el ordenador van lado a lado, sin aviso de cruce; en el móvil, la segunda baja hasta donde acaba la
  primera en pantalla (`pushedTop`). Decidido por el usuario al implementar; en el móvil se descartaron lado a lado (a 125px por tarjeta
  el texto sale cortado), lado a lado sin iconos y dejarlo así. Precio: en el móvil una empujada no está en su hora en la cuadrícula
  (su texto sí la dice), y con varias cortas seguidas el desfase se acumula
- **El detalle de una actividad** (`frontend/Planning/shared/activity-detail.js`): tocar cualquier tarjeta, con hora, sin hora o la
  continuación de ayer, lo abre en todos los tamaños. Muestra título y notas completos, horario, estado, plantilla (o que es suelta),
  color por su nombre y avisos, con Editar, Marcar y Borrar. En el móvil es una hoja que sube desde abajo y se cierra también tocando
  fuera; desde 768px, un diálogo centrado (pulsar fuera no lo cierra). Cerrar es una X de 4.4rem arriba a la derecha, la última con el
  teclado; al abrir, el foco va a Editar. La X y tocar fuera los pidió el usuario al revisar el paso 6
- **La página decide qué hace cada cambio del detalle**: el módulo recibe callbacks y `onClose`. Si se marcó desde el detalle, la página
  se repintó y la tarjeta que recuerda el navegador ya no existe: el foco se devuelve a la tarjeta nueva, buscada otra vez
- **Mientras marca, el botón del detalle no se desactiva** (`aria-disabled` e ignorar pulsaciones): un botón con el foco que pasa a
  `disabled` lo pierde, y quien va con el teclado se quedaba fuera del detalle (encontrado al recorrerlo, 2026-12-17)

## Lo que hace la spec al pie de la letra y conviene saber

- **Quitar una plantilla y volver a aplicarla duplica lo hecho**: la hecha se queda como suelta y la plantilla trae otra pendiente con el
  mismo título (visto el 2026-12-16 y otra vez el 2026-12-17). Cambiarlo sería un cambio de spec
- **"Volver a aplicar" no existe en un día que no se retocó**: un día pasado no puede traer la versión nueva de su plantilla
