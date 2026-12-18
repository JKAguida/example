# SPEC 04 — Un día que se lee entero y la paleta de Planning en toda la app

> **Estado:** Implementado
> **Depende de:** SPEC 02
> **Fecha:** 2026-12-17
> **Objetivo:** Que cada actividad de "Mi semana" se pueda leer entera en cualquier tamaño y que toda la app use la paleta, los toasts y el estilo bento de Planning.

## Por qué existe este spec

El spec 02 dejó "Mi semana" funcionando, pero al recorrerla se vieron tres problemas de lectura:

- Las actividades de pocos minutos son tan bajas que su texto no cabe.
- En el móvil, las que se cruzan se parten en columnas tan estrechas que el texto se ve mal.
- Lo que no cabe en un bloque solo se ve al pasar el ratón por encima, cosa que en el móvil no existe.

Además, la paleta 60 · 30 · 10, los toasts verde, amarillo y rojo y el estilo bento solo existen en Planning. El resto de la app se ve
distinto, y fuera de Planning el toast de aviso sale sin color propio (está en `docs/deuda.md`).

Son dos intenciones en un solo spec, por decisión del usuario. Por eso el plan las separa: primero toda la app, después el día.

El spec 03 (copiar semanas y meses, en Borrador) añade botones y diálogos a "Mi semana". Va **después** de este. Se repasa antes de
aprobarse, para que use el detalle de actividad y la paleta de aquí.

## Alcance

**Dentro:**

- La paleta de Planning pasa a `frontend/shared/app.css` y vale en las trece páginas. `<body class="planning">` deja de hacer falta.
- Los toasts de éxito, aviso, error e info, con sus colores, en toda la app.
- El estilo bento en las páginas de Auth y de Training: losetas blancas con borde Lavanda, sin sombra, con menos radio cuanto más dentro,
  y la fuente del sistema.
- La gráfica de Estadísticas (Training) con los colores de la paleta.
- En "Mi semana", un alto mínimo mayor para las actividades: título y hora caben siempre, en dos líneas.
- En el móvil (menos de 768px), las que se cruzan se pintan en cascada. En el ordenador siguen en columnas, como ahora.
- Tocar o pulsar cualquier actividad (con hora, sin hora o la continuación de ayer) abre su detalle completo, con "Editar", "Marcar como
  hecha" o "Marcar como pendiente", y "Borrar". En el móvil sube como una hoja desde abajo; en el ordenador es un diálogo centrado.

**Fuera de alcance (para futuros specs):**

- La posición del toast en el móvil, donde tapa la tira de la semana.
- Que "hoy" cambie de día a medianoche con la página abierta.
- Que quitar una plantilla y volver a aplicarla no duplique lo hecho. Es una regla del dominio, no de la interfaz.
- La vista de mes con las actividades.
- Modo oscuro.
- Fuentes descargadas o cambios en la CSP.
- Cualquier cambio en el backend o en la API.

## Modelo de datos

Este spec no añade datos ni toca el backend. No hay migraciones.

### La paleta, en `frontend/shared/app.css`

Los mismos valores que hoy tiene `planning.css`, ahora en `:root`:

```css
:root {
    --niebla: #F5F2FF;   /* 60 %: fondo */
    --blanco: #FFFFFF;   /* 60 %: losetas */
    --lavanda: #DDD0FF;  /* 30 %: bordes, líneas, botones secundarios */
    --uva: #4B2E83;      /* 30 %: header, footer, botón principal */
    --violeta: #6C44D9;  /* 10 %: solo lo que pide atención y el foco */
    --tinta: #2B1A4F;    /* texto */
}
```

- Las variables que ya usan las páginas (`--primary-bg`, `--secondary-bg`, `--primary-color`, `--secondary-color`, `--bg-red`,
  `--color-red`, `--bg-green`, `--color-green`, `--glass-bg`) toman su valor de la paleta. Las reglas que las usan no se copian.
- Los toasts: éxito `#DCFCE7` / `#16A34A` / `#14532D`, aviso `#FEF3C7` / `#CA8A04` / `#713F12`, error `#FEE2E2` / `#DC2626` /
  `#7F1D1D`, info `#EDE7FF` / `#6C44D9` / `#2B1A4F` (fondo / borde / texto).
