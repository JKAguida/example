# Frontend

Movido de CLAUDE.md el 2026-12-14, sin cambios. "Ver Decisiones → X" remite a `docs/decisiones/x.md`; el estado y los hallazgos, a `docs/estado.md`.

- Varias páginas, sin router: cada URL es un HTML y el navegador hace de router. El equivalente de un
  guard de ruta es una función que cada página protegida llama al cargar (`me()`); es opt-in, igual que
  los middlewares del backend
- Componentes como Custom Elements **sin Shadow DOM**, para que `app.css` (global, BEM) los estilice.
  Se construyen con `createElement` + `textContent`, nunca `innerHTML` con datos
- Cada componente pinta en `connectedCallback` y empieza con `replaceChildren()`: puede ejecutarse varias
  veces y debe dejar siempre lo mismo. Cada módulo importa sus propias dependencias
- Los Custom Elements se reservan para lo que comparten varias páginas (header, footer, navegación). El
  contenido propio de una página lo pinta su script: el perfil vive en `me.js`, no en un `<jk-profile>`.
  Como la copia guardada solo se valida por estructura, la página tolera campos ausentes (pinta un guion).
  `ROLE_LABELS` en `me.js` traduce los valores de `RoleType` a texto; un rol desconocido se muestra tal
  cual (decidido el 2026-12-05)
- **Menú de hamburguesa en `jk-header`** por debajo de 768px (el mismo corte que el resto del CSS, que es
  mobile-first). El estado abierto/cerrado vive en un solo sitio, el `aria-expanded` del botón: lo escribe
  el componente, lo lee `app.css` (`.header__toggle[aria-expanded="true"] + .header__menu`) y lo anuncian
  los lectores de pantalla. Escape cierra y devuelve el foco al botón. No se cierra al hacer clic fuera.
  El header marca su navegación con `header__nav` para plegar solo esa y no la del footer
  (decidido el 2026-12-05)
- En `app.css` el orden importa cuando dos clases pesan lo mismo: `.header__logout` va después de `.btn`
  para poder cambiarle relleno y tamaño de letra, igual que `.form__btn--primary`
- El botón de cerrar sesión vive en `jk-header`, no en `jk-navigation`: el footer también pinta la
  navegación y el botón saldría dos veces. Se apaga mientras responde el servidor (decidido el 2026-12-05)
- **El enlace del correo lleva el token tras `#`** (`…/confirm-account.html#confirmation=<token>`): el
  navegador no manda el fragmento al servidor, así que tampoco queda en el registro del servidor del front.
  La página lo lee de `location.hash`, limpia la barra con `history.replaceState` antes de pedir nada y
  recarga ante `hashchange` (otro enlace pegado en la misma pestaña). Front y API se despliegan juntos: un
  JS viejo en caché mandaría el token en la URL (decidido el 2026-12-07)
- **El token del enlace se guarda en `sessionStorage` hasta usarlo** (`frontend/shared/link-token.js`, una
  clave por página): una recarga no lo pierde (en el móvil, salir al gestor de contraseñas recarga). Se
  borra al gastarlo o cuando el servidor responde 401; sin respuesta del servidor se queda. Un enlace nuevo
  manda sobre el guardado. Se eligió frente a limpiar la barra solo tras usarlo (el token se quedaría a la
  vista y en el historial). Precio: el token es legible por JS de la página durante 30 minutos como mucho,
  igual que el access token (decidido el 2026-12-07)
- **El refresh va de una pestaña en una** (`refreshOneTabAtATime()` en `api.js`): la petición se hace
  dentro de un candado con nombre de la Web Locks API (`jkapp-refresh`), que comparten las pestañas del
  mismo origen. La segunda espera; cuando le toca, el navegador ya guardó la cookie nueva y renueva con esa,
  en vez de presentar la usada y cerrar todas las sesiones. Sin `navigator.locks` (navegador antiguo o http
  fuera de localhost) se renueva sin candado. Precio: una renovación más por pestaña, y si un refresh se
  cuelga las demás pestañas esperan (decidido el 2026-12-07)
- **La página de confirmar cuenta pide la contraseña** antes de llamar a `/auth/confirm` (no confirma sola al
  cargar). Decide por el `code`: con `BAD_CREDENTIALS`, o sin respuesta del servidor, avisa y deja el
  formulario para repetir con el mismo enlace; con otro 401 (enlace que no vale) manda a pedir otro correo. El
  enlace "Recupérala" es la salida de quien no conoce la contraseña (decidido el 2026-12-07)
- Access token en `sessionStorage` (por pestaña). Una pestaña nueva lo recupera con `/auth/refresh`, que
  solo necesita la cookie httpOnly. Se descartó `localStorage` para el token por la guía de OWASP
