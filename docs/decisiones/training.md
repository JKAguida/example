# Training

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

Decidido por el usuario el 2026-12-07, salvo lo marcado como de Claude.

- **Ejercicios propios de cada usuario, sin API externa.** Se miraron catálogos públicos con GIF o vídeo
  (ExerciseDB, wger, free-exercise-db) y se descartaron para no depender de terceros
- Un ejercicio tiene **nombre** (obligatorio), **notas de ejecución** y **enlace a un vídeo o GIF** (los dos
  opcionales). La app no guarda archivos: se descartó la subida de imágenes por su coste en seguridad
- **Ejercicios unilaterales** (decidido por el usuario el 2026-12-11): un ejercicio lleva `unilateral` (se hace
  con un lado y después con el otro: curl a una mano, zancada), en el alta y **editable** después. Cambiarlo
  afecta desde ese momento a todas las rutinas que lo usan. **La rutina guarda las series por lado** (4) y en "Mis
  rutinas" un aviso dice "× 2 lados = 8"; **al entrenar** se pintan 8 casillas en pares, "Serie 1 · izquierda",
  "Serie 1 · derecha"… Se descartaron guardar 8 en la rutina y numerar las 8 casillas sin lado
  - **Cambiado por el usuario el 2026-12-23 (aplicado con el rediseño de las series al entrenar):** primero
    todas las series del lado izquierdo y después las del derecho, cada lado bajo su subtítulo y numerado 1, 2, 3…, en vez de
    alternar en pares. Solo cambia el orden en pantalla: las claves (`"0-2-L"`), la sesión guardada y lo que se manda al
    servidor no cambian. Se descartó alternar
- Decidido por Claude (revisable), unilaterales: **izquierda primero**; `unilateral` es un booleano JSON
  **obligatorio** al crear y editar (front y API se despliegan juntos); en MySQL `TINYINT(1)` y al leer, un valor
  que no es 0 ni 1 es `CorruptedPersistedDataException`; en `localStorage` la clave de una casilla unilateral es
  `"entrada-serie-lado"` (`"0-2-L"`) y la de una bilateral sigue siendo `"0-2"`; al cargar la página de entrenar
  se quitan de la sesión en curso las marcas que ya no tienen casilla (rutina editada o ejercicio que cambió de
  tipo)
- **Dos agregados**: `Exercise`, reutilizable en varias rutinas, y `Routine`, dueña de sus entradas (ejercicio
  + series + rango de repeticiones + peso opcional, en orden). Las entradas se cambian editando la rutina,
  que se manda **entera** (nombre + lista completa). Se descartaron un solo agregado (el ejercicio copiado en
  cada rutina) y tres (entradas con CRUD propio)
- Repeticiones como **rango** (8-12; un número fijo es 10-10); peso opcional en kg
- **No se borra un ejercicio que está en alguna rutina**, respaldado por `ON DELETE RESTRICT`. Se
  descartaron el borrado en cascada y el archivado. Desde la entrega 2 (2026-12-07) responde 409
  **`EXERCISE_IN_USE`** con `data.routines` = los nombres de las rutinas del usuario que lo usan (vía
  `ExceptionContextInterface`; el mensaje del log solo lleva cuántas). `DeleteExercise` pregunta a
  `routineNamesUsing()` dentro de la transacción; si una petición simultánea lo cuela, el adaptador traduce el
  1451 de `FK_training_routine_entries_exercises` (y solo esa) a la misma excepción, sin nombres, y el front
  muestra un aviso genérico. Se prefirieron los nombres a "en cuántas", decidido antes: dicen más y son
  del usuario
- Rutinas, decidido con el plan de la entrega 2 (2026-12-07):
  - **Cuerpo con lista y números**: `PayloadValidator::validateList()` exige que el campo sea una lista JSON
    (no un objeto); cada entrada la lee `RoutineEntriesJson` en el controller: objeto con `exerciseId`
    (texto), `sets`, `repsMin` y `repsMax` (enteros JSON) y `weightKg` opcional (número o `null`). Un tipo
    equivocado es 400 `INVALID_INPUT`, con el índice y el campo en el log, sin el valor. Los rangos los
    validan los value objects. Se descartaron los números como texto y una librería de JSON Schema
  - **Límites**: nombre con las reglas del de un ejercicio (`RoutineName`, 1-60, único por usuario, misma
    collation, 409 `UNIQUE_EXCEPTION` por el índice `UQK_training_routines_owner_name`); **de 1 a 30
    entradas** (no se guarda vacía); un ejercicio puede repetirse; series 1-20; repeticiones 1-100 con
    mínimo ≤ máximo; peso mayor que 0 y hasta 1000 kg con 2 decimales como mucho (sin peso = peso corporal).
    El peso va en el dominio en centésimas (entero, sin errores de coma flotante), en MySQL `DECIMAL(6,2)` y
    sale como número JSON (`22.5`)
  - **El listado trae todo**: `GET /training/routines` devuelve cada rutina con sus entradas en orden y, en
    cada una, el ejercicio (`id`, `name`, `videoUrl`). Sin endpoint para una rutina suelta. Rutas:
    `POST /training/routines/create|update|delete`, con el id en el cuerpo, como los ejercicios
  - **Ejercicio de una entrada que no existe o es ajeno: 400 `INVALID_INPUT`**, colapsados para no revelar
    ids ajenos. Se descartó 404, que en el front ya significa "la rutina que editabas ya no existe". Lo
    comprueba `RoutineEntriesOfOwner` (servicio de aplicación, como `CreateUserService`: no abre
    transacción), que comparten `CreateRoutine` y `UpdateRoutine` con `findByIdsAndOwner()` del repositorio
    de ejercicios
  - **Orden**: la posición es el de la lista enviada, guardado en `position` (clave primaria `routineId,
    position`); editar borra y reinserta todas las entradas en la misma transacción. En el front, ↑/↓ (se
    descartó arrastrar y soltar por la accesibilidad con teclado)
  - **Una cuenta con rutinas no se puede borrar a mano** (comprobado en MySQL y fijado por un test): las
    cascadas `users → ejercicios` y `users → rutinas → entradas` chocan con el `RESTRICT` de `entradas →
    ejercicio` (error 1451). Se mantiene el `RESTRICT`: hoy ninguna función de la app borra cuentas, y quien
    lo haga a mano borra antes las rutinas del usuario. Se descartó `CASCADE` en la base con la regla solo
    en la app