- Fuera de `app.css`, ningún archivo CSS escribe un color a mano. La excepción son los ocho colores de las actividades, en
  `frontend/Planning/shared/activities.css`.
- `planning.css` se queda solo con lo propio de Planning, o desaparece si no queda nada.

### Colocar los bloques, en `frontend/Planning/shared/day-layout.js`

Cada bloque de `layoutDay()` añade tres campos, y `column` y `columns` cuentan también lo que tapa el alto mínimo:

```js
{
    activity, part, top, bottom, overlaps,
    column, columns, // ordenador: lado a lado; cuentan los cruces y las que solo se tocan por el alto mínimo
    cascade,         // móvil: la columna de la cascada, contando solo los cruces por hora
    pushedTop,       // móvil: donde empieza en pantalla; más abajo que `top` si la empuja una corta anterior
    stack,           // orden de apilado en todo el día: queda encima la que empieza más tarde; a igual inicio, la más corta
}
```

`MIN_BLOCK_MINUTES` (41.25: `4.4rem` de `6.4rem` por hora) es el alto mínimo en minutos.

`week.js` deja de escribir `top`, `height`, `left` y `width`. En su lugar pasa `--top`, `--height`, `--pushed-top`, `--pushed-height`,
`--column`, `--columns`, `--cascade` y `--stack` como propiedades CSS del bloque, y `week.css` decide con una media query:

- **Desde 768px**, en su hora y en columnas lado a lado, como ahora.
- **Por debajo**, cascada: cada bloque empieza en `--pushed-top`, se desplaza a la derecha `1.6rem` por `--cascade`, ocupa el resto
  del ancho, y su `z-index` es `--stack`.

### El detalle, en `frontend/Planning/shared/activity-detail.js`

```js
const { close } = openActivityDetail({
    activity,      // { id, title, notes, start, end, color, done, templateId }
    notices,       // los avisos de la tarjeta: "Viene del día anterior", "Se cruza con …"
    templateName,  // el nombre de su plantilla, o null si es suelta o la plantilla ya no existe
    onEdit, onToggle, onDelete, // reciben la actividad como se ve; onToggle devuelve la nueva, o null si no cambió
    onClose,       // al cerrarse por cualquier vía: la página devuelve el foco a la tarjeta
});
```

La fecha y la parte, que el borrador pasaba también, no le hacen falta: el horario lo da la actividad, "Viene del día anterior" llega
en los avisos, y la fecha a la que se mandan los cambios la ponen los callbacks de `week.js`. `onClose` hace falta porque, si se marcó
desde el detalle, la página se repintó y la tarjeta que recuerda el navegador ya no existe.

Muestra el título completo, el horario (y si termina al día siguiente), las notas completas, el color por su nombre, si está hecha, la
plantilla de la que viene y los avisos. Está construido con `createElement` y `textContent`, nunca con `innerHTML`.

## Comportamiento

### Alto de las actividades

- Una actividad con hora mide lo que dura, y como mínimo `4.4rem`: título y hora caben en dos líneas. La escala sigue en `6.4rem` por hora.
- Una actividad muy corta se ve más alta de lo que dura y llegaría a tapar la siguiente aunque no se crucen por hora (17:00–17:10 y
  17:10–18:00). Para que se lean las dos:
  - En el ordenador, van lado a lado, como si se cruzaran, pero sin el aviso "Se cruza con …".
  - En el móvil, la siguiente baja hasta donde acaba la corta en pantalla, a todo el ancho. Su borde de arriba deja de coincidir con
    su hora en la cuadrícula; su texto dice la hora de verdad. Si al bajar mide menos del alto mínimo, puede empujar a la siguiente.

### Cruces en el móvil

- Por debajo de 768px, las que se cruzan van en cascada: la segunda se desplaza `1.6rem`, la tercera `3.2rem`, y así sucesivamente.
- Encima queda la que empieza más tarde. A igual inicio, la más corta, para que de la larga se vea lo que sigue.
- Los avisos en texto ("Se cruza con …") no cambian.
- Los iconos de marcar y borrar de una tarjeta tapada pueden quedar debajo de otra. Por eso el detalle también tiene esos botones.

### El detalle de una actividad

