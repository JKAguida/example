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
  La excepción son los ocho colores de las actividades, en `frontend/Planning/shared/activities.css` (y desde el 2026-12-23 los del valle,
  en `frontend/Games/Valley/valley.css`: ver más abajo). Niebla `#F5F2FF` y blanco (60 %),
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

- **Primero una página de prueba, sin juego** (`frontend/Games/Sandbox/`, "Juego (prueba)" en el menú; **borrada** el mismo día con la
  entrega 1 del valle, ver abajo): una escena con suelo, un cubo que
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
- **La escena vive en `scene.js` y no sabe de la sesión**: recibe el lienzo y devuelve el motor. Así se puede probar sola (el valle sigue
  el mismo patrón con `world.js`)
- **Los colores de la escena salen de las variables de `app.css`** (`getComputedStyle` + `Color3.FromHexString`): sigue siendo el único
  archivo que escribe colores. El lienzo lleva `tabindex="0"` (las flechas giran la cámara, y el foco se ve en Violeta) y
  `touch-action: none` (arrastrar en el móvil gira la cámara en vez de desplazar la página)

## El valle de cristales: caminar por un bioma (2026-12-23)

Pedido por el usuario con una imagen de referencia (colinas doradas al atardecer, un río turquesa, agujas de roca con cristales que
brillan, pinos): un personaje que camine por un bioma así, en primera o en tercera persona. Va en cuatro entregas: 1, el bioma; 2, la
pícara en tercera persona con Havok y teclado y ratón; 3, la primera persona; 4, el táctil. Cada decisión, del usuario:

- **Bioma procedural low-poly**: todo se genera en código (relieve con ruido, río tallado, agujas, cristales, pinos y piedras con
  instancias). Se descartaron modelos descargados para el paisaje (binarios, licencias y un estilo que depende de lo que se encuentre)
- **Las librerías, copiadas en el repositorio, no por CDN.** El usuario preguntó por un CDN "para no descargar tanto"; se aclaró que un
  CDN no reduce lo que baja quien juega (los navegadores separan la caché por sitio desde 2020), solo el peso del repositorio y del
  servidor, y se quedó con la copia. En `frontend/lib/`, todas comprobadas contra el `integrity` de npm:
  - `babylon/babylonjs.materials.min.js` (9.40.0, Apache-2.0, 386 KB): **el paquete completo** de materiales, elegido por el usuario
    frente a solo el cielo y el agua (77 KB). Hoy se usa solo `WaterMaterial`
  - `babylon/babylon.glTF2FileLoader.min.js` (9.40.0, 437 KB): solo el cargador de glTF 2, el formato de los `.glb`, en vez del paquete
    de cargadores completo (904 KB). Lo usa la entrega 2
  - `havok/` (`@babylonjs/havok` 1.3.14, MIT): `HavokPhysics_umd.js`, `HavokPhysics.wasm` (2 MB) y su `LICENSE`. Lo usa la entrega 2
  - Las tres de Babylon comparten la misma licencia, así que hay un solo `license.md`. Para actualizar: bajar la versión nueva de npm
    (las tres de Babylon con el mismo número que el núcleo), comprobar su `integrity` y reemplazar los archivos
- **Física con Havok** (entrega 2), frente a cuentas propias sobre la altura del terreno. Precio: 2 MB de `.wasm` y que la colisión no se
  prueba en Node. A favor: `PhysicsCharacterController` del núcleo resuelve pendientes y suelo, y la forma de colisión sale de las
  mismas alturas que la malla (`heightAt`)
- **`.wasm` y `.glb` con su tipo** en `router-dev.php` y en `deploy/virtualhost.conf` (`AddType`): el navegador solo compila un `.wasm`
  en streaming si llega como `application/wasm`
- **Personaje: la pícara encapuchada de KayKit** (`Rogue_Hooded.glb`, Kay Lousberg, CC0), con esqueleto y 76 animaciones (pesa 3,6 MB
  por eso). Se descartaron uno hecho con primitivas, la maga del mismo pack y el robot RobotExpressive (CC0, 464 KB, pero desentona con el
  paisaje). Llega en la entrega 2
- **Controles: teclado y ratón, y táctil** (joystick propio a la izquierda, arrastrar a la derecha para mirar), coherente con el resto
  de la app, pensada primero para el móvil
- **Página nueva `frontend/Games/Valley/`, "Juego" en el menú**, y se borró `Games/Sandbox/`
- **Los colores del bioma son la segunda excepción** a "solo `app.css` escribe colores": variables `--valle-*` en `valley.css` (solo
  carga en esa página), que `palette.js` lee con `getComputedStyle`. Se descartaron ampliar la paleta global de `app.css` y constantes en
  JavaScript (rompería que los colores vivan en CSS)