- El front de "Mis rutinas" (`frontend/Training/Routines/`) copia el patrón de "Mis ejercicios" y reutiliza
  su CSS. Valida en el navegador las mismas reglas que el servidor y manda los números como números JSON (el
  peso acepta coma decimal). Decide por el `code`: `UNIQUE_EXCEPTION` bajo el nombre; `INVALID_INPUT` (lo más
  probable: otra pestaña borró un ejercicio) avisa bajo las entradas, recarga los ejercicios y conserva lo
  escrito; `NOT_FOUND` al editar vuelve al alta y recarga. Sin ejercicios, el formulario se oculta y se
  enlaza a "Mis ejercicios" (2026-12-07)
- **"Mis ejercicios" con buscador, filas compactas y formulario plegado** (decidido por el usuario el 2026-12-23, para que
  con 20 ejercicios o más no haya que desplazarse tanto). Desde el mismo día lo llevan también "Mis rutinas" (abajo) y "Mis
  plantillas" (ver Decisiones → Planning)
  - **Buscador** en el navegador, sobre la lista que ya trae `GET /training/exercises` (sin endpoint ni petición nueva): el texto
    contenido en el nombre, sin distinguir mayúsculas ni acentos (NFD y sin diacríticos; "pena" también encuentra "peña"). Lo calcula
    `frontend/shared/name-search.js` (`searchByName()`), que comparten las tres páginas; pintar y abrir o cerrar el formulario lo
    hace cada una, porque cada una tiene sus casos. Se descartaron copiarlo en cada página y un controlador común de lista y
    formulario (escondería esas diferencias). Contador
    "3 de 20" con `aria-live` y aviso propio cuando no coincide nada. Tras un alta se limpia la búsqueda para que el nuevo se vea;
    al editar o borrar se conserva
  - **Cada ejercicio, una fila** con un `<details>` nativo: el `<summary>` es el nombre (y "Unilateral"), y al desplegarlo salen las
    notas y "Ver ejecución" ("Sin notas ni enlace." si no hay nada). Editar y Borrar van fuera del `<summary>`, porque dentro los
    lectores de pantalla no los anuncian bien. Se descartaron quitar las notas de la fila (solo se verían al editar, y no salen en
    otra página) y dejarlas siempre visibles (filas altas otra vez)
  - **En el móvil (por debajo de 768px), el nombre en una fila y los botones en otra debajo** (pedido por el usuario el 2026-12-23, al
    ver en Firefox con zoom al 130 % un nombre partido letra a letra: la reserva de abajo, con una fila de 250px, dejaba al nombre sin
    sitio). Con la fila desplegada los botones van después de lo desplegado; en rutinas, "Entrenar" queda bajo Editar y Borrar.
    Precio: en el móvil cada fila ocupa dos líneas. Se descartó un corte por el ancho de la fila (container query), que mantenía una
    línea en los móviles normales, porque el usuario lo pidió para pantallas pequeñas y el resto del CSS corta en 768px
  - **La fila es un modificador, `.exercise--row`, no la clase base**: "Entrenar" usa `.exercise` para la tarjeta de cada ejercicio de la
    rutina, y al cambiar la base (a fila en flex con el commit de "Mis ejercicios", y luego a rejilla) sus tarjetas se descuadraron: desde
    768px el nombre, el detalle, los subtítulos de lado y las series se repartían en dos columnas. `.exercise` vuelve a ser la loseta en
    columna de antes (con el nombre a 2rem) y las tres listas añaden `exercise--row` (encontrado en la revisión de responsividad del
    2026-12-23)
  - **Desde 768px la fila es una rejilla** (pedido por el usuario el 2026-12-23): dos columnas (lo que sobra | los botones), el `<details>` ocupa
    las dos y los botones se superponen arriba a la derecha, así lo desplegado usa todo el ancho y no solo la columna del nombre (con
    flex quedaba estrecho en el móvil). El resumen reserva a la derecha `--row-actions` (16rem para Editar y Borrar; `routines.css` lo
    baja a 10.5rem para "Entrenar"/"Continuar") y mide al menos lo que los botones. Precio: esa reserva es una medida a mano; si cambian
    los botones de una fila, hay que ajustarla. Se descartaron hacer del `<details>` una rejilla con `subgrid` (depende de
    `::details-content`, que no todos los navegadores tratan igual) y medir los botones con JS
  - **El formulario empieza oculto** y lo abren un **botón flotante** (círculo "+" abajo a la derecha, con `aria-label`; pedido por el
    usuario) o "Editar". Guardar o "Cancelar" lo cierran y el foco vuelve al botón, que se oculta mientras el formulario está abierto.
    Sin ejercicios (lista cargada y vacía) sale abierto y sin "Cancelar"; si la carga falla no se abre solo. El footer de esta página
    lleva un hueco debajo para que el botón no tape sus enlaces
  - Se descartaron dos columnas en escritorio (en el móvil no cambia nada), un diálogo (foco, Escape y cambios sin guardar) y editar
    dentro de la fila (más JS, un solo formulario abierto a la vez)