- Tocar o pulsar la tarjeta (con Enter o Espacio) abre el detalle. Hoy abre el formulario de editar.
- Los iconos de marcar y borrar de la tarjeta se quedan y hacen lo mismo que antes, sin abrir el detalle.
- Al abrirse, el foco va a "Editar". Escape o "Cerrar" lo cierran y devuelven el foco a la tarjeta. En el móvil,
  tocar fuera del detalle (el velo) también lo cierra; desde 768px, pulsar fuera no hace nada.
- "Editar" cierra el detalle y abre el formulario de siempre. Al guardar, el foco vuelve a la tarjeta, como ahora.
- "Marcar como hecha" o "Marcar como pendiente" cambia el estado. El detalle sigue abierto y muestra el estado nuevo.
- "Borrar" pide la misma confirmación que el icono. Al aceptar, se cierra el detalle y el foco va a "Añadir".
- Desde la continuación de ayer, editar, marcar y borrar mandan la fecha de ayer, como hoy los iconos.
- Si el cambio falla (sin conexión, 401, 404), se comporta igual que los iconos: el mismo toast y la misma recarga de la semana.
- En el móvil, el detalle es una hoja pegada abajo, a todo el ancho y con las esquinas de arriba redondeadas. Desde 768px, un diálogo
  centrado como el formulario. Es el mismo `<dialog>` con otra posición.

### Toda la app

- Las páginas de Auth y de Training cambian de colores y de forma, no de contenido ni de comportamiento.
- Las losetas siguen la regla de Planning: `1.6rem` de radio la de fuera, `1.2rem` la de dentro, `0.6rem` lo más interior, sin sombras ni
  degradados.
- El Violeta se reserva para lo que pide atención: el botón de la acción principal de cada página y el foco.
- El contraste se mide en cada página: texto al menos 4.5:1, y bordes de campos, foco y botones sin texto al menos 3:1. Un botón
  con texto se reconoce por su texto (WCAG 1.4.11), así que su fondo puede ser Lavanda sobre blanco.

## Plan de implementación

1. **La paleta en toda la app.** Pasar los colores y los toasts de `planning.css` a `app.css`, y dejar en `planning.css` solo lo propio de
   Planning. Prueba: las dos páginas de Planning se ven igual que antes (capturas a 375 y 1280 antes y después), y un toast de aviso en
   "Mis ejercicios" sale en amarillo.
2. **Bento en Auth.** Losetas, radios y fuente en las siete páginas de Auth. Prueba: recorrido de las siete a 375 y 1280, con un error de
   cada formulario, contraste medido y sin desbordamiento.
3. **Bento en Training.** Lo mismo en las cuatro páginas de Training, y la gráfica de Estadísticas con la paleta. Prueba: recorrido
   entrenando una rutina en el móvil, contraste medido (también los ejes de la gráfica) y los tests de Node de Training en verde.
4. **Orden de apilado.** Añadir `stack` a `layoutDay()`. Prueba: tests en Node con inicio distinto, mismo inicio y distinta duración, y una
   continuación.
5. **Alto mínimo y cascada.** Pasar `--column`, `--columns` y `--stack` en `week.js`, y la media query, el alto mínimo y la cascada en
   `week.css`. Prueba: tres actividades que se cruzan a 375 (cascada) y a 1280 (columnas), y una de diez minutos seguida de otra.
6. **Detalle de actividad.** Crear `activity-detail.js` y conectarlo en `week.js` para las actividades con hora, sin hora y la
   continuación. Prueba: tests en Node del detalle y de la página, y recorrido con el teclado y en el móvil.
7. **Documentación.**
   - `docs/decisiones/frontend.md`: la paleta y el bento de toda la app.
   - `docs/decisiones/planning.md`: el detalle, la cascada y el alto mínimo.
   - `docs/deuda.md`: quitar lo de `toast--warning`.
   - `docs/estado.md` y `CLAUDE.md`.

## Criterios de aceptación

**Toda la app**

- [x] Ningún archivo CSS fuera de `app.css` escribe un color a mano, salvo los ocho colores de las actividades en `activities.css`.
- [x] Ninguna página necesita `class="planning"` para tener la paleta.
- [x] Un toast de éxito, uno de aviso, uno de error y uno de info se ven verde, amarillo, rojo y violeta en una página de Auth, en una de
      Training y en una de Planning.
- [x] En las trece páginas, a 375px y a 1280px, el texto tiene un contraste de al menos 4.5:1, y los bordes de los campos, el foco y
      los botones sin texto, al menos 3:1.