- **El cielo es un shader propio** (`sky.js`: degradado, resplandor del sol y nubes de ruido, con colores `--valle-*`), no
  `SkyMaterial`. Al probarlo, el modelo físico de `SkyMaterial` dejaba gris azulado oscuro el cielo lejos del sol con el sol bajo, y
  la imagen es un atardecer anaranjado; se probaron tres combinaciones de parámetros. Decidido por el usuario a la vista de la captura
- **Separación puro / Babylon**: `noise.js`, `river.js`, `terrain.js` y `layout.js` no usan Babylon ni el navegador y se prueban en
  Node (`valley-terrain.test.mjs`, `valley-layout.test.mjs`); `world.js` y sus piezas (`terrain-mesh`, `sky`, `water`, `spires`,
  `vegetation`, `palette`) se prueban en el navegador. El valle sale de una semilla fija: es siempre el mismo
- **Sin `adaptToDeviceRatio`** en el motor del valle: en pantallas densas dibuja a resolución CSS, que basta para un paisaje y ahorra
  mucho en el móvil. El agua dibuja la escena dos veces más (reflejo y refracción a 512 px): es lo más caro

## Que el valle no se vea liso: texturas, sombras, postproceso y pasto (2026-12-23)

El usuario vio el terreno "muy liso" (un color por vértice cada 2 m y sin sombras). Se explicaron las técnicas (texturas de detalle,
mapas de normales, sombras, geometría de pasto) y decidió:

- **Texturas generadas en código**, no fotos CC0 (fotográficas, chocan con el low-poly) ni la librería de texturas procedurales de
  Babylon (otra dependencia, con un pasto genérico). `detail-textures.js` (puro, con tests) calcula pasto, roca y arena que se repiten
  sin costuras, cada una con una **máscara de luminosidad** (gris alrededor de `DETAIL_MEAN`, que multiplica el color de los vértices:
  no es un color nuevo, y el material compensa con `1 / DETAIL_MEAN`) y un **mapa de normales**. Las ondas del agua usan ya el mismo
  `normalPixels`. `noise.js` admite un periodo distinto por eje (`periodY`) para las vetas del pasto
- **El terreno pasa a `TerrainMaterial`** (librería de materiales). Su mapa de mezcla (`terrain-mix.js`, puro, 512 px, 0,8 m por
  píxel) sigue las reglas de los colores por vértice: roca en lo empinado y arena en el lecho y la orilla. Cómo lo lee el material
  (leído en su shader): el rojo multiplica el pasto, el verde lo cambia por roca y el azul por arena, así que el rojo va siempre a 255.
  La fila 0 del mapa es el norte: comprobado en el navegador con un mapa de prueba. Las agujas y las piedras llevan la textura de roca
- **Sombras del sol**: `CascadedShadowGenerator` (`shadows.js`); proyectan el terreno, las agujas, los pinos y las piedras, no los
  cristales (translúcidos). `darkness` 0,35: la luz del cielo rellena las sombras
- **Postproceso** (`postprocess.js`, `DefaultRenderingPipeline`): bloom, algo de contraste, grano y viñeta del color `--valle-suelo-luz`.
  **Sin mapeo de tonos**, aunque el plan decía ACES: con ACES y con el neutro de Khronos se apagaban el naranja del cielo y el
  resplandor del sol; se comparó con capturas. Va atado a la cámara: el cambio de cámara de la entrega 3 tendrá que pasarle la nueva
- **Con postproceso, todo material tiene que entregar su color en espacio lineal**: los de Babylon lo hacen solos cuando
  `scene.imageProcessingConfiguration.applyByPostProcess` es true, y el pipeline lo devuelve a gamma. El shader propio del cielo no lo
  hacía y quedaba lavado (pasaba dos veces a gamma); ahora convierte él mismo, mirando ese valor en cada fotograma. Se descartó poner
  `fromLinearSpace = false` en el pipeline: arreglaba el cielo pero oscurecía y saturaba todo lo demás. Cualquier shader propio que se
  añada tiene que hacer lo mismo
- **Matas de pasto** alrededor de la cámara: `grass.js` (puro, con tests) las reparte por celdas de 8 m con una semilla por celda (la
  misma celda da siempre las mismas, en cualquier orden) fuera del agua, de las laderas empinadas y de las agujas; `grass-field.js` las
  dibuja con instancias finas y rehace la lista al cambiar de celda, encogiendo las del borde para que no se corten en un círculo. El
  viento es un `MaterialPluginBase` del núcleo que inyecta un balanceo en el shader de vértices (`CUSTOM_VERTEX_UPDATE_WORLDPOS`)
  proporcional a la altura dentro de la mata. Las briznas llevan la normal hacia arriba: se iluminan como el suelo
- **`quality.js`** (puro): en el móvil (`engine.hostInformation.isMobile`), sombras de 1024 px y 2 cascadas en vez de 2048 y 3, FXAA en
  vez de MSAA ×4, y pasto en 20 m con 60 candidatas por celda en vez de 32 m con 110

## Generador de modelos del valle (desde el 2026-12-23)