- **"Mis rutinas" con el mismo diseño** (decidido por el usuario el 2026-12-23): buscador por el nombre de la rutina (no por sus
  ejercicios), botón flotante y una fila con `<details>` que despliega las entradas. **En la fila solo queda "Entrenar"** (o
  "Continuar"), la acción de todos los días; **Editar y Borrar van dentro del desplegable**, debajo de las entradas, para que en el
  móvil la fila quepa en una línea. Se descartó dejar los tres en la fila (en el móvil bajaban a otra línea). Sin ejercicios no hay
  formulario, botón flotante ni buscador, solo el aviso con el enlace; con ejercicios y sin rutinas, el formulario sale abierto. La
  rutina de la sesión en curso sigue diciendo "Continuar" al volver a pintar la lista por una búsqueda
- **Entrenar una rutina** (entrega 4, decidido por el usuario con el plan el 2026-12-07):
  - **Dos relojes**: el **descanso**, grande, con "Reiniciar", que no se guarda; y la **duración de la
    rutina**, de "Iniciar rutina" a "Terminar rutina", que es lo que se guarda. Se descartó un solo reloj:
    reiniciarlo para medir un descanso perdería la duración total
  - **Marcar una serie reinicia el descanso** (terminas la serie, la marcas y cuenta el descanso); desmarcarla
    no lo toca. Se descartó reiniciar solo a mano
  - **El descanso empieza parado en 0:00** (cambiado por el usuario el 2026-12-08, al verlo correr nada más
    abrir la página). Lo pone en marcha su botón, que dice "Iniciar" y en marcha pasa a "Reiniciar", o marcar
    una serie. "Iniciar rutina" no lo toca: el primer descanso llega tras la primera serie. Terminar o
    descartar la sesión lo vuelve a dejar parado. En `localStorage`, `restStartedAt` es `null` mientras está
    parado. Se descartaron arrancarlo con "Iniciar rutina" y arrancarlo solo con su botón (marcar una serie
    dejaría de reiniciarlo)
  - **El tiempo lo mide el navegador** y se manda en un solo POST al terminar (`{routineId, startedAt,
    endedAt}`, ISO 8601 UTC): un gimnasio sin cobertura solo afecta al guardar, y se puede reintentar. Se
    descartó que el servidor marque inicio y fin con dos peticiones (hace falta red al empezar y una sesión
    abandonada se queda abierta en la base)
  - **Qué se guarda**: el agregado `Workout`, con dueño, rutina, una **copia del nombre de la rutina**, inicio y
    fin (la duración se calcula), y desde la entrega 6 (decidido por el usuario el 2026-12-11) **una copia de
    todas las entradas de la rutina tal como eran ese día** (`WorkoutEntry`: `exerciseId` nulable, nombre del
    ejercicio, si era unilateral, series, rango y peso planeados) **con las casillas marcadas** (`CompletedSet`:
    serie, lado y repeticiones de 1 a 100 u omitidas; desde la entrega 7, también el peso levantado). Hasta entonces las casillas no se guardaban. Nace de la rutina
    (`Workout::record()`), que le da el dueño: no puede ser de otro. No cambia después de guardarse (el repositorio
    solo inserta). Dos tablas nuevas (migración `013`; la `011` no se tocó); borrar el ejercicio deja la entrada sin
    `exerciseId` (`SET NULL`) y con su nombre
  - **El navegador manda `{entry, set, side, exerciseId, reps, weightKg}` por casilla marcada** (`completedSets`) y nunca
    nombres. El servidor arma la copia desde la rutina y los ejercicios guardados y comprueba que en la posición
    `entry` está ese `exerciseId`, que la serie existe, el lado y que ninguna se repite: si no cuadra (la rutina o el
    ejercicio cambiaron mientras se entrenaba), 400 `INVALID_INPUT` y no se guarda nada. Se puede guardar sin
    casillas. `side` es `"left"`/`"right"` en un unilateral y `null` en un bilateral (en la base `ENUM('both',
    'left','right')`, dentro de la clave primaria). Las repeticiones se escriben solo en una casilla marcada
  - **Cada serie es una fila** (rediseño decidido por el usuario el 2026-12-23, a partir de una imagen de referencia): número,
    pastilla de peso ("80 kg"), pastilla de repeticiones ("6 ×") y una casilla redonda a la derecha, que sigue siendo un checkbox
    con su `aria-label`. La unidad va dentro de la pastilla, así que no hace falta cabecera ni etiqueta. **Un punto en lugar del
    número** marca la serie que toca (la primera sin marcar de cada ejercicio, en el orden de la pantalla). Sustituye a las
    etiquetas "reps"/"kg" sobre el borde, escritas ese mismo día: el borde de la fila quedaba tapado. Las filas ocupan todo
    el ancho de la tarjeta (decidido por el usuario al verlo en escritorio): se descartaron un tope de ancho centrado (desalinea
    las series del nombre) y estrechar la tarjeta (el hueco pasa a estar junto al cronómetro)
  - **Por debajo de 390px, la fila se compacta** (decidido por el usuario el 2026-12-23, en la revisión de responsividad): menos relleno
    lateral en la tarjeta (1.2rem), huecos de .4rem, columna del número de 2.4rem y pastillas con .6rem de relleno. La letra (1.7rem) y
    la altura de toque (4.4rem) no cambian. Sin esto, a 320px al campo le quedaban 17px para un "22,5" que pide 33, y a 360px "142,5"
    no cabía. Se descartaron bajar la letra (se lee peor en el gimnasio y a 320px no bastaba sola), sumarle letra menor por debajo de
    300px y dejarlo. Precio: a 280px "142,5" se sigue cortando por 3px
  - **En gris, en las series sin marcar, una sugerencia** (placeholder, no se guarda). Peso: el de la última serie que marcaste
    hoy de ese ejercicio (vacío si la dejaste sin peso); si no hay, el de esa serie la vez anterior; si tampoco, el de la rutina
    (decidido así para no perder lo de `weightToRepeat()`: al subir el peso a mitad de ejercicio, las siguientes salen con el
    nuevo). Repeticiones: las de esa serie la vez anterior y, si no, las de la rutina ("6" o "8-12"). **La vez anterior** es la
    sesión terminada más reciente de esta rutina que tenga series, del historial que la página ya pide: sin backend nuevo. Se
    empareja por ejercicio (el de la misma posición o, si la rutina se reordenó, el primero con ese id), serie y lado. Si el
    historial falla o todavía no llegó, sale la rutina. Una serie marcada no lleva gris: un campo vacío ahí es "sin anotar".
    Se descartaron el plan solo (repite la línea de debajo del nombre) y no poner nada
  - **Al marcar una serie, los campos toman lo que mostraban en gris** (decidido por el usuario el 2026-12-23): lo que ves es lo
    que se guarda, y si hiciste otra cosa se corrige después de marcar. Un rango de repeticiones ("8-12") no es un dato y se
    queda vacío (`null`); un número planeado solo ("5") sí se copia. Se descartaron copiar solo el peso, como antes (marcar sin
    anotar las repeticiones las perdía sin aviso), y no copiar nada. Sigue sin poder escribirse en una serie sin marcar
    (decidido de nuevo el mismo día): se descartaron escribir sin marcar y que escribir marque la serie (arrancaría el descanso)
  - **Historial plegable** en la página: "fecha · duración · 14/16 series" (cuenta casillas: 4 series unilaterales
    son 8) y, al desplegar, una línea por ejercicio ("Curl: izq 10 × 12,5 kg, — · der 10, 8"; — es una serie marcada
    sin repeticiones y, sin "× kg", una sin peso). Una sesión sin entradas (de antes de la `013`) sale solo con la línea
  - **Peso real por serie** (decidido por el usuario el 2026-12-12): cada serie marcada guarda el peso que se levantó,
    que puede no ser el de la rutina; es opcional, como las repeticiones. Se descartó un solo peso por ejercicio en
    cada sesión (no cubre las series de aproximación ni bajar de peso). **Al marcar una serie, el campo sale con el
    peso de la última serie que marcaste de ese ejercicio en la sesión; si no hay ninguna, con el de la rutina**
    (se descartaron "siempre el de la rutina" y vacío). **Vacío = sin peso** (`null`: peso corporal o sin anotar),
    como en la rutina: se guarda lo que manda el navegador y el servidor no rellena el planeado (se descartó, porque no
    distinguiría "con el peso de la rutina" de "no lo anoté")
  - **Borrar una rutina no borra sus sesiones**: `routineId` pasa a NULL (`ON DELETE SET NULL`) y la copia del
    nombre mantiene el historial. Borrar la cuenta sí las borra (`CASCADE`). Se descartaron `CASCADE` desde
    la rutina (se pierde el historial) y `RESTRICT` (no se podría borrar una rutina ya entrenada)
  - **`GET /training/workouts`** devuelve las 50 últimas del usuario (`ListWorkouts::LIMIT`), la más reciente
    primero por inicio y, a igual inicio, el id mayor. La página enseña las 5 últimas de esa rutina. Una
    página de historial completo queda para después
  - **La página** es `frontend/Training/Workout/workout.html#<routineId>`, con el id tras `#` como los enlaces
    de los correos (no llega al servidor del front); se abre con el enlace "Entrenar" de cada tarjeta de "Mis
    rutinas". Carga `GET /training/routines` y busca la rutina (no hay endpoint para una suelta); si no está,
    avisa y enlaza a "Mis rutinas"