- [x] Ninguna de las trece páginas se sale de lo ancho a 375px.
- [x] La gráfica de Estadísticas usa la paleta, y sus ejes y su línea tienen un contraste de al menos 3:1.
- [x] Las páginas de Planning se ven igual que antes del paso 1.
- [x] Los tests de Node de Auth y de Training pasan sin cambiar lo que comprueban.

**Alto y cruces en "Mi semana"**

- [x] Una actividad de diez minutos seguida de otra muestra su título y su hora completos, a 375px y a 1280px, y la siguiente también.
- [x] A 375px, esa siguiente baja hasta donde acaba la de diez minutos en pantalla; a 1280px van lado a lado, en su hora.
- [x] Con tres actividades que se cruzan, a 375px van en cascada: cada una ocupa al menos el ancho del carril menos `3.2rem`, y queda
      encima la que empieza más tarde.
- [x] Con dos que empiezan a la misma hora, a 375px queda encima la más corta.
- [x] Con esas mismas tres, a 1280px van lado a lado en columnas, como antes.

**Detalle de una actividad**

- [x] Tocar una actividad con hora, una sin hora o la continuación de ayer abre su detalle, con el título y las notas completos.
- [x] El detalle muestra el horario, si termina al día siguiente, si está hecha, su plantilla (o que es suelta) y sus avisos.
- [x] A 375px el detalle sube desde abajo; a 1280px es un diálogo centrado.
- [x] "Editar" abre el formulario con sus datos, y al guardar el foco vuelve a la tarjeta.
- [x] "Marcar como hecha" cambia el estado sin cerrar el detalle, y recargar la página lo conserva.
- [x] "Borrar" pide confirmación. Al cancelar no borra nada; al aceptar la borra y el foco va a "Añadir".
- [x] Marcar o borrar desde el detalle de la continuación de ayer manda la fecha de ayer.
- [x] Escape y "Cerrar" cierran el detalle y devuelven el foco a la tarjeta.
- [x] A 375px, tocar fuera del detalle lo cierra y devuelve el foco a la tarjeta; a 1280px, pulsar fuera no lo cierra.
- [x] Se puede abrir el detalle, editar, marcar y borrar solo con el teclado.
- [x] Los iconos de marcar y borrar de la tarjeta siguen funcionando sin abrir el detalle.

**Lo que ya había**

- [x] `composer test-frontend` termina bien, y los criterios del spec 02 sobre "Mi semana" se siguen cumpliendo.
- [x] `composer test` y `vendor/bin/phpstan analyse` siguen en verde (no cambia PHP).

## Decisiones

**Decididas por el usuario**

- **Sí:** un solo spec para el día y la paleta de toda la app. Se descartaron dos specs separados. Precio: es más grande y toca todas
  las páginas; el plan lo separa en pasos.
- **Sí:** en toda la app, la paleta, los toasts y el bento. Se descartó llevar solo los colores, porque Planning se seguiría viendo
  distinto.
- **Sí:** la gráfica de Estadísticas con la paleta.
- **Sí:** un alto mínimo mayor (`4.4rem`). Se descartaron subir la escala por hora (el día se hace más largo) y las dos cosas a la vez.
  Precio: las muy cortas se ven más altas de lo que duran.
- **Sí:** cascada para los cruces, solo en el móvil. Se descartaron un máximo de dos columnas con "+N" y dejar las columnas como están. En
  el ordenador se descartó la cascada, porque taparía tarjetas que hoy se ven enteras. Precio: una tarjeta puede quedar casi tapada si
  empieza a la misma hora; el detalle permite llegar a ella.
- **Sí:** el detalle en todos los tamaños, también para las actividades sin hora. Se descartó solo en el móvil (dos comportamientos que
  mantener).
- **Sí:** el detalle con "Editar", marcar y borrar. Se descartó solo "Editar", porque en cascada los iconos de una tarjeta tapada pueden
  quedar debajo de otra.
- **Sí:** en el móvil, el detalle como hoja desde abajo. Se descartó el diálogo centrado siempre.
- **Sí:** este spec va antes del 03.
- **Sí:** "Cerrar" es un icono (una X) en la esquina superior derecha del detalle, sobre el color del título, de `4.4rem` para el
  dedo. Pedido por el usuario al revisar el paso 6 (2026-12-17). Con el teclado va el último (tras Editar, Marcar y Borrar) y se llama
  "Cerrar"; el foco al abrir sigue en "Editar", la acción principal.