Para acercar el valle a la imagen de referencia (generada con IA: arte de referencia, no meta literal), el usuario decidió
que los modelos (rocas esculpidas, pinos con follaje, flores y piedrecitas) los genere Claude con código, y antes que el
cambio de atmósfera, que queda para después.

- **Un script de Node sin dependencias** en `tools/valley-assets/`, como el resto del proyecto (sin npm). Descartados:
  instalar Blender (300 MB y lo necesitaría quien regenere), generarlo todo al cargar la página (sin horneado en alta
  resolución y carga más lenta) y los packs CC0 o de herramientas de IA (estilo ajeno; el usuario pidió que se generara todo)
- **Los archivos generados se suben al repositorio** (`frontend/Games/Valley/assets/`), para que la web no tenga que
  generarlos. Mismo resultado con la misma semilla
- **Sin colores en los .glb**: materiales blancos y mates con nombre ("ranuras": roca, tronco, agujas…) que el juego pinta
  con la paleta de `valley.css`. En los colores por vértice van datos (oclusión, máscaras), no colores
- **Sin coordenadas de textura desplegadas ni mapas de normales horneados**: sin Blender, desplegar el UV de una roca
  irregular es lo difícil. En su lugar, más geometría facetada, oclusión por vértice y el detalle fino proyectado desde los
  tres ejes al dibujar. Si al verlo falta detalle, se reconsidera
- **Esculpir con surface nets** sobre funciones de densidad (negativa dentro), en vez de marching cubes: sin tablas de
  casos y con mallas más regulares
- **El ruido 3D va en `noise.js`** del juego (`valueNoise3`, `fbm3`): generador y juego comparten el mismo ruido
- **Paso 2, las rocas (2026-12-23)**: cuatro agujas (`spires.glb`) y seis piedras (`boulders.glb`). Las piedrecitas pasan al paso
  4, donde se siembran, para no subir modelos que nada usa
  - **Cada aguja usa una variante por turno** (con seis agujas salen las cuatro), girada y con **escala uniforme**
    `radio del reparto / radio del modelo`: ocupa a ras de suelo justo lo que `layout.js` le reservó, y el pasto, los pinos y las
    piedras siguen sin meterse en la roca. La altura sale del modelo, así que `rockHeight` y `pillars` de `layout.js` (y
    `stretch` de las piedras) ya no se usan; se dejaron para no cambiar el reparto (cada campo consume un número del generador
    con semilla). El cristal va en la cima que trae el modelo (`extras.anchor`)
  - **Escala uniforme también en las piedras**: con una deformada, la luz de las caras sale torcida. La variedad la dan las
    variantes
  - **Lector `.glb` propio** (`glb-reader.js`, puro) en vez del cargador glTF de Babylon: el cargador cuelga las mallas de un
    nodo con escala negativa (de mano derecha a izquierda) y eso complica las instancias finas y la posición del cristal. Los
    números se leen tal cual (la roca sale reflejada, da igual) y se invierte el sentido de los triángulos: sin invertirlo
    Babylon dibujaba las caras de dentro (comprobado en el navegador)
  - **El detalle en los tres ejes lo hace un plugin propio sobre `StandardMaterial`** (`rock-models.js`), no el
    `TriPlanarMaterial` de la librería: con él, las agujas daban píxeles inválidos que el bloom convertía en rectángulos negros
    (sin bloom no se veían; con `StandardMaterial` desaparecían; sin el relieve ni el brillo seguían). No se llegó a la línea
    exacta de su shader. El plugin mezcla tres lecturas de la textura de roca según la normal y suma el relieve con la mezcla
    "UDN"
  - Resolución: 0,45 m en las agujas (unos 29 000 triángulos cada una) y 0,11 m en las piedras (unos 1 900). En total 2,5 MB
- **El cristal nace entre las rocas, no encima (2026-12-23)**: lo vio el usuario comparando con su imagen. Las agujas son
  ahora un anillo de columnas anchas (dos casi tan altas como la aguja) y un segundo anillo más bajo alrededor de un hueco
  hexagonal con suelo de roca; el hueco se recorta al final de la densidad, sin ruido, para que la roca nunca atraviese el
  cristal. El modelo marca su encaje (`extras.socket`: centro, radio y suelo) en vez de una cima. El cristal toma el radio del
  encaje y mide entre 1,5 y 2,1 veces lo alto de la roca (el `crystalHeight` del reparto solo elige dentro de ese margen);
  `crystalRadius` del reparto deja de usarse, como `rockHeight`
  - **El talud puede pasar un 30 % del radio reservado**: con el racimo más ancho, encajar el talud en el radio del reparto
    encogía las agujas. Los pinos guardan 5 m más, el río 4 m y las matas que quedan debajo del talud no se ven