- Reglas de `WorkoutPeriod` (propuestas por Claude en el plan y aprobadas con él): el fin después del inicio
  y 6 h como mucho; el fin no en el futuro, con 5 minutos de margen por relojes desajustados. Al leer de la
  base solo se aplican las dos primeras (una sesión vieja sigue valiendo)
- Decidido por Claude al escribirlo (revisable): **el inicio tiene que ser de los últimos 30 días**. Hacía
  falta un límite por abajo: sin él, una fecha como el año 1900 llegaba a MySQL, que la rechaza (`TIMESTAMP`
  va de 1970 a 2038) con un 500. 30 días deja guardar una sesión que se quedó sin red varios días. Formato
  exigido: el de `Date.prototype.toISOString()`, con segundos y `Z` (sin desfase); la fracción de segundo se
  descarta, porque se guarda al segundo. Las fechas imposibles (30 de febrero, 24:00) se rechazan
  comprobando que al volver a escribir la fecha sale lo mismo
- Decidido por Claude (revisable), al guardar las series (entrega 6, 2026-12-12):
  - posiciones de entrada y de serie **desde 0** en el JSON y en la base; la página muestra +1. `completedSets` es
    **obligatorio** (puede ser `[]`), como `unilateral`, porque front y API se despliegan juntos; dentro de cada
    casilla, `side` y `reps` pueden faltar (cuentan como `null`), como `weightKg` en las entradas de una rutina;
  - los tipos y rangos de las casillas se miran **antes de abrir la transacción**, como las fechas; que cuadren con
    la rutina, ya dentro, en `Workout::record()`. Un ejercicio de la rutina que no se puede cargar como del dueño
    (no debería: la clave foránea lo impide) es `CorruptedPersistedDataException` en el caso de uso; si quien llama
    a `Workout::record()` no le pasa todos los ejercicios, `LogicException` (error de programación);
  - `GET /training/workouts` trae las entradas de las 50 sesiones con dos consultas más (`IN`), no dos por sesión;
  - en `localStorage` las repeticiones se guardan **como texto, tal como se escribieron** (`reps: {"0-2-L": "10"}`),
    para que una recarga no pierda lo que todavía no vale; una sesión guardada sin `reps` sigue valiendo. Las que no
    valen (fuera de 1-100, con decimales) se pintan en rojo con `aria-invalid` y **no dejan terminar ni reintentar**:
    se avisa antes de pedir confirmación, así la sesión sigue en marcha. Vacío no es inválido. Límite conocido: en un
    `type="number"` el navegador entrega `""` si se teclean letras, así que eso cuenta como "sin repeticiones";
  - el aviso de `INVALID_INPUT` al guardar menciona que la rutina pudo cambiar mientras se entrenaba.