- Copia del perfil en `localStorage` con fecha, solo para mostrar: nunca decide permisos. El guard no se
  fía de ella si la pestaña no tiene access token. Se borra en login, logout y refresh fallido
- Esa copia se valida por **estructura** (JSON válido, `saved_at` numérico, `profile` objeto), no por
  campos: así `api.js` no necesita saber qué lleva un perfil. También se descarta si `saved_at` es una
  fecha futura (reloj adelantado al guardar), porque no caducaría. La que no pasa se borra y se pide el
  perfil al servidor (decidido el 2026-12-05)
- **`me()` informa, la página decide.** Devuelve siempre `{ state }` y nunca lanza: `'ok'` (con `profile`),
  `'no-session'` (401) o `'error'` (servidor caído, 500, respuesta ilegible; la sesión puede seguir viva).
  Mismo estilo que `fetchAPI`. `api.js` no pinta interfaz: el aviso lo muestra cada página
  (decidido el 2026-12-05)
- **`refresh()` solo informa; quien manda al login es `fetchAPI`**, en un único lugar, para que cualquier
  petición futura lo herede. `refresh()` es el único dueño de la nota `refreshInProgress` (no recibe
  parámetros). El login usa `hasSession()`, que le pregunta a `refresh()` directamente y tampoco redirige:
  la página decide ir a la app. No pasa por `me()` porque eso provocaba un bucle de recargas (decidido el
  2026-12-05)
- **`refresh()` distingue tres salidas** (`{ state, response }`): `'ok'` guarda el token; `'no-session'`
  (solo un 401) limpia token y copia y `fetchAPI` manda al login; `'error'` (500, servidor caído) no borra
  nada ni redirige, y `fetchAPI` devuelve esa respuesta fallida, así `me()` da `'error'` y la página avisa.
  `hasSession()` con error deja a la persona en el login sin borrar nada. Se descartó dejarlo como estaba:
  un 500 pasajero durante el refresh cerraba la sesión de la pestaña (decidido el 2026-12-07)
- **Un 401 en la petición repetida justo después de renovar es sesión terminada**: `fetchAPI` limpia y manda
  al login (solo reintenta una vez). Sigue siendo el único sitio que redirige; se descartó que lo hiciera
  `me()` (decidido el 2026-12-07)
- `fetchAPI` refresca ante `ACCESS_TOKEN_EXPIRED` en cualquier ruta, y ante `TOKEN_INVALID` **solo** en
  `/auth/me`: el backend usa ese mismo `code` para los tokens de verificación (confirmar cuenta,
  recuperar contraseña), y refrescar ahí mandaría al login a un visitante anónimo
- **`shared/error-message.js` da el texto de un error**: el `msg` del servidor, salvo con `TOO_MANY_ATTEMPTS`, que enseña los minutos de
  espera ("Vuelve a intentarlo en 13 minutos."). Decide por el `code` y redondea hacia arriba, para que quien vuelva a la hora indicada no
  siga bloqueado. Lo usan login, registro, recuperar y reenviar. Sin cuenta atrás ni reintentos (2026-12-15)

## El front llama a `/api` en su mismo origen (2026-12-19)

- **`API_BASE = '/api'` en `shared/api.js`, sin host.** Una URL que empieza por `/` la completa el navegador con el origen de la página,
  así que el mismo código vale en desarrollo y desplegado. Antes tenía `http://localhost:8000` fijo: el front se servía en el puerto 3000
  y la API en el 8000
- **Desarrollo y Apache reparten igual**: `/api/...` entra por `public/index.php` y lo demás sale de `frontend/`. En desarrollo lo hace
  `router-dev.php`; en Apache, `deploy/virtualhost.conf` (ver `infraestructura.md`). Es el patrón del sistema de almacén
- **Descartado**: un `config.js` que el despliegue reemplaza (desarrollo con dos orígenes y CORS, producción con uno; un paso de
  despliegue que se puede olvidar) y deducir la URL del origen de la página (el código conocería los entornos)
- **Descartado un `<meta name="api-base-url">`** para apuntar a otro host, como tiene el almacén: aquí no hay ese caso
- **Precio**: ya no se puede servir `frontend/` con cualquier servidor estático; hace falta uno que reparta `/api`. Los tests de Node
  comprueban `/api/...` en vez de la URL completa

## Paleta y bento de toda la app (spec 04, 2026-12-17)

Spec `specs/04-readable-day-and-app-palette.md`, con lo descartado de cada decisión.

- **Una sola paleta, 60 · 30 · 10, en `frontend/shared/app.css`**: es el único archivo que escribe colores; los demás usan sus variables.
  La excepción son los ocho colores de las actividades, en `frontend/Planning/shared/activities.css`. Niebla `#F5F2FF` y blanco (60 %),
  Lavanda `#DDD0FF` y Uva `#4B2E83` (30 %), Violeta `#6C44D9` (10 %), texto Tinta `#2B1A4F`. Era la paleta de Planning; se llevó a toda
  la app a petición del usuario, para que las páginas no se vean de tres maneras. Ninguna página necesita ya `class="planning"` para tener
  sus colores