- **Cristales con punta biselada y chispas dentro (2026-12-23)**, pedido por el usuario junto con lo anterior: `crystals.js`
  (sale de `spires.js`). La punta es un chaflán y una pirámide rematada por una cara pequeña, como un cuarzo. Un plugin del
  material, en `CUSTOM_FRAGMENT_BEFORE_FOG` (todavía en espacio gamma), dibuja un degradado (color del cristal abajo, blanco
  cálido arriba, más luz donde la cara mira a la cámara) y las chispas: seis puntos hacia dentro por la línea de vista, una
  chispa posible por celda de 0,8 m, más abundantes abajo, que titilan. Como están a distintas profundidades, al moverse se
  desplazan entre sí y parecen dentro. La altura dentro del cristal (0 a 1) llega como atributo propio por vértice
  (`crystalHeight`), calculado tras fusionar las mallas
- **Los cristales no tienen luz propia (2026-12-23)**: lo vio el usuario, el halo cian cruzaba las rocas y los pinos que tapaban
  al cristal. Lo pintaba un `GlowLayer` con `addIncludedOnlyMesh`: en su imagen aparte solo dibujaba los cristales, nada los
  tapaba, y la sumaba encima de todo. Se quitó (eligió "Quitar el GlowLayer" frente a dibujar oclusores en él). Probado el bloom
  en su lugar: no da halo (al doble agrandaba el sol; la emisión ×1,8 solo aclaraba el cuerpo). Al ofrecerle un aura con
  profundidad, el usuario decidió que **no deben tener luz propia**: solo el moteado y el reflejo del sol. Fuera también la
  emisión y su pulso; el color sale del difuso y el especular. Siguen sin bruma: con ella pierden el cian y el más lejano casi
  desaparece. Las chispas que suben por fuera se quedan
- **El cristal, un modelo generado (2026-12-23)**, pedido por el usuario con otra imagen de referencia: la punta se veía
  "empalmada" (eran tres cilindros apilados, cada uno con sus tapas, y al ser translúcido las tapas de dentro se veían como
  bandas). `tools/valley-assets/crystals.js` genera `crystals.glb` (tres variantes, 98 triángulos cada una): **una sola malla
  cerrada**, prisma hexagonal de caras desiguales con estrías (4 franjas por cara, los puntos entre franjas hundidos hacia el
  eje), unas 15 veces el radio de alto, y la punta con un filo corto desplazado del eje (una cara grande y tendida de un lado,
  cortas y empinadas del otro), no una pirámide centrada. En los colores de los vértices, datos: altura, tono de la franja y
  punta. Reemplaza al cristal de tres cilindros de arriba
  - **Motitas en el shader** (eligió el usuario frente a pintarlas en una textura del modelo): el plugin de siempre, ahora con
    cuatro colores (turquesa, verde, dorado y violeta), celdas más altas que anchas y más abundantes abajo. Se mezclan hacia su
    color en vez de sumarse (sumadas salían blancas). Su titileo va de 0 a 1: con `0,45 + 0,55·sin` bajaba a −0,1 y dejaba
    medias lunas oscuras
  - **Degradado de la base a la punta**, con colores nuevos de la paleta (`--valle-cristal-hondo`, `--valle-cristal`,
    `--valle-cristal-oro`, `--valle-cristal-punta`; las motitas, `--valle-mota-verde` y `--valle-mota-violeta`): tiñe la luz que
    recibe, sin luz propia. Como es translúcido, suma la luz del sol que lo atraviesa, más cuanto más de frente se mira al sol a
    través de él (sin eso, con el sol detrás salía casi negro). Alfa 0,9 (antes 0,78: se veía la cara de atrás y se lavaba)
  - Se coloca con instancias finas por variante, escalado al radio del encaje y estirado en vertical al alto que pide el reparto
    (el modelo ya es casi así de esbelto: se estira poco y la punta casi no se deforma)
- **Paso 3, los pinos (2026-12-23)**: `tools/valley-assets/pines.js` genera tres variantes (`pines.glb`, 4 200 triángulos en
  total, 240 KB): tronco de siete lados algo curvo, verticilos de 4 a 6 ramas cada medio metro (más cortas hacia arriba, las de
  abajo caídas) y en cada rama de dos a cuatro tarjetas de agujas cruzadas. La silueta copia la del cono de lejos (unos 9 m de
  alto y 2 m de radio de copa) para que el cambio de nivel no salte a la vista
  - **La textura de agujas también se genera** (256 × 128, tallo con ramitas y agujas inclinadas hacia la punta) y va dentro del
    .glb. Es gris con alfa, una máscara como las texturas de detalle: el color lo ponen los vértices con `--valle-pino` y
    `--valle-pino-claro`, compensando su gris medio (`extras.needleMean`)
  - **Normales del follaje hacia fuera de la copa y algo hacia arriba**, no las del plano: así la copa se ilumina como un volumen y
    no como un montón de láminas (la técnica habitual con tarjetas). Por eso el material va sin iluminación de dos caras
  - **Recorte de alfa con `useAlphaFromDiffuseTexture`**: solo con `MATERIAL_ALPHATEST` el fondo de las tarjetas salía negro
    (comprobado en el navegador), porque el recorte compara con el alfa del material, que sin esa opción no incluye el de la
    textura. Recorte y no mezcla: sin ordenar triángulos y con sombras
  - **Dos niveles de detalle, sin fundido**: a menos de `quality.pineRadius` (70 m; 40 m en el móvil) el pino generado, más allá
    el cono de siempre. `pine-lod.js` (puro) reparte los índices y la lista se rehace cuando la cámara se mueve 4 m, no en cada
    fotograma. Las variantes se reparten por el índice del pino, así un pino no cambia de forma al acercarse. Se descartó un
    fundido con tramado (dither) al cambiar: más código en el shader para un salto que, con la bruma, se nota poco. Precio: de
    cerca de los 70 m, el cono se ve más liso y oscuro que el pino detallado
  - `vegetation.js` desaparece: los pinos pasan a `pines.js` y las piedras a `boulders.js`. `rock-colors.js` pasa a
    `model-colors.js`, con una función común (`toneColors`) para rocas, follaje y troncos. `glb-reader.js` devuelve los bytes
    del PNG de la textura de cada malla (`image`)