- Decidido por Claude (revisable), al guardar el peso de cada serie (entrega 7, 2026-12-12):
  - una migración nueva (`014`) en vez de cambiar la `013`, que ya estaba en un commit;
  - `weightKg` en cada casilla es un número JSON, `null` o puede faltar, y lo valida el mismo `Weight` que el de las
    rutinas (más de 0, hasta 1000 kg, 2 decimales), antes de abrir la transacción;
  - "la última serie que marcaste" es por orden de marcado, no por número de serie, y si esa serie se quedó sin peso
    la siguiente también sale vacía (copia lo que hiciste, no vuelve a la rutina); un unilateral cuenta los dos lados;
  - en `localStorage` el peso va como texto, igual que las repeticiones (`weights: {"0-2-L": "12.5"}`); una sesión
    guardada sin `weights` sigue valiendo. El que no vale (forma `\d+(\.\d{1,2})?`, más de 0 y hasta 1000) se pinta en
    rojo y no deja terminar ni reintentar;
  - historial: `10 × 60 kg` por serie, con coma decimal (`12,5 kg`); `— × 60 kg` si no hay repeticiones.
- Decidido por Claude (revisable), en el front de entrenar:
  - la sesión en curso (inicio, fin pendiente de guardar, descanso, series marcadas con sus repeticiones y su peso) va en `localStorage`,
    una clave por rutina (`workoutJKApp:<id>`), y se valida por estructura al leerla: si no vale, se
    descarta. No se borra al cerrar sesión: solo lleva fechas y posiciones de series, y otra cuenta no puede
    abrir esa rutina;
  - al pulsar "Terminar" el fin se fija y se guarda: si falla la red, el botón pasa a "Guardar de nuevo" y
    reintenta con el mismo fin. "Descartar sesión" aparece cuando hay algo que descartar (sesión iniciada o
    series marcadas);
  - los relojes se calculan con `Date.now()` menos la hora de inicio (el navegador frena los temporizadores
    en segundo plano) y se repintan cada 250 ms;
  - mientras la sesión corre se pide la Screen Wake Lock API para que el móvil no apague la pantalla; se pide
    otra vez al volver a la pestaña y se suelta al terminar o descartar. Sin ella, no pasa nada;
  - diseño mobile-first con el corte de 768px: en el móvil el cronómetro va arriba y se queda fijo
    (`position: sticky`) al bajar por la rutina; desde 768px, vista dividida (rutina a la izquierda,
    cronómetro a la derecha, también fijo)
- **Estadísticas y rachas** (entrega 8, decidido por el usuario el 2026-12-12):
  - **racha = semanas seguidas, de lunes a domingo, con al menos una sesión**; los días de descanso no la rompen. Se
    enseñan la actual y la mejor. Se descartaron los días seguidos (castiga el descanso);
  - **alcance**: un resumen (racha actual y mejor, sesiones en total y esta semana, media semanal, duración media y %
    de series hechas), el progreso de cada ejercicio (peso máximo y volumen por sesión, en tabla) y gráficas en SVG
    hechas a mano, sin librerías. Se hace en tres entregas: 8) el resumen y la racha, 9) el progreso por ejercicio, 10)
    las gráficas;
  - **la zona horaria la manda el navegador** en cada petición (`Intl…resolvedOptions().timeZone`) y el servidor la
    valida; no se guarda nada nuevo, y si la persona viaja las semanas se cuentan donde esté. Se descartaron guardarla
    en la cuenta y contar en UTC;
  - **una página nueva**, "Estadísticas", en el tercer enlace de `jk-navigation`.