- **Bento**: losetas blancas con borde Lavanda, sin sombras ni degradados, y menos radio cuanto más dentro (`1.6rem` fuera, `1.2rem` dentro,
  `0.6rem` lo más interior). Dentro de una loseta, `--secondary-color` pasa a Uva. La letra es la del sistema: sin descargas ni cambios en
  la CSP
- **Violeta solo para lo que pide atención**: `.btn--accent` en la acción principal de cada página (guardar, añadir, iniciar la rutina) y
  el contorno del foco, que vuelve en `main` y en los diálogos. Los botones secundarios van en Lavanda con texto Uva: sobre blanco el
  fondo da 1.44:1, pero un botón con texto se reconoce por su texto (WCAG 1.4.11, 7.4:1). Decidido por el usuario el 2026-12-17; se
  descartaron un borde Uva de 1px y botones de contorno, que cambiaban Planning
- **Reglas de formulario globales**: `.form` es una loseta y sus campos van sobre Niebla, para todas las páginas. Al pasar de `.planning
  .form` a `.form` bajó la especificidad, y reglas viejas de igual peso cargadas después empezaron a ganar: se quitaron. Al mover CSS
  global, comparar estilos calculados y píxeles antes y después, también con hover y foco
- **Toasts con los colores estándar en toda la app**: éxito verde, aviso amarillo, error rojo e info Violeta. `toast.js` pone siempre
  `toast--info` y encima la del tipo: info va primero en el CSS
- **Los toasts son popovers** (`popover="manual"` y `showPopover()` en `toast.js`): el navegador los pinta en la capa superior, encima de
  un `<dialog>` modal abierto y de su velo. Antes, con el detalle de una actividad abierto, el aviso quedaba detrás, oscurecido. Por ser
  popover, `app.css` le fija `inset` y `margin: 0` (el navegador lo centraría). Decidido por el usuario el 2026-12-17; se descartaron un
  aviso propio dentro del detalle y cerrar el detalle si el cambio falla
- **`.layout__main` lleva `min-width: 0`**: como elemento de la rejilla crecía hasta su contenido más ancho, y Estadísticas con la tabla de
  progreso abierta se salía de la pantalla a 375px (ya pasaba antes del spec)

## Babylon.js: la primera librería de terceros del front (2026-12-23)

- **Primero una página de prueba, sin juego** (`frontend/Games/Sandbox/`, "Juego (prueba)" en el menú): una escena con suelo, un cubo que
  gira y una esfera, para conocer la librería antes de decidir qué juego hacer. Decidido por el usuario; se descartaron empezar ya con un
  juego solo en el front y un bounded context `Games` que guarde puntuaciones (se puede añadir después)
- **Babylon.js copiado en el repositorio** (`frontend/lib/babylon/babylon.js`, versión 9.40.0, el build UMD que deja la global `BABYLON`),
  con su `license.md` y `NOTICE.md`, que la licencia Apache-2.0 pide distribuir con la copia. Se bajó del paquete `babylonjs` de npm y se
  comprobó contra su `integrity`. Decidido por el usuario: funciona sin internet y no depende de un tercero al cargar. Se descartó un CDN
  (jsDelivr) con versión fija y SRI. **Precio**: 9 MB en git (unos 2 MB comprimido) y actualizarlo a mano: bajar la versión nueva del
  paquete de npm, comprobar su `integrity` y reemplazar los tres archivos
- **La carpeta es `lib/` y no `vendor/`**: el `.gitignore` tiene `vendor/`, que ignora cualquier carpeta con ese nombre, también dentro de
  `frontend/`; git no la vería y el despliegue saldría sin la librería
- **Un `<script>` clásico antes del módulo de la página**: los módulos se ejecutan después de los scripts clásicos, así que `BABYLON` ya
  existe. `router-dev.php` y Apache no cambian (ya sirven `.js`)
- **La página pide sesión** (`me()`), como el resto del menú. La escena arranca solo con `'ok'`; con `'error'` avisa, y sin WebGL
  (`Engine.isSupported()`) avisa en vez de lanzar. Decidido por el usuario; se descartó una página pública
- **La escena vive en `scene.js` y no sabe de la sesión**: recibe el lienzo y devuelve el motor. Así se puede probar sola
- **Los colores de la escena salen de las variables de `app.css`** (`getComputedStyle` + `Color3.FromHexString`): sigue siendo el único
  archivo que escribe colores. El lienzo lleva `tabindex="0"` (las flechas giran la cámara, y el foco se ve en Violeta) y
  `touch-action: none` (arrastrar en el móvil gira la cámara en vez de desplazar la página)