- **Paso 4, flores y piedrecitas del primer plano (2026-12-23)**: `meadow.glb` (99 KB) con tres matas de flor
  (`tools/valley-assets/flowers.js`: margarita, espiga y copa, de 170 a 260 triángulos) y cuatro grupos de cantos rodados
  (`pebbleRecipe` en `rocks.js`, surface nets a 3,5 cm, de 500 a 900 triángulos)
  - **Flores de geometría, sin texturas**: pétalos de dos o cuatro triángulos, como las briznas del pasto. Normales llevadas
    hacia arriba, por la misma razón que en el pasto (láminas sin caras negras a contraluz). **Las cabezas son el doble de lo
    real**: a tamaño real, junto a matas de pasto de medio metro, no se distinguían (comprobado en el navegador)
  - **Tres colores nuevos en `valley.css`**: `--valle-flor` (lila, que resalta sobre el dorado), `--valle-flor-clara` (crema) y
    `--valle-flor-centro` (ámbar). Se habían previsto dos; la tercera da una especie clara (margarita) frente a las lilas. El
    .glb guarda la parte de cada vértice (tallo, pétalo, centro) y cada especie dice en `extras` qué variable usa cada parte
  - **El reparto (`meadow.js`, puro) usa las celdas del pasto** y se rehace igual, al cambiar de celda. Las flores, en manchas de
    una especie (con alguna mezclada); las piedrecitas, sobre todo en la orilla, al pie de las agujas y en las laderas
    empinadas, y alguna suelta. Se mecen con el viento del pasto (`createWindPlugin` pasa a exportarse). No proyectan sombras
  - `quality`: `flowersPerCell` y `pebblesPerCell` (40 y 24; en el móvil, 20 y 12), en el radio del pasto

## Atmósfera del valle (desde el 2026-12-23)

Lo que quedaba del plan "Atmósfera primero", aplazado hasta terminar el generador. Cuatro entregas, cada una revisada y con su commit
antes de la siguiente: (1) más nubes y estrellas, (2) bruma por capas y sombras de nubes, (3) rayos de luz, (4) gradación de color.

- **Entrega 1, el cielo (2026-12-23)**: en el mismo shader de `sky.js`, una capa alta de velos estirados en una dirección (sobre un
  techo más alto que las nubes de siempre, encendidos por el sol cerca de él), el borde plateado de las nubes bajas que tienen el sol
  detrás y las primeras estrellas: una posible por celda de una rejilla sobre la dirección, solo en el violeta de arriba y lejos del
  resplandor del sol, con brillo y ritmo de titilar propios. Color nuevo `--valle-estrella` (crema muy claro), para no escribir el
  color en el shader
- **La bruma por capas y las sombras de nubes reemplazan el fragmento de niebla de Babylon** (`fogFragment` de
  `Effect.IncludesShadersStore`), decidido por el usuario el 2026-12-23. Es el único punto que comparten todos los materiales,
  `TerrainMaterial` incluido, que no acepta plugins. Precio aceptado: depende de un detalle interno de Babylon (fijo mientras no se
  cambie la copia de `frontend/lib/`; al actualizarla, revisar que el fragmento siga existiendo) y la sombra de nube oscurece el color
  final, no solo la luz del sol. Descartados: un postproceso con profundidad (otra pasada de toda la escena, unos 4 millones de
  triángulos más, caro en el móvil) y pasar el terreno a `StandardMaterial` con un plugin propio de mezcla (rehacer el terreno, con
  riesgo de cambiar cómo se ve)