- Decidido por Claude (revisable), en las estadísticas (entrega 8, 2026-12-12):
  - **`GET /training/stats?timeZone=America/Mexico_City`**: la zona va en la query porque un GET no lleva cuerpo. Es
    una excepción a "rutas fijas, sin parámetros en la URL", que va de no poner ids en la ruta; la zona no es un id ni
    un dato que haya que esconder del registro del servidor. Sin la zona, 400 `INCOMPLETE_PAYLOAD`; una que no vale
    (también vacía o como lista), 400 `INVALID_INPUT`. Se descartó una cabecera (menos visible);
  - **la zona vale si está en `DateTimeZone::listIdentifiers(ALL_WITH_BC)`, escrita exactamente así**: sin
    desfases (`+05:00`), abreviaturas, minúsculas ni espacios, que `DateTimeZone` sí acepta. Límite conocido: la
    lista depende de la base de zonas del equipo; aquí (PHP 8.3 con la del sistema) no están los alias viejos como
    `Asia/Calcutta`, que Chrome todavía da para la India. Por eso **el front, si recibe `INVALID_INPUT`, pide otra vez
    en UTC una sola vez y lo dice** en la página. Esa misma lista puede traer archivos de la base que no son zonas
    (`leapseconds`, `tzdata.zi`): se rechazan igual, con 400 `INVALID_INPUT` (antes daban 500; corregido el 2026-12-16);
  - **se calcula en PHP cargando todas las sesiones** (`allByOwner()`, sin límite, mismo orden que el listado): unos
    cientos al año por persona. Se descartó sumar en SQL, que es más rápido pero deja la regla de las semanas por zona
    en consultas difíciles de probar. Solo lee: sin transacción;
  - **las semanas empiezan el lunes** (ISO 8601) y se numeran por días desde 1970, así la semana que cruza el año (la
    53 de 2026) es una sola y semanas seguidas dan números seguidos. Una sesión cuenta en la semana de su **inicio**;
  - **la racha actual no se rompe hasta que acaba la semana**: si esta todavía no tiene sesión, es la que llega hasta la
    pasada. Una sesión que, por el margen de 5 minutos de `WorkoutPeriod`, ya cae en la semana siguiente cuenta como de
    esta (en la racha y en "esta semana");
  - **media semanal = sesiones de las 4 últimas semanas completas ÷ 4** (sin la de ahora), aunque se empezara hace
    menos; sale exacta (de 0,25 en 0,25) y el front la escribe con coma;
  - **duración media de todas las sesiones**, redondeada al segundo; `null` sin sesiones. El front la pinta al minuto;
  - **% de series**: las casillas marcadas frente a las planeadas (cada lado de un unilateral cuenta,
    `WorkoutEntry::plannedSets()`), solo de las sesiones que guardaron sus series (las de antes de la `013` no tienen
    entradas y no cuentan en ninguna de las dos). El porcentaje lo calcula el front; sin series planeadas, un guion;
  - la página pinta tarjetas (racha actual con un aviso según haya entrenado o no esta semana, mejor racha, esta semana,
    media semanal, duración media, series hechas y total), un aviso con enlace a "Mis rutinas" si no hay sesiones y una
    nota con la zona usada. Un dato que no es un número válido sale como guion.
- **Progreso por ejercicio y gráficas** (entregas 9 y 10, decidido por el usuario el 2026-12-12): se agrupa **por
  `exerciseId`**, y las entradas de un ejercicio borrado (sin id) **por el nombre copiado**. Los ejercicios sin peso
  muestran **las repeticiones totales** (cada sesión lleva también las series hechas); la gráfica usa el peso máximo o,
  si ninguna sesión lo tiene, las repeticiones.
- Decidido por Claude o por los agentes del lote (revisable), en el progreso (2026-12-12):
  - **endpoint propio, `GET /training/exercise-progress`**, sin query: las fechas salen en UTC y el front las pinta en
    hora local, así que no hace falta la zona. Se descartó añadirlo a `/training/stats`. Contrato: `exercises: [{
    exerciseId|null, name, unilateral, sessions: [{workoutId, startedAt, setsDone, totalReps, maxWeightKg|null,
    volumeKg|null}]}]`;
  - **un punto por sesión** en la que se marcó alguna serie del ejercicio; si sale dos veces en la rutina, se suman en
    uno. Las sesiones de antes de la `013` no aportan nada y un ejercicio sin puntos no sale;
  - **nombre y unilateral del grupo**: los de su sesión más reciente **en la que se marcó alguna serie** (una posterior
    sin series marcadas no le cambia el nombre);
  - **orden**: ejercicios por nombre sin distinguir mayúsculas (a igual nombre, con id antes que borrados, y por último
    la clave del grupo); puntos de la sesión más vieja a la más nueva (por inicio y después por id);
  - **volumen** = suma de repeticiones × kg de las series que tienen las dos cosas, en centésimas (se pasa a kg al
    final), `null` si ninguna; **peso máximo** = el mayor de las series marcadas o `null`. Un unilateral suma los dos
    lados;
  - en la página: la sesión más nueva arriba en la tabla (`reverse()` de lo que manda el servidor, sin reordenar);
    marcas "por lado" y "borrado" (solo con `exerciseId === null`); la sección se queda oculta hasta tener datos; fecha
    `dd/mm/aaaa` en hora local armada a mano (sin `Intl`); si fallan estadísticas y progreso a la vez solo se ve el
    último aviso (`toast()` sustituye al anterior);
  - la gráfica: `viewBox` 320 × 160 y ancho fluido; X proporcional al tiempo; en el eje Y solo el mínimo y el máximo
    (una sola etiqueta si son iguales) y en el X la primera y la última fecha (`dd/mm`, o `dd/mm/aa` si cruzan de año);
    `role="img"` con `<title>` y `<desc>` (del primer valor al último), ids `jk-chart-N-…`; un `<title>` por punto como
    tooltip; con un solo punto, sin línea; sin puntos, no se pinta. Va en su propia tarjeta oscura, porque el color de
    la línea es el del fondo de la página. La tabla de debajo es su alternativa en texto.