- **Sí:** en el móvil, tocar fuera del detalle lo cierra. Pedido por el usuario al revisar el paso 6 (2026-12-17); en el ordenador no,
  porque lo pidió solo para el móvil.
- **Sí:** los toasts como popover (`toast.js`), en la capa superior del navegador, para toda la app. Decidido al implementar el paso 6
  (2026-12-17): con el detalle abierto (un `<dialog>` modal), el toast de marcar quedaba detrás del velo, oscurecido. Se descartaron
  un aviso propio dentro del detalle y cerrar el detalle si el cambio falla.
- **Sí:** las que solo se tocan por el alto mínimo se apartan: en el ordenador, lado a lado; en el móvil, la siguiente baja empujada.
  Decidido al implementar el paso 5 (2026-12-17): con "encima la que empieza más tarde", la siguiente (que empieza diez minutos
  después, 11px más abajo) tapaba casi entera a la corta. En el móvil se descartaron lado a lado (a 125px por tarjeta, "Pagar luz" y su
  hora salen cortados), lado a lado sin iconos y dejarlo así. Precio: en el móvil, una empujada no está en su hora en la cuadrícula, y
  con varias cortas seguidas el desfase se acumula. `stack` pasó a contar en todo el día y no en cada grupo de cruces, para que la
  que empieza más tarde quede encima también entre las que no se cruzan.
- **Sí:** los botones secundarios siguen en Lavanda (1.44:1 sobre la loseta blanca), porque su texto Uva (7.4:1) los identifica, como
  permite WCAG 1.4.11. Decidido al implementar el paso 3 (2026-12-17), al chocar "botones ≥ 3:1" con "Planning se ve igual". Se
  descartaron un borde Uva de 1px y botones de contorno sin fondo, que cambiaban Planning.
- **No:** la vista de mes con las actividades (necesita una ruta nueva en el backend), la posición del toast en el móvil, "hoy" a
  medianoche y el duplicado al volver a aplicar. Quedan para otros specs.

**Propuestas en este spec, para revisar al leerlo**

- El desplazamiento de la cascada, `1.6rem` por columna: deja ver el borde de cada tarjeta tapada y, con tres, el texto aún tiene casi
  todo el carril.
- Encima, la que empieza más tarde; a igual inicio, la más corta. Así se ve el título de todas las que se cruzan y lo que sigue de la
  larga.
- Al marcar desde el detalle, el detalle no se cierra, para que se vea el cambio.
- `week.js` pasa propiedades CSS en lugar de `top`, `height`, `left` y `width`, para que una media query elija entre columnas y cascada
  sin JavaScript que mire el ancho.

## Riesgos

| Riesgo | Mitigación |
| --- | --- |
| Cambiar el CSS global rompe una página que no se recorre | Los pasos 2 y 3 recorren las once páginas de Auth y Training a 375 y 1280, con capturas. |
| Un color propio de Training (estados de una serie, rachas) pierde contraste | Se mide el contraste en cada página, no solo en la paleta. |
| Los tests de Node comprueban clases o estilos que cambian | El criterio pide que pasen sin cambiar lo que comprueban. Si alguno mira un detalle de estilo, se avisa antes de tocarlo. |
| El alto mínimo tapa la siguiente actividad | Se apartan: lado a lado en el ordenador, empujada hacia abajo en el móvil. |
| En el móvil, muchas cortas seguidas acumulan desfase con su hora | Cada tarjeta dice su hora; se anota si se ve en la práctica. |
| Con muchas actividades a la misma hora, la cascada se sale del carril | Con más de tres se sigue desplazando; queda el detalle. Se anota si se ve en la práctica. |
| El spec 03 se escribió antes que este | Se repasa antes de aprobarse, para usar el detalle y la paleta. |

## Lo que **no** está en este spec

- La posición del toast en el móvil.
- Que "hoy" cambie a medianoche con la página abierta.
- Que volver a aplicar una plantilla no duplique lo hecho.
- La vista de mes con las actividades.
- Modo oscuro.
- Fuentes descargadas.
- Cambios en el backend o en la API.

Cada una, si llega, va en su propio spec.