- **Entrega 2, bruma por capas y sombras de nubes (2026-12-23)**: `atmosphere.js` genera los dos fragmentos (pura la parte que arma
  el texto, con tests). Se comprobó en el navegador, con el código compilado, que todos los materiales con niebla (terreno, agua,
  rocas, pinos, pasto, flores, piedrecitas) tienen `vPositionW`, `vEyePosition` y `viewDirectionW` antes del fragmento; el cristal
  no usa niebla
  - **Sin uniforms nuevos**: Babylon no los pasaría. Los colores (el de la paleta de lado, uno rosa violáceo de espaldas al sol
    mezclando `--valle-niebla` con `--valle-nube-sombra`, y `--valle-sol` hacia él) y la dirección del sol van como constantes en
    el texto del shader. **El tiempo viaja en `scene.fogStart`** (`vFogInfos.y`): con niebla exponencial, Babylon solo lo usaba en
    la fórmula reemplazada. La niebla de la escena sigue en `FOGMODE_EXP2`, que es lo que hace que los materiales incluyan el fragmento
  - **Neblina con la altura integrada a lo largo de la línea de vista** (fórmula cerrada de la niebla exponencial con la altura),
    sobre la bruma de distancia de antes algo más fina: espesa en el fondo del valle, fina en lo alto, y bien también mirando
    desde arriba
  - **Sombras de nube: el estiramiento del sol bajo se limita al de un sol a unos 17°**. Con el de verdad (6°) cada metro de altura
    desplazaba 10 m el punto de la nube y en las laderas salían rayas. Manchas de unos 130 m, cubren un 40 % del suelo de media
  - Un test lee la copia de Babylon y avisa si cambian los fragmentos que se reemplazan
- **Entrega 3, rayos de luz: desenfoque radial propio** (`godrays.js`), decidido por el usuario el 2026-12-23. Un `PostProcess`
  después del pipeline, sobre la imagen terminada: desde cada píxel, pasos hacia el sol en la pantalla, sumando lo muy brillante y
  cálido cerca de él. Lo que tapa el sol corta los rayos solo. Descartado `VolumetricLightScatteringPostProcess`: otra pasada de toda
  la escena (cara en el móvil) y una malla de sol que no existe. Precio aceptado: con el sol fuera de la pantalla se apagan (se
  desvanecen en un cuarto de pantalla), y algo brillante que no sea cielo podría soltar rayos (por eso solo cuenta lo cálido, no el
  cian de los cristales, y lo cercano al sol)
  - **Intensidad 1,6**, probada en el navegador: con 1,1 no se notaban; con 2,6 el resplandor se tragaba el cristal que tiene el
    sol cerca en la vista inicial; con 5 tapaba el cielo. Con un sol bajo y ancho detrás de las colinas sale más resplandor que
    haces definidos; los haces se ven donde las nubes los recortan
  - **Mirando de frente al sol, el cristal que tiene delante queda deslumbrado.** Se probó no sumar rayos sobre lo azulado y solo
    salvaba la base del cristal (el cuerpo ya sale casi blanco por el bloom): una mancha cian peor que el deslumbramiento. Se quitó
  - `quality.godRaySamples`: 48 pasos por píxel; 24 en el móvil
- **Entrega 4, gradación de color: las curvas del procesado de imagen de Babylon** (`ColorCurves` en `postprocess.js`), con el
  plan aprobado (solo código, sin LUT). Las sombras se tiñen con el tono de `--valle-cielo-alto` (violeta, unos 252°) y las luces
  con el de `--valle-sol` (ámbar, unos 30°); `hueDegrees` saca el tono de la paleta para no escribir grados sueltos. Va dentro del
  shader de imageProcessing que ya existía: no suma pasadas (apagarla y encenderla no cambia los fps)
  - **Valores** (`COLOR_GRADING`), probados en el navegador con la cámara quieta: sombras 60 con exposición +20, luces 45,
    saturación de medios +10. Con 35/20 el cambio no pasaba de 3 niveles; con 100 el pasto en sombra caía a la mitad; con
    exposición +40 en las sombras se lavaban las rocas. Precio aceptado: teñir hacia un violeta oscuro oscurece el primer plano
    (el pasto en sombra baja de 96 a 68 de rojo): queda más sombrío, como la imagen de referencia
  - Descartada una LUT (`.cube` o `.3dl`): un archivo más que generar y nada que no den las curvas para dos tonos

## La pícara en tercera persona (entrega 2 del valle, 2026-12-25)

Con la física en Havok y la pícara de KayKit ya decididas (ver "El valle de cristales"), el usuario aprobó el plan y decidió,
una cosa cada vez:

- **Una sola entrega**, frente a partirla en tres (física y cámara con una cápsula, después el modelo, después obstáculos y
  río) o en dos. Precio aceptado: un diff grande
- **La cámara se gira arrastrando** (y la rueda acerca o aleja), como la cámara provisional y como será el táctil. Descartados
  capturar el ratón con un clic (pointer lock: aviso del navegador, salir con Esc y otro camino para E4) y las dos cosas a la vez
- **WASD o las flechas la mueven según la cámara**: W hacia donde mira la cámara, S hacia la cámara, A y D a los lados, y ella
  se gira hacia donde camina. Descartado girarla con A y D y avanzar con W (rígido, y no casa con el joystick)