- **Sesión en curso compartida** (entrega 11, decidido por el usuario el 2026-12-14): se puede empezar una rutina en un
  dispositivo y seguirla en otro, hasta pulsar "Terminar rutina":
  - **un agregado nuevo, `WorkoutInProgress`, con su tabla** (migración `015`): `Workout` sigue sin cambiar después de
    guardarse, y las estadísticas y el progreso no se enteran. Se descartaron guardar la sesión a medias en
    `training_workouts` con un estado y guardarla como un JSON suelto;
  - **una sola sesión en curso por usuario** (índice único en `ownerId`), aunque sean rutinas distintas;
  - **número de versión**: cada guardado manda la versión de la que parte y el servidor la sube; quien parte de una vieja
    recibe 409 `WORKOUT_CONFLICT` y no pisa nada. El dispositivo carga entonces lo del servidor y avisa. Se descartaron
    "el último que guarda gana" y mezclar las casillas de los dos;
  - **el id lo genera el navegador** (UUIDv7) al pulsar "Iniciar rutina", y al terminar pasa a ser el de la sesión
    guardada: un dispositivo que intenta seguir una sesión ya terminada recibe 409 `WORKOUT_FINISHED`, y terminar dos
    veces con el mismo id devuelve la sesión ya guardada en vez de duplicarla;
  - mientras unas repeticiones o un peso estén en rojo **no se sube nada** y se avisa "Sin sincronizar: corrige lo marcado
    en rojo"; **el descanso no se sincroniza** (se queda en `localStorage`). Las dos son de la 11b.
- Decidido por Claude (revisable), en la sesión en curso (2026-12-14, con el plan):
  - rutas `GET /training/workouts/in-progress` (`data.inProgress`, o `null`), `POST …/in-progress/save` (`{id, routineId,
    startedAt, version, completedSets}`, responde la sesión con su versión nueva) y `POST …/in-progress/discard` (`{id}`,
    idempotente: borra solo si la guardada tiene ese id). `POST /training/workouts/create` pide además `id` y acepta
    `version`;
  - `version` es un entero JSON o `null`, y puede faltar (cuenta como `null`, "nunca la subí"). Las versiones empiezan en 1;
    un guardado con una versión que no es la guardada, o con `null` cuando ya hay una, es 409 `WORKOUT_CONFLICT`. Terminar
    con `null` y sin sesión en curso de ese id guarda sin más (lo que manda hoy el front), y no toca la sesión en curso de
    otro id; terminar con una versión cuando ya no hay sesión en curso de ese id (se descartó) también es 409;
  - **`WORKOUT_CONFLICT` va sin `data`** y el front vuelve a pedir `GET …/in-progress`. El plan decía que llevaría la
    sesión en `data.inProgress`, pero `ExceptionContextInterface::context()` solo admite listas de textos. Se descartó
    cambiar esa interfaz (la usa también Auth) por un GET más;
  - la misma sesión con otra rutina es 400 `INVALID_INPUT`. El inicio sigue las reglas de `WorkoutPeriod` (`WorkoutStart`:
    no en el futuro con 5 minutos de margen, de los últimos 30 días); más de 6 h se puede seguir guardando, pero terminar
    da 400 por la duración. Los guardados siguientes conservan el primer inicio;
  - las casillas se guardan con su `exerciseId`, pero que cuadren con la rutina solo se comprueba al terminar (la rutina
    puede cambiar mientras se entrena); al guardar se miran sus tipos y rangos, que la posición quepa en una rutina (30
    entradas, 20 series) y que ninguna se repita;
  - un id que ya usa otra persona es 400 `INVALID_INPUT`: al guardar la sesión en curso, si es el de la suya en curso; al
    terminar, si es el de una sesión suya ya guardada (en cada tabla el id es la clave primaria de todas). Solo pasa con un
    cliente que no genera el id al azar. La rutina se busca antes, así que con la rutina de otro sale 404;
  - borrar la rutina borra su sesión en curso (`CASCADE`); el `exerciseId` de las casillas no tiene clave foránea;
  - en el front, una sesión empezada antes de que hubiera id, o con uno que no es un UUIDv7, recibe uno nuevo al cargar
    (se trata como nunca subida). `localStorage` sigue con una clave por rutina.
- Decidido por Claude (revisable), en la página de entrenar (entrega 11b, 2026-12-14):
  - **qué se sube**: el inicio y las series (marcas, repeticiones y peso), solo con la sesión en marcha (con id y sin
    terminar). Marcar series sin "Iniciar rutina" no se sube. Cada cambio espera **1,5 s** por si llegan más y sale una
    sola subida; nunca dos a la vez (lo cambiado mientras sube sale después). Sin red o con un 5xx se reintenta a los
    **30 s** y con el evento `online`; un 4xx espera al siguiente cambio;
  - en `localStorage` la sesión lleva además `version` (la última que dio el servidor, o `null`) y `dirty` (cambios sin
    subir). Una sesión sin ellas (de antes) vale igual: sin `version` y, si está empezada, pendiente de subir;
  - **el estado** va bajo los botones del cronómetro (`role="status"`): "Guardando en tu cuenta…", "Guardada en tu cuenta:
    puedes seguirla en otro dispositivo." y, como aviso, "Sin conexión: se guardará en tu cuenta cuando vuelva.", "Sin
    sincronizar: corrige lo marcado en rojo.", "Sin sincronizar: tienes otra sesión en curso." y "Sin sincronizar: el
    servidor no aceptó la sesión.". Sin sesión en marcha no se ve;
  - **se mira la cuenta** al abrir la página y al volver a la pestaña (`visibilitychange`). Manda la cuenta: una sesión de
    esta rutina con otro id o con otra versión se carga, aunque aquí hubiera cambios sin subir (se avisa); con el mismo id
    y la misma versión se suben los cambios pendientes; una que aquí ya se había subido y allí no está (o allí hay otra de
    otra rutina) se borra de aquí con el aviso "se terminó o se descartó en otro dispositivo". Lo que nunca se subió se
    sube. Una terminada aquí y pendiente de "Guardar de nuevo" no se toca al cargar: lo decide ese POST;
  - un 409 `WORKOUT_CONFLICT` al subir pide la sesión de la cuenta y hace lo mismo; un 409 `WORKOUT_FINISHED` borra la
    sesión de aquí, avisa y recarga las últimas sesiones; terminar con 409 `WORKOUT_CONFLICT` carga la de la cuenta, la deja
    otra vez en marcha y pide terminarla de nuevo. Terminar no espera a subir lo pendiente (va en el mismo POST), pero sí a
    la subida que ya va en camino, y manda la versión que dio esa;
  - **otra rutina en curso**: un aviso encima de la rutina con su nombre, cuándo empezó, un enlace a ella y "Descartar esa
    sesión" (pregunta antes). Mientras esté, esta se puede empezar pero no se sube; descartada, se sube;
  - **descartar** una sesión con id también la descarta en la cuenta. Sin red, una que nunca se subió se descarta solo
    aquí; una subida no (volvería a aparecer al abrir la página): se avisa y sigue en marcha.
- Decidido por Claude (revisable), en "Mis rutinas" (entrega 11c, 2026-12-14): aviso arriba con enlace "Continuarla" y
  "Continuar" en la tarjeta de esa rutina (las dos cosas: el aviso se ve al entrar aunque la lista sea larga); el nombre es
  el de la lista, no el que trae la sesión en curso; una sesión en curso de una rutina que no está en la lista, o una
  petición que falla, no pinta nada.
- **Lo ajeno sale como 404**, igual que lo que no existe: no se revela que un id es de otro (IDOR). El
  repositorio solo busca "el X de este dueño" (`findByIdAndOwner`), y `save()`/`delete()` no cambian ni
  tocan lo de otro dueño (defensa en profundidad, también en el fake). Se descartó 403
- **`OwnerId` propio** (sobre `UUIDv7`): el dominio de Training no importa nada de Auth. La infraestructura
  sí usa `CheckAuthMiddleware` de Auth. Se descartaron importar `UserId` y moverlo a Shared
- **Rutas fijas, sin parámetros en la URL**: el id va en el cuerpo de un POST (`/training/exercises/update`,
  `/delete`) y el listado es `GET /training/exercises`. El usuario lo cambió al revisar el plan, que proponía
  `/{id}` en la ruta. El `Router` no cambia. Única ruta con query: `GET /training/stats?timeZone=…` (ver "Decidido por
  Claude, en las estadísticas")
- Detalles propuestos por Claude en el plan y aprobados con él: nombre de 1 a 60 caracteres sin los
  espacios de los extremos y sin caracteres de control (ni U+2028/2029); notas de hasta 1000, con saltos de
  línea (`\r\n` se guarda como `\n`); enlace solo `https://` en minúsculas, con host, sin usuario ni
  contraseña y de hasta 500 caracteres; notas o enlace vacíos = ausentes. El id que manda el cliente mal
  escrito es 404, no 500 (`ExerciseId::isWellFormed()`, que no lanza). Listado completo por nombre, sin
  paginar, y sin endpoint para un ejercicio suelto (el listado trae todo)
- Decidido por Claude al escribirlo (revisable): **el nombre es único por usuario sin distinguir mayúsculas
  pero sí tildes**. Collation `utf8mb4_0900_as_ci` en la columna; el resto de tablas usa `utf8mb4_unicode_ci`,
  que ignora también las tildes. El fake compara con `mb_strtolower`. Diferencias conocidas entre los dos: el
  orden del listado con tildes (MySQL junta "É" con "E", el fake la pone tras la "z") y casos raros de
  Unicode como "ß"/"ss"; el contrato solo fija nombres sin tildes en el orden
- Decidido por Claude (revisable): el nombre repetido **lo detecta el índice único al guardar** (`save()`
  traduce el 1062 de `UQK_training_exercises_owner_name` a `ExerciseNameAlreadyExistsException`, sin
  encadenar la de PDO, que copia el nombre). No hay `existsWithName()` en el puerto: sin ventana entre
  mirar y escribir. Difiere de Auth, que mira antes (`VerifyEmailExist`) porque el registro público no debe
  revelar el email
- Decidido por Claude (revisable): la entidad no lleva fechas (`createdAt`/`updatedAt` las pone MySQL) ni
  `isOwnedBy()` (nadie la llamaría). Los cuatro casos de uso validan los datos antes de abrir la
  transacción; alta, cambio y borrado van en una transacción con `begin()` fuera del `try`
- El front de "Mis ejercicios" es una sola página: lista de tarjetas + formulario que sirve para alta y
  edición, y borrar con `confirm()`. El enlace se pinta solo si empieza por `https://` (el servidor ya lo
  garantiza; se repite en el front) con `target="_blank"` y `rel="noopener noreferrer"`. Decide por el
  `code`: `UNIQUE_EXCEPTION` va bajo el nombre; `NOT_FOUND` al editar (lo borró otra pestaña) avisa, vuelve
  al alta y recarga (2026-12-07)