- **Corre (Shift) y salta (Espacio)**, frente a solo correr o solo andar: el valle mide 400 m
- **El río se vadea más lenta**: cuanto más hondo, más despacio (hasta la mitad a 1,2 m o más), y con el agua por encima de
  0,3 m no corre ni salta. Descartados una pared en la orilla (partía el valle en dos) y nadar (el pack no trae animación).
  Precio aceptado: el agua le llega al pecho y la superficie la corta
- **Qué choca: el terreno, cada aguja con su malla exacta, cada piedra con su envoltura convexa y cada pino con un cilindro en
  el tronco.** El pasto, las flores, las piedrecitas y los cristales no chocan. Descartadas las agujas con envoltura convexa
  (rellena sus huecos) y chocar solo con el terreno y los troncos. **Precio, medido**: armar las seis agujas para Havok tarda
  unos 440 ms al cargar en el equipo de pruebas (el terreno, 150 ms; los pinos, 6 ms)
- **Las armas del modelo se ven todas** (dos cuchillos, dos ballestas, un arrojadizo y la capa), frente a esconderlas o dejar
  solo un cuchillo

Lo que se eligió al escribirlo, a la vista del navegador:

- **Separación puro / Babylon**, como el resto del valle: `player-input.js` (teclas, velocidad según la cámara, el agua, el
  giro), `player-anim.js` (qué animación toca y el fundido) y `colliders.js` (troncos y paredes del borde) se prueban en Node;
  `follow-camera.js` también tiene sus cuentas puras (órbita, distancia, suelo). `physics.js` y `player.js` se prueban en el
  navegador
- **El suelo choca con la propia malla del terreno** (`PhysicsShapeMesh`), no con un campo de alturas: son exactamente los
  triángulos que se ven. Havok no escala formas ni sus instancias finas, así que cada aguja y cada piedra tiene su forma, armada
  con su escala desde una malla auxiliar que se tira después
- **Cuatro paredes invisibles** a 10 m del borde del mundo, detrás de las montañas: sin ellas podía trepar y salirse
- **La pendiente que sube llega a 40°.** Las colinas no pasan de 30°; las montañas del borde llegan a 46°, y con un límite de
  45° trepaba despacio y daba tirones. Resbalar en una ladera demasiado empinada cuenta como suelo para la animación (se ve
  quieta o andando, no la pose del salto), y como aire para la física (la gravedad la baja)
- **Valores**: 2 m/s andando, 5,5 m/s corriendo, salto de 0,9 m con una gravedad de 18 m/s² (más fuerte que la real, para que el
  salto no parezca a cámara lenta), cápsula de 1,7 × 0,35 m y modelo escalado a 1,75 m. Las animaciones son `Idle`, `Walking_A`, `Running_A` y
  `Jump_Start`/`Jump_Idle`/`Jump_Land`; las otras 70 se tiran al cargar. Andar y correr van al ritmo de su velocidad, para que
  en el río los pies no resbalen
- **La animación sigue la velocidad que lleva de verdad**, no la que pide: pegada a una roca se queda quieta en vez de andar en
  el sitio
- **Al saltar, el suelo no cuenta durante 0,15 s**: en el primer fotograma la cápsula aún lo roza y la velocidad sobre el suelo
  le quitaba el impulso (no despegaba)
- **La cámara mira justo por encima de la cabeza (1,85 m) y no atraviesa nada**: un rayo de la física desde ese punto hasta
  donde querría estar; si algo se mete en medio (una ladera, una aguja, una piedra), salta delante y después vuelve despacio.
  Además nunca baja del suelo (`heightAt`). Las flechas ya no giran la cámara: mueven a la pícara
- **El material del modelo pasa de PBR a estándar** con su misma textura: sin mapa de entorno (el valle no tiene), el PBR se
  veía oscuro. Proyecta y recibe sombras y se refleja en el agua
- **Las teclas se leen en el lienzo**, por `KeyboardEvent.code` (WASD en su sitio con cualquier distribución), sin desplazar la
  página; al perder el foco se sueltan todas
- **El modelo va en `assets/` sin modificar**, con `Rogue_Hooded.LICENSE.txt` (origen, SHA-256 y la licencia CC0 del pack)

## La primera persona (entrega 3 del valle, 2026-12-25)

Plan aprobado por el usuario, con cuatro decisiones, una cada vez:

- **Se cambia con la tecla V y con un botón "Primera persona"** sobre la esquina del lienzo, un interruptor accesible
  (`aria-pressed`, 44 px de alto para el dedo) que servirá igual en el táctil (entrega 4). Descartados solo la tecla (no se
  descubre y E4 tendría que añadir el botón igual) y la rueda (acercar del todo para entrar: no se descubre, cuesta en un
  trackpad y no sirve en el móvil). Tras pulsar el botón, el foco vuelve al lienzo
- **Se mira arrastrando, como en tercera persona.** Descartado capturar el ratón solo en primera persona: dos formas de mirar
  según la vista, el aviso del navegador y Esc
- **El cuerpo es invisible para la cámara, pero conserva su sombra.** Va en su propia capa (`PLAYER_LAYER`, un bit que no usa
  ninguna otra malla) y en primera persona la cámara la deja fuera. La sombra y el reflejo del agua usan su propia lista de
  mallas, que Babylon no filtra por la capa de la cámara: la sombra se comprobó en el navegador; el reflejo, por el código.
  Descartados ocultar el modelo entero (se siente como una cámara flotando) y verse los pies y las manos (con la cabeza grande
  y los brazos cortos del modelo, la cámara choca con los hombros y la capa)
- **Sin balanceo de la cabeza**: menos mareo, sobre todo en el móvil. Descartados un balanceo suave y uno con casilla para
  quitarlo

Lo que se eligió al escribirlo:

- **Una sola cámara para las dos vistas**: la misma de E2, que en primera persona se coloca en los ojos (1,6 m) apuntando a un
  punto que la deja justo ahí (`firstPersonTarget`). El postproceso, los rayos de luz, el pasto y los pinos cercanos,
  enganchados a esa cámara, no se enteran del cambio. Descartada una segunda cámara (habría que enganchar todo dos veces)
- **En primera persona la vista va del suelo al cielo** (beta 0,3 a 2,8) y la rueda no hace nada; la pícara mira siempre hacia
  donde mira la cámara, así que A y D la llevan de lado. Al entrar, la vista sube hasta unos 7° bajo el horizonte si miraba más
  abajo: heredar la inclinación de la tercera persona (que la mira desde arriba) la dejaba clavada en el suelo. Al volver a
  tercera persona, la cámara recupera su distancia; si se miraba al cielo, queda en su inclinación más baja
- **Empieza en tercera persona, no recuerda la vista entre visitas y el cambio es instantáneo**
- **La tecla V la atiende `view-toggle.js`**, que también enciende y apaga el botón; la pícara no la ve como suya

## El táctil (entrega 4 del valle, 2026-12-25)

El joystick propio a la izquierda y arrastrar a la derecha para mirar ya estaban decididos (ver "El valle de cristales").
Plan aprobado por el usuario, con cinco decisiones, una cada vez:

- **Los controles táctiles salen solo en móviles**, según lo que Babylon detecta como móvil (`hostInformation.isMobile`, el
  mismo dato que baja la calidad). Precio aceptado: en una tableta en modo escritorio o en un portátil táctil no salen.
  Descartados mostrarlos al primer toque (o con `pointer: coarse`) y siempre
- **El joystick aparece donde baja el pulgar**, en la mitad izquierda; en reposo, un círculo tenue abajo a la izquierda indica
  dónde va. Descartado fijo en una esquina (si el pulgar cae fuera del centro arranca de golpe)
- **Se corre empujando a fondo** (desde el 90 % del empuje); con menos anda, más despacio cuanto menos (a velocidad normal
  desde el 60 %). En el río sigue sin correr. Descartado un botón de correr (ocupa otro dedo)
- **Se salta con un botón redondo de 64 px abajo a la derecha**, que salta al bajar el dedo (el clic llega tarde); con un
  teclado o un lector de pantalla, con el clic. Descartado el doble toque (no se descubre y se confunde con arrastrar)
- **Botón "Pantalla completa" en todos los dispositivos**, junto al de primera persona: pone a pantalla completa el escenario
  entero (lienzo, botones y joystick) y el motor ajusta su resolución al entrar y al salir. Donde el navegador no lo permite
  (el iPhone, para algo que no sea un vídeo) no aparece. Descartados solo en móviles y no ponerlo

Lo que se eligió al escribirlo, a la vista del navegador:

- **El joystick es una capa de HTML sobre la mitad izquierda** (`touch-controls.js`), no el `VirtualJoystick` de Babylon (otro
  lienzo a pantalla completa encima de todo). Los dedos que caen en ella no llegan a Babylon: no giran la cámara, y un dedo en el
  joystick y otro mirando no se toman por un pellizco. La mitad derecha sigue siendo de la cámara: arrastrar mira y el pellizco
  acerca o aleja en tercera persona. Sin `setPointerCapture`: con el dedo el navegador ya entrega el resto del toque al
  elemento donde empezó (y con toques simulados lanzaba un error)
- **Las cuentas del joystick son puras** (`touch-stick.js`): 56 px de recorrido para empujar a fondo y una zona muerta del 15 %
  que se descuenta, para que el empuje crezca desde 0. `player-input.js` acepta el empuje con su intensidad; si hay teclas
  pulsadas, mandan ellas
- **Con el dedo la cámara es más sensible** (80 px por radián frente a 1500 con el ratón): Babylon gira unas cinco veces menos
  con el dedo que con el ratón por el mismo gesto, y con 150 recorrer media pantalla giraba 46°; con 80, unos 86°
- **Los botones y el de saltar van por encima de la zona del joystick** (`z-index`): en el móvil los dos botones de arriba caen
  en parte sobre ella, y la zona, posicionada, se los tragaba
