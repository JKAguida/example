import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { fetchAPI, me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { uuidv7 } from "../../shared/uuidv7.js";

/*
 * Entrenar una rutina. Dos relojes:
 *   - el descanso (grande): corre siempre; "Reiniciar" o marcar una serie lo ponen a cero. No se guarda;
 *   - la duración de la rutina: de "Iniciar rutina" a "Terminar rutina". Es lo que se guarda.
 * Los relojes se calculan con Date.now() menos la hora de inicio, no sumando segundos: el navegador frena los
 * temporizadores de una pestaña en segundo plano o con el móvil bloqueado, y así no se pierde tiempo.
 *
 * La sesión en curso (inicio, fin pendiente de guardar, descanso, series marcadas con sus repeticiones y su peso) se guarda en
 * localStorage, una clave por rutina: una recarga o salir de la app no la pierde. Se borra al guardarla o al
 * descartarla. Las fechas las mide el navegador y se mandan, con las series marcadas, en un solo POST al terminar
 * (puede no haber red en el gimnasio).
 *
 * Al pulsar "Iniciar rutina" la sesión recibe un id (UUIDv7) generado aquí, sin red: es el de la sesión guardada al
 * terminar, así que "Guardar de nuevo" tras perder la respuesta no la duplica (el servidor devuelve la que ya tenía).
 *
 * Mientras dura, la sesión también se guarda en la cuenta (POST /training/workouts/in-progress/save), para seguirla en
 * otro dispositivo: cada cambio de las series espera un momento por si llegan más y se sube. Cada subida parte de la
 * versión que dio el servidor la última vez; si otro dispositivo la cambió, el servidor responde 409 y aquí se carga lo
 * de la cuenta (manda la cuenta). El descanso no se sube: es de cada dispositivo. Con unas repeticiones o un peso en
 * rojo no se sube nada. Al abrir la página y al volver a la pestaña se mira la cuenta (reconcile()).
 */

const STORAGE_PREFIX = 'workoutJKApp:';
const TICK_MS = 250;
const HISTORY_SIZE = 5;
const LONG_TOAST_MS = 6000;
/** Cuánto espera un cambio antes de subirse, por si llegan más (escribir unas repeticiones son varias pulsaciones). */
const SYNC_DELAY_MS = 1500;
/** Cuánto espera otro intento tras fallar la red o el servidor. */
const SYNC_RETRY_MS = 30_000;
const SYNC_TEXTS = {
    saving: 'Guardando en tu cuenta…',
    saved: 'Guardada en tu cuenta: puedes seguirla en otro dispositivo.',
    offline: 'Sin conexión: se guardará en tu cuenta cuando vuelva.',
    invalid: 'Sin sincronizar: corrige lo marcado en rojo.',
    blocked: 'Sin sincronizar: tienes otra sesión en curso.',
    error: 'Sin sincronizar: el servidor no aceptó la sesión.',
};
const SIDE_FROM_REQUEST = { left: 'L', right: 'R' };
const REPS_MIN = 1;
const REPS_MAX = 100;
const WEIGHT_MAX = 1000;
const SIDE_REQUEST = { L: 'left', R: 'right' };
/** La regla del servidor para el id de una sesión (UUIDv7::fromString). */
const WORKOUT_ID = /^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

const notFoundMsg = window.document.getElementById('not-found-msg');
const workoutBox = window.document.getElementById('workout');
const restTime = window.document.getElementById('rest-time');
const restResetBtn = window.document.getElementById('rest-reset-btn');
const sessionTime = window.document.getElementById('session-time');
const sessionBtn = window.document.getElementById('session-btn');
const discardBtn = window.document.getElementById('discard-btn');
const routineName = window.document.getElementById('routine-name');
const entryList = window.document.getElementById('entry-list');
const historyList = window.document.getElementById('history-list');
const historyEmpty = window.document.getElementById('history-empty');
const syncStatus = window.document.getElementById('sync-status');
const otherSession = window.document.getElementById('other-session');
const otherSessionText = window.document.getElementById('other-session-text');
const otherSessionLink = window.document.getElementById('other-session-link');
const otherSessionDiscard = window.document.getElementById('other-session-discard');

/** La rutina que se entrena, tal como la devuelve GET /training/routines. */
let routine = null;
/**
 * id: el UUIDv7 de la sesión desde que se pulsa "Iniciar rutina", o null (sin empezar); startedAt: ms o null (sin empezar); endedAt: ms o null (si lo hay, está terminada y falta guardarla);
 * restStartedAt: ms desde el que cuenta el descanso, o null (parado hasta que se pulsa su botón o se marca una
 * serie); done: casillas marcadas, "entrada-serie" ("0-2") o, en un ejercicio unilateral, "entrada-serie-lado"
 * ("0-2-L", "0-2-R"); reps y weights: las repeticiones y el peso en kg escritos en cada casilla marcada, como texto
 * tal cual se escribió ({ "0-2": "10" }), para no perder en una recarga lo que todavía no vale. Una casilla sin
 * repeticiones o sin peso no está en el suyo. version: la que dio el servidor en la última subida, o null (nunca se
 * subió); dirty: hay cambios de las series que todavía no se subieron.
 */
let session = null;
let wakeLock = null;
/** La subida programada (setTimeout) y la que está en camino (una promesa), para no lanzar dos a la vez. */
let syncTimer = null;
let syncing = null;
/** Cuántos cambios se han hecho: si cambia mientras sube, al volver queda algo pendiente. */
let changes = 0;
/** Por qué falló la última subida ('offline' o 'error'), o null. */
let syncError = null;
/** La sesión en curso de otra rutina que hay en la cuenta: mientras exista, esta no se puede subir. */
let blockedBy = null;
/** Las series pintadas, en el orden de la pantalla, con lo que se repinta de cada una (renderSetRows()). */
let setRows = [];
/** Lo que hiciste en cada serie la vez anterior ({ reps, weightKg } por clave de casilla), para los grises. */
let previousSets = new Map();

init();

async function init() {
    const state = await me();
    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (state.state === 'error') {
        toast(null, 'error', 'No se pudo comprobar tu sesión. Intenta de nuevo más tarde.');
        return;
    }
    if (state.state !== 'ok') return;

    // El id va tras "#": no llega al servidor del front. Un enlace a otra rutina en la misma pestaña recarga.
    const routineId = window.location.hash.slice(1);
    window.addEventListener('hashchange', () => window.location.reload());

    const response = await fetchAPI('/training/routines', null, 'GET');
    if (response.status !== 200) {
        toast(null, 'error', 'No se pudo cargar la rutina. Intenta de nuevo más tarde.');
        return;
    }
    const routines = Array.isArray(response.data?.data?.routines) ? response.data.data.routines : [];
    routine = routines.find(r => r?.id === routineId) ?? null;
    if (routine === null) {
        notFoundMsg.classList.remove('hidden');
        return;
    }

    session = readSession(routine.id);
    forgetMissingSets();
    workoutBox.classList.remove('hidden');
    routineName.textContent = routine.name;
    renderEntries();
    renderSession();
    renderClocks();
    setInterval(renderClocks, TICK_MS);

    restResetBtn.addEventListener('click', restartRest);
    sessionBtn.addEventListener('click', onSessionButton);
    discardBtn.addEventListener('click', discard);
    otherSessionDiscard.addEventListener('click', discardOther);
    window.document.addEventListener('visibilitychange', async () => {
        if (window.document.visibilityState !== 'visible') return;
        // El navegador suelta el bloqueo de pantalla al ocultar la pestaña: se pide otra vez al volver.
        if (isRunning()) keepScreenOn();
        // Mientras estaba oculta, otro dispositivo pudo seguirla.
        await refreshFromServer();
    });
    window.addEventListener('online', () => sync());
    if (isRunning()) keepScreenOn();
    renderSync();

    await refreshFromServer();
    await loadHistory();
}

// ---- Estado guardado ----

function emptySession() {
    return { id: null, startedAt: null, endedAt: null, restStartedAt: null, done: [], reps: {}, weights: {}, version: null, dirty: false };
}

/** Lee la sesión guardada; si no tiene la forma esperada (otra versión, editada a mano) se descarta. */
function readSession(routineId) {
    const key = STORAGE_PREFIX + routineId;
    try {
        const s = JSON.parse(window.localStorage.getItem(key) ?? 'null');
        const time = v => typeof v === 'number' && Number.isFinite(v);
        // Una sesión guardada antes de las repeticiones o del peso no los tiene: vale igual.
        const texts = v => v === undefined || (v !== null && typeof v === 'object' && !Array.isArray(v) && Object.values(v).every(r => typeof r === 'string'));
        const valid = s !== null && typeof s === 'object'
            && (s.startedAt === null || time(s.startedAt))
            && (s.endedAt === null || (time(s.endedAt) && s.startedAt !== null))
            && (s.restStartedAt === null || time(s.restStartedAt))
            && Array.isArray(s.done) && s.done.every(d => typeof d === 'string')
            && texts(s.reps) && texts(s.weights)
            // Una sesión guardada antes de subirse a la cuenta no los tiene.
            && (s.version === undefined || s.version === null || (Number.isInteger(s.version) && s.version >= 1))
            && (s.dirty === undefined || typeof s.dirty === 'boolean');
        if (valid) {
            const session = {
                id: null, startedAt: s.startedAt, endedAt: s.endedAt, restStartedAt: s.restStartedAt, done: s.done,
                reps: s.reps ?? {}, weights: s.weights ?? {}, version: null, dirty: false,
            };
            if (session.startedAt !== null) {
                // Una sesión empezada antes de que hubiera id (o con uno que no vale) recibe uno nuevo: nunca se subió.
                const keepsId = typeof s.id === 'string' && WORKOUT_ID.test(s.id);
                session.id = keepsId ? s.id : uuidv7();
                session.version = keepsId ? s.version ?? null : null;
                // Sin la marca (de antes de subirse a la cuenta), lo que hay se trata como pendiente de subir.
                session.dirty = keepsId ? s.dirty ?? true : true;
                if (session.id !== s.id) window.localStorage.setItem(key, JSON.stringify(session));
            }
            return session;
        }
    } catch {
        // JSON ilegible: igual que una sesión que no vale.
    }
    window.localStorage.removeItem(key);
    return emptySession();
}

/**
 * Quita de la sesión las marcas que ya no tienen casilla, con sus repeticiones y su peso: la rutina o el ejercicio cambiaron
 * desde que se marcaron (una serie menos, o un ejercicio que pasó a unilateral). Solo escribe si quitó alguna.
 */
function forgetMissingSets() {
    const keys = new Set(routineEntries().flatMap((entry, index) => setsOf(entry).map(({ s, side }) => setKey(index, s, side))));
    const kept = session.done.filter(key => keys.has(key));
    const keep = texts => Object.fromEntries(Object.entries(texts).filter(([key]) => kept.includes(key)));
    const reps = keep(session.reps);
    const weights = keep(session.weights);
    if (kept.length === session.done.length && Object.keys(reps).length === Object.keys(session.reps).length
        && Object.keys(weights).length === Object.keys(session.weights).length) return;
    session.done = kept;
    session.reps = reps;
    session.weights = weights;
    markChanged();
}

function saveSession() {
    window.localStorage.setItem(STORAGE_PREFIX + routine.id, JSON.stringify(session));
}

/** Un cambio de las series o del inicio: se guarda aquí y se programa la subida a la cuenta. El descanso no pasa por aquí. */
function markChanged() {
    session.dirty = true;
    changes++;
    saveSession();
    scheduleSync(SYNC_DELAY_MS);
    renderSync();
}

function clearSession() {
    window.localStorage.removeItem(STORAGE_PREFIX + routine.id);
    session = emptySession();
    syncError = null;
    letScreenSleep();
    renderEntries();
    renderSession();
    renderClocks();
    renderSync();
}

function isRunning() {
    return session.startedAt !== null && session.endedAt === null;
}

// ---- Relojes ----

/** 75 s → "1:15"; 3725 s → "1:02:05". */
function formatDuration(ms) {
    const total = Math.max(0, Math.floor(ms / 1000));
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = String(total % 60).padStart(2, '0');
    return h > 0 ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
}

function renderClocks() {
    const now = Date.now();
    // Parado (null) se queda en 0:00; el botón dice qué va a hacer.
    restTime.textContent = formatDuration(session.restStartedAt === null ? 0 : now - session.restStartedAt);
    restResetBtn.textContent = session.restStartedAt === null ? 'Iniciar' : 'Reiniciar';
    if (session.startedAt === null) sessionTime.textContent = 'Sin empezar';
    else sessionTime.textContent = formatDuration((session.endedAt ?? now) - session.startedAt);
}

function restartRest() {
    session.restStartedAt = Date.now();
    saveSession();
    renderClocks();
}

// ---- Iniciar, terminar, guardar y descartar ----

function renderSession() {
    if (session.startedAt === null) sessionBtn.textContent = 'Iniciar rutina';
    else if (session.endedAt === null) sessionBtn.textContent = 'Terminar rutina';
    else sessionBtn.textContent = 'Guardar de nuevo';
    const somethingToDiscard = session.startedAt !== null || session.done.length > 0;
    discardBtn.classList.toggle('hidden', !somethingToDiscard);
}

async function onSessionButton() {
    if (session.startedAt === null) {
        session.startedAt = Date.now();
        session.id = uuidv7(session.startedAt);
        markChanged();
        renderSession();
        renderClocks();
        keepScreenOn();
        return;
    }
    // Antes de preguntar: con unas repeticiones o un peso que no valen, la sesión sigue en marcha para corregirlos.
    if (session.done.some(key => parseReps(session.reps[key]) === undefined)) {
        toast(LONG_TOAST_MS, 'warning', `Revisa las repeticiones marcadas en rojo: van de ${REPS_MIN} a ${REPS_MAX}, sin decimales, o déjalas vacías.`);
        return;
    }
    if (session.done.some(key => parseWeight(session.weights[key]) === undefined)) {
        toast(LONG_TOAST_MS, 'warning', `Revisa los pesos marcados en rojo: más de 0 y hasta ${WEIGHT_MAX} kg, con 2 decimales como mucho, o déjalos vacíos.`);
        return;
    }
    if (session.endedAt === null) {
        if (!window.confirm('¿Terminar la rutina y guardar cuánto duró?')) return;
        // El fin se fija ahora: si guardar falla, reintentar manda la misma sesión, no una más larga.
        session.endedAt = Date.now();
        saveSession();
        renderSession();
        renderClocks();
        renderSync();
        letScreenSleep();
    }
    await saveWorkout();
}

async function saveWorkout() {
    sessionBtn.disabled = true;
    try {
        // Lo pendiente de subir va en este mismo POST: no hace falta esperar a subirlo, pero sí a la subida que ya va en
        // camino, que cambia la versión.
        cancelScheduledSync();
        await syncing;
        const response = await fetchAPI('/training/workouts/create', {
            id: session.id,
            routineId: routine.id,
            startedAt: new Date(session.startedAt).toISOString(),
            endedAt: new Date(session.endedAt).toISOString(),
            version: session.version,
            completedSets: completedSets(),
        }, 'POST');

        if (response.status === 201) {
            const seconds = response.data?.data?.workout?.durationSeconds;
            toast(LONG_TOAST_MS, 'success', typeof seconds === 'number'
                ? `Rutina terminada en ${formatDuration(seconds * 1000)}. ¡Bien hecho!`
                : 'Rutina terminada y guardada.');
            clearSession();
            await loadHistory();
            return;
        }
        // Lo que no se guardó se queda en este dispositivo: se puede reintentar o descartar.
        const code = response.data?.code;
        if (code === 'WORKOUT_CONFLICT') {
            // Otro dispositivo la siguió (o la descartó) después de la última subida: manda la cuenta.
            await refreshFromServer({ finishing: true });
        } else if (response.status === null) {
            toast(LONG_TOAST_MS, 'error', 'No se pudo conectar con el servidor. La sesión sigue en este dispositivo: pulsa "Guardar de nuevo".');
        } else if (code === 'INVALID_INPUT') {
            toast(LONG_TOAST_MS, 'error', 'El servidor no aceptó la sesión: la rutina cambió mientras entrenabas, dura más de 6 horas o la hora de este dispositivo no es correcta. Puedes descartarla.');
        } else if (code === 'NOT_FOUND') {
            toast(LONG_TOAST_MS, 'warning', 'Esta rutina ya no existe, así que la sesión no se puede guardar. Puedes descartarla.');
        } else {
            toast(LONG_TOAST_MS, 'error', 'No se pudo guardar la sesión. Pulsa "Guardar de nuevo" para reintentarlo.');
        }
    } finally {
        sessionBtn.disabled = false;
    }
}

/**
 * Las casillas marcadas como las pide el servidor, en el orden de la rutina: entrada y serie desde 0, el lado
 * ("left", "right" o null), el ejercicio que hay en esa entrada (el servidor comprueba que la rutina no cambió), las
 * repeticiones y el peso en kg (null si no se escribieron).
 */
function completedSets() {
    return routineEntries().flatMap((entry, index) => setsOf(entry)
        .filter(({ s, side }) => session.done.includes(setKey(index, s, side)))
        .map(({ s, side }) => ({
            entry: index,
            set: s,
            side: side === null ? null : SIDE_REQUEST[side],
            exerciseId: entry.exercise?.id ?? '',
            reps: parseReps(session.reps[setKey(index, s, side)]) ?? null,
            weightKg: parseWeight(session.weights[setKey(index, s, side)]) ?? null,
        })));
}

/** Lo escrito en unas repeticiones: un entero de 1 a 100, null si está vacío y undefined si no vale. */
function parseReps(text) {
    if (text === undefined || text === '') return null;
    if (!/^\d{1,3}$/.test(text)) return undefined;
    const reps = Number(text);
    return reps >= REPS_MIN && reps <= REPS_MAX ? reps : undefined;
}

/**
 * Lo escrito en un peso: kilos, más de 0 y hasta 1000 con 2 decimales como mucho; null si está vacío y undefined si no
 * vale. Un campo type="number" entrega el decimal con punto, también si el teclado lo escribe con coma.
 */
function parseWeight(text) {
    if (text === undefined || text === '') return null;
    // La forma; la magnitud la mira el rango de abajo.
    if (!/^\d+(\.\d{1,2})?$/.test(text)) return undefined;
    const kg = Number(text);
    return kg > 0 && kg <= WEIGHT_MAX ? kg : undefined;
}

/** "22,5": los kilos como se escriben en español. */
function formatKg(kg) {
    return String(kg).replace('.', ',');
}

async function discard() {
    if (!window.confirm('¿Descartar esta sesión? No se guardará y se desmarcan las series.')) return;
    if (session.id !== null) {
        cancelScheduledSync();
        await syncing;
        const response = await fetchAPI('/training/workouts/in-progress/discard', { id: session.id }, 'POST');
        // Una que nunca se subió casi seguro no está en la cuenta: sin red se descarta igual. Una subida no, porque
        // volvería a aparecer al abrir la página.
        if (response.status !== 200 && !(response.status === null && session.version === null)) {
            toast(LONG_TOAST_MS, 'error', 'No se pudo descartar la sesión en tu cuenta. Inténtalo de nuevo con conexión.');
            if (session.dirty) scheduleSync(SYNC_DELAY_MS);
            return;
        }
    }
    clearSession();
}

// ---- La sesión en curso en la cuenta ----

function scheduleSync(ms) {
    cancelScheduledSync();
    syncTimer = setTimeout(() => {
        syncTimer = null;
        sync();
    }, ms);
}

function cancelScheduledSync() {
    if (syncTimer !== null) clearTimeout(syncTimer);
    syncTimer = null;
}

function hasInvalidSets() {
    return session.done.some(key => parseReps(session.reps[key]) === undefined || parseWeight(session.weights[key]) === undefined);
}

/** Sube la sesión si está en marcha, tiene cambios y se puede. Nunca dos a la vez: la que llega mientras otra sube la reprograma esta al volver. */
async function sync() {
    if (syncing !== null || !isRunning() || !session.dirty || blockedBy !== null || hasInvalidSets()) {
        renderSync();
        return;
    }
    cancelScheduledSync();
    const sentChanges = changes;
    const sentId = session.id;
    let response;
    syncing = fetchAPI('/training/workouts/in-progress/save', {
        id: session.id,
        routineId: routine.id,
        startedAt: new Date(session.startedAt).toISOString(),
        version: session.version,
        completedSets: completedSets(),
    }, 'POST');
    try {
        response = await syncing;
    } finally {
        syncing = null;
    }
    // Mientras subía, se descartó o se cargó otra: la respuesta ya no es de esta sesión.
    if (session.id !== sentId) return;

    const code = response.data?.code;
    const version = response.data?.data?.inProgress?.version;
    if (response.status === 200 && Number.isInteger(version)) {
        // También si se pulsó "Terminar" mientras subía: terminar espera a esta respuesta y manda esta versión.
        session.version = version;
        syncError = null;
        if (changes === sentChanges) session.dirty = false;
        else scheduleSync(SYNC_DELAY_MS);
        saveSession();
        renderSync();
        return;
    }
    // Terminada mientras subía: lo que pase lo decide el POST de terminar.
    if (!isRunning()) return;
    if (code === 'WORKOUT_CONFLICT') {
        await refreshFromServer();
        return;
    } else if (code === 'WORKOUT_FINISHED') {
        clearSession();
        toast(LONG_TOAST_MS, 'warning', 'Esta sesión ya se terminó en otro dispositivo.');
        await loadHistory();
        return;
    } else {
        // Sin red o el servidor falló: se reintenta. Un 4xx no cambiará solo: se espera al siguiente cambio.
        syncError = response.status === null ? 'offline' : 'error';
        if (response.status === null || response.status >= 500) scheduleSync(SYNC_RETRY_MS);
    }
    renderSync();
}

function renderSync() {
    let state = null;
    if (isRunning()) {
        if (hasInvalidSets()) state = 'invalid';
        else if (blockedBy !== null) state = 'blocked';
        else if (session.dirty && syncError !== null) state = syncError;
        else state = session.dirty ? 'saving' : 'saved';
    }
    syncStatus.textContent = state === null ? '' : SYNC_TEXTS[state];
    syncStatus.classList.toggle('hidden', state === null);
    syncStatus.classList.toggle('workout__sync--warning', state !== null && state !== 'saving' && state !== 'saved');
}

/** Pide la sesión en curso de la cuenta y la compara con la de aquí. Si no responde, se queda lo de aquí. */
async function refreshFromServer({ finishing = false } = {}) {
    const response = await fetchAPI('/training/workouts/in-progress', null, 'GET');
    if (response.status !== 200) {
        if (response.status === null && isRunning() && session.dirty) {
            syncError = 'offline';
            scheduleSync(SYNC_RETRY_MS);
            renderSync();
        }
        return;
    }
    const saved = response.data?.data?.inProgress;
    if (saved === null || saved === undefined) await reconcile(null, finishing);
    else if (isInProgress(saved)) await reconcile(saved, finishing);
}

/** La forma que se espera de la sesión en curso que manda el servidor; si no la tiene, no se toca nada. */
function isInProgress(s) {
    return typeof s === 'object' && typeof s.id === 'string' && WORKOUT_ID.test(s.id) && typeof s.routineId === 'string'
        && typeof s.routineName === 'string' && !Number.isNaN(Date.parse(s.startedAt)) && Number.isInteger(s.version)
        && Array.isArray(s.completedSets) && s.completedSets.every(c => c !== null && typeof c === 'object');
}

/**
 * Decide entre la sesión de aquí y la de la cuenta (`saved`, o null si no hay). Manda la cuenta: lo que aquí ya se había
 * subido y allí ya no está se terminó o se descartó en otro dispositivo; una más nueva de esta rutina se carga. Lo que
 * nunca se subió se sube. Una terminada aquí y pendiente de guardar no se toca, salvo al terminar (`finishing`).
 */
async function reconcile(saved, finishing) {
    const wasUploaded = session.startedAt !== null && session.version !== null && (session.endedAt === null || finishing);
    showOther(saved !== null && saved.routineId !== routine.id ? saved : null);

    if (saved === null || saved.routineId !== routine.id) {
        if (wasUploaded) {
            clearSession();
            toast(LONG_TOAST_MS, 'warning', 'Esta sesión se terminó o se descartó en otro dispositivo.');
            await loadHistory();
        } else if (isRunning() && session.dirty) {
            scheduleSync(SYNC_DELAY_MS);
        }
        renderSync();
        return;
    }
    if (session.endedAt !== null && !finishing) return;
    if (session.id === saved.id && session.version === saved.version) {
        if (session.dirty) scheduleSync(SYNC_DELAY_MS);
        renderSync();
        return;
    }
    const hadSession = session.startedAt !== null;
    adopt(saved);
    if (finishing) toast(LONG_TOAST_MS, 'warning', 'La sesión cambió en otro dispositivo: se cargó lo guardado en tu cuenta. Revísala y vuelve a terminarla.');
    else if (hadSession) toast(LONG_TOAST_MS, 'warning', 'La sesión cambió en otro dispositivo: se cargó lo guardado en tu cuenta.');
    else toast(LONG_TOAST_MS, 'success', 'Retomas la sesión que empezaste en otro dispositivo.');
}

/** Se queda con la sesión de la cuenta: id, inicio, versión y series. El descanso sigue siendo el de aquí. */
function adopt(saved) {
    const done = [];
    const reps = {};
    const weights = {};
    for (const set of saved.completedSets) {
        const side = set.side === null ? null : SIDE_FROM_REQUEST[set.side];
        if (side === undefined || !Number.isInteger(set.entry) || !Number.isInteger(set.set)) continue;
        const key = setKey(set.entry, set.set, side);
        done.push(key);
        if (typeof set.reps === 'number') reps[key] = String(set.reps);
        if (typeof set.weightKg === 'number') weights[key] = String(set.weightKg);
    }
    session = {
        id: saved.id, startedAt: Date.parse(saved.startedAt), endedAt: null, restStartedAt: session.restStartedAt,
        done, reps, weights, version: saved.version, dirty: false,
    };
    syncError = null;
    cancelScheduledSync();
    saveSession();
    // Si la rutina cambió desde que se marcaron, las que ya no tienen casilla se quitan (y eso se sube).
    forgetMissingSets();
    renderEntries();
    renderSession();
    renderClocks();
    renderSync();
    keepScreenOn();
}

/** El aviso de la sesión en curso de otra rutina, con un enlace a ella; null lo oculta. */
function showOther(saved) {
    blockedBy = saved;
    otherSession.classList.toggle('hidden', saved === null);
    if (saved === null) return;
    const started = new Date(saved.startedAt);
    const when = new Intl.DateTimeFormat('es', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(started);
    otherSessionText.textContent = `Tienes una sesión en curso de «${saved.routineName}», empezada el ${when}. Termínala o descártala para guardar esta en tu cuenta.`;
    otherSessionLink.href = `workout.html#${encodeURIComponent(saved.routineId)}`;
}

async function discardOther() {
    const other = blockedBy;
    if (other === null || !window.confirm(`¿Descartar la sesión en curso de «${other.routineName}»? No se guardará.`)) return;
    const response = await fetchAPI('/training/workouts/in-progress/discard', { id: other.id }, 'POST');
    if (response.status !== 200) {
        toast(LONG_TOAST_MS, 'error', 'No se pudo descartar esa sesión. Inténtalo de nuevo con conexión.');
        return;
    }
    showOther(null);
    renderSync();
    await sync();
}

// ---- Pantalla encendida (Screen Wake Lock API) ----

/** Mientras se entrena, que el móvil no apague la pantalla. Si el navegador no lo permite, no pasa nada. */
async function keepScreenOn() {
    if (wakeLock !== null || !globalThis.navigator?.wakeLock) return;
    try {
        wakeLock = await navigator.wakeLock.request('screen');
        wakeLock.addEventListener?.('release', () => { wakeLock = null; });
    } catch {
        wakeLock = null;
    }
}

function letScreenSleep() {
    const lock = wakeLock;
    wakeLock = null;
    lock?.release?.()?.catch?.(() => {});
}

// ---- La rutina y sus series ----

function routineEntries() {
    return Array.isArray(routine.entries) ? routine.entries : [];
}

function renderEntries() {
    setRows = [];
    entryList.replaceChildren(...routineEntries().map(entryCard));
    renderSetRows();
}

/**
 * Las casillas de una entrada, en orden. En un ejercicio unilateral las series de la rutina son por lado: cada
 * serie tiene dos casillas, primero la izquierda y después la derecha.
 * @returns {{ s: number, side: 'L' | 'R' | null }[]}
 */
function setsOf(entry) {
    const count = Number.isInteger(entry.sets) && entry.sets > 0 ? entry.sets : 0;
    const sides = entry.exercise?.unilateral === true ? ['L', 'R'] : [null];
    const out = [];
    for (let s = 0; s < count; s++) for (const side of sides) out.push({ s, side });
    return out;
}

function setKey(index, s, side) {
    return side === null ? `${index}-${s}` : `${index}-${s}-${side}`;
}

function entryCard(entry, index) {
    const item = window.document.createElement('li');
    item.classList.add('exercise');

    const name = window.document.createElement('h2');
    name.classList.add('exercise__name');
    name.textContent = entry.exercise?.name ?? '—';

    const detail = window.document.createElement('p');
    detail.classList.add('workout__detail');
    const reps = entry.repsMin === entry.repsMax ? `${entry.repsMin}` : `${entry.repsMin}-${entry.repsMax}`;
    const weight = typeof entry.weightKg === 'number' ? `${formatKg(entry.weightKg)} kg` : 'peso corporal';
    const sides = entry.exercise?.unilateral === true ? ' por lado' : '';
    detail.textContent = `${entry.sets} × ${reps} repeticiones${sides} · ${weight}`;
    item.append(name, detail);

    // Como en "Mis ejercicios": solo https, en otra pestaña y sin darle acceso a esta.
    const url = entry.exercise?.videoUrl;
    if (typeof url === 'string' && url.startsWith('https://')) {
        const link = window.document.createElement('a');
        link.classList.add('exercise__link');
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.textContent = 'Ver ejecución';
        item.append(link);
    }

    // En un unilateral, primero todas las series del lado izquierdo y después las del derecho, cada lado con su
    // subtítulo. Solo cambia el orden en pantalla: setsOf() (y con él lo que se guarda y se manda) sigue igual.
    const groups = entry.exercise?.unilateral === true ? [['L', 'Izquierda'], ['R', 'Derecha']] : [[null, null]];
    for (const [side, title] of groups) {
        if (title !== null) {
            const heading = window.document.createElement('h3');
            heading.classList.add('workout__side');
            heading.textContent = title;
            item.append(heading);
        }
        const sets = window.document.createElement('div');
        sets.classList.add('workout__sets');
        for (const set of setsOf(entry).filter(set => set.side === side)) sets.append(setRow(entry, index, set.s, set.side));
        item.append(sets);
    }
    return item;
}

const SIDE_NAMES = { L: ['izquierda', 'izquierdo'], R: ['derecha', 'derecho'] };

/**
 * Una serie: su número (un punto si es la que toca), el peso, las repeticiones y la casilla de hecha. Las unidades van
 * dentro de cada campo ("kg", "×"). Lo que depende de las demás series (los grises y el punto) lo pinta
 * renderSetRows().
 */
function setRow(entry, index, s, side) {
    const key = setKey(index, s, side);
    const row = window.document.createElement('div');
    row.classList.add('workout__set');

    // El número es solo visual: la casilla ya dice qué serie es.
    const number = window.document.createElement('span');
    number.classList.add('workout__set-num');
    number.setAttribute('aria-hidden', 'true');
    number.textContent = String(s + 1);

    const sideLabel = side === null ? '' : `, lado ${SIDE_NAMES[side][1]},`;
    const exerciseName = entry.exercise?.name ?? 'este ejercicio';

    // Opcionales, y solo en una serie marcada: desmarcarla los borra.
    const weight = numberInput('workout__weight', { inputMode: 'decimal', min: '0.01', max: String(WEIGHT_MAX), step: '0.01' },
        `Peso en kg de la serie ${s + 1}${sideLabel} de ${exerciseName}`, session.weights[key]);
    const reps = numberInput('workout__reps', { inputMode: 'numeric', min: String(REPS_MIN), max: String(REPS_MAX), step: '1' },
        `Repeticiones de la serie ${s + 1}${sideLabel} de ${exerciseName}`, session.reps[key]);

    const check = window.document.createElement('label');
    check.classList.add('workout__set-check');
    const box = window.document.createElement('input');
    box.type = 'checkbox';
    box.checked = session.done.includes(key);
    box.setAttribute('aria-label', `Serie ${s + 1}${sideLabel} de ${exerciseName}`);
    check.append(box);

    row.append(number, unitField(weight, 'kg'), unitField(reps, '×'), check);
    setRows.push({
        index, key,
        render(current) {
            const marked = session.done.includes(key);
            row.classList.toggle('workout__set--done', marked);
            number.classList.toggle('workout__set-num--current', current);
            renderSetInput(weight, 'workout__weight', marked, parseWeight(weight.value) === undefined);
            renderSetInput(reps, 'workout__reps', marked, parseReps(reps.value) === undefined);
            // En una serie marcada, un campo vacío se guarda "sin anotar": un gris ahí parecería anotado.
            weight.placeholder = marked ? '' : suggestedWeight(entry, index, key);
            reps.placeholder = marked ? '' : suggestedReps(entry, key);
        },
    });

    box.addEventListener('change', () => {
        if (box.checked) {
            if (!session.done.includes(key)) {
                // Lo que se veía en gris pasa a ser lo anotado; un rango de repeticiones ("8-12") no es un dato y se
                // queda vacío. Se calcula antes de marcarla: "lo de hoy" es lo marcado antes que esta.
                weight.value = suggestedWeight(entry, index, key);
                if (weight.value !== '') session.weights[key] = weight.value;
                const suggested = suggestedReps(entry, key);
                reps.value = /^\d+$/.test(suggested) ? suggested : '';
                if (reps.value !== '') session.reps[key] = reps.value;
                session.done.push(key);
            }
            // Serie terminada: empieza a contar el descanso.
            session.restStartedAt = Date.now();
        } else {
            session.done = session.done.filter(d => d !== key);
            delete session.reps[key];
            delete session.weights[key];
            reps.value = '';
            weight.value = '';
        }
        renderSetRows();
        markChanged();
        renderSession();
        renderClocks();
    });
    for (const [input, texts] of [[reps, 'reps'], [weight, 'weights']]) {
        input.addEventListener('input', () => {
            if (input.value === '') delete session[texts][key];
            else session[texts][key] = input.value;
            // El peso escrito es "lo de hoy" para los grises de las series que quedan.
            renderSetRows();
            markChanged();
        });
    }
    return row;
}

/** Repinta las series: el punto va en la primera sin marcar de cada ejercicio, en el orden de la pantalla. */
function renderSetRows() {
    const withCurrent = new Set();
    for (const row of setRows) {
        const current = !withCurrent.has(row.index) && !session.done.includes(row.key);
        if (current) withCurrent.add(row.index);
        row.render(current);
    }
}

function numberInput(block, props, accessibleName, value) {
    const input = window.document.createElement('input');
    input.type = 'number';
    Object.assign(input, props);
    input.classList.add(block);
    input.setAttribute('aria-label', accessibleName);
    input.value = value ?? '';
    return input;
}

/** El campo dentro de su pastilla, con la unidad detrás. La unidad va oculta al lector, que lee el aria-label del campo. */
function unitField(input, unit) {
    const field = window.document.createElement('label');
    field.classList.add('workout__field');
    const text = window.document.createElement('span');
    text.classList.add('workout__unit');
    text.setAttribute('aria-hidden', 'true');
    text.textContent = unit;
    field.append(input, text);
    return field;
}

/**
 * El peso en gris de una serie, que pasa a ser el suyo al marcarla. Primero lo de hoy: el de la última serie que marcaste
 * de ese ejercicio (vacío si la dejaste sin peso), para que al subir el peso a mitad de ejercicio las siguientes salgan
 * con el nuevo. Si hoy no hay ninguna, el de esa serie la vez anterior, y si tampoco, el de la rutina.
 */
function suggestedWeight(entry, index, key) {
    const last = session.done.findLast(done => done.split('-')[0] === String(index));
    if (last !== undefined) return session.weights[last] ?? '';
    const before = previousSets.get(key)?.weightKg;
    if (typeof before === 'number') return String(before);
    return typeof entry.weightKg === 'number' ? String(entry.weightKg) : '';
}

/** Las repeticiones en gris: las de esa serie la vez anterior y, si no las hay, las de la rutina ("10" o "8-12"). */
function suggestedReps(entry, key) {
    const before = previousSets.get(key)?.reps;
    if (typeof before === 'number') return String(before);
    if (!Number.isInteger(entry.repsMin) || !Number.isInteger(entry.repsMax)) return '';
    return entry.repsMin === entry.repsMax ? String(entry.repsMin) : `${entry.repsMin}-${entry.repsMax}`;
}

/**
 * Las series de la vez anterior por clave de casilla, de la sesión terminada más reciente de esta rutina que las tenga.
 * Cada entrada de la rutina se empareja con la de esa sesión en la misma posición si es el mismo ejercicio y, si no,
 * con la primera de ese ejercicio: así sobrevive a reordenar la rutina.
 */
function previousSetsOf(workouts) {
    const last = workouts.find(w => Array.isArray(w?.entries) && w.entries.length > 0);
    const out = new Map();
    if (last === undefined) return out;
    routineEntries().forEach((entry, index) => {
        const id = entry.exercise?.id;
        if (typeof id !== 'string') return;
        const before = last.entries[index]?.exerciseId === id ? last.entries[index] : last.entries.find(e => e?.exerciseId === id);
        for (const set of doneSetsOf(before)) {
            if (!Number.isInteger(set?.set)) continue;
            const side = set.side === null || set.side === undefined ? null : SIDE_FROM_REQUEST[set.side];
            if (side === undefined) continue;
            out.set(setKey(index, set.set, side), { reps: set.reps, weightKg: set.weightKg });
        }
    });
    return out;
}

/** Activos solo en una serie marcada; en rojo (y anunciados como inválidos) si lo escrito no vale. */
function renderSetInput(input, block, marked, invalid) {
    input.disabled = !marked;
    input.classList.toggle(`${block}--invalid`, invalid);
    if (invalid) input.setAttribute('aria-invalid', 'true');
    else input.removeAttribute('aria-invalid');
}

// ---- Últimas sesiones ----

async function loadHistory() {
    const response = await fetchAPI('/training/workouts', null, 'GET');
    if (response.status !== 200) {
        historyList.replaceChildren();
        historyEmpty.textContent = 'No se pudieron cargar las últimas sesiones.';
        historyEmpty.classList.remove('hidden');
        return;
    }
    const all = Array.isArray(response.data?.data?.workouts) ? response.data.data.workouts : [];
    const mine = all.filter(w => w?.routineId === routine.id).slice(0, HISTORY_SIZE);
    previousSets = previousSetsOf(mine);
    renderSetRows();
    historyList.replaceChildren(...mine.map(historyLine));
    historyEmpty.textContent = 'Todavía no la has terminado ninguna vez.';
    historyEmpty.classList.toggle('hidden', mine.length > 0);
}

/**
 * "3 dic, 18:30 · 52:10 · 14/16 series" en la hora de este dispositivo, plegable con las repeticiones y el peso de cada
 * ejercicio. Las series se cuentan por casillas (un unilateral de 4 series son 8). Una sesión guardada antes de
 * guardar las series no tiene entradas: solo se pinta la línea.
 */
function historyLine(workout) {
    const line = window.document.createElement('li');
    const started = new Date(workout.startedAt);
    const when = Number.isNaN(started.getTime())
        ? '—'
        : new Intl.DateTimeFormat('es', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(started);
    const seconds = typeof workout.durationSeconds === 'number' ? workout.durationSeconds : 0;
    const text = `${when} · ${formatDuration(seconds * 1000)}`;
    const entries = Array.isArray(workout.entries) ? workout.entries : [];
    if (entries.length === 0) {
        line.textContent = text;
        return line;
    }

    const planned = entries.reduce((sum, e) => sum + (Number.isInteger(e?.sets) ? e.sets : 0) * (e?.unilateral === true ? 2 : 1), 0);
    const done = entries.reduce((sum, e) => sum + doneSetsOf(e).length, 0);
    const details = window.document.createElement('details');
    details.classList.add('workout__history-details');
    const summary = window.document.createElement('summary');
    summary.textContent = `${text} · ${done}/${planned} series`;
    const list = window.document.createElement('ul');
    list.classList.add('workout__history-entries');
    list.append(...entries.map(entry => {
        const item = window.document.createElement('li');
        item.textContent = `${entry?.exerciseName ?? '—'}: ${describeDoneSets(entry)}`;
        return item;
    }));
    details.append(summary, list);
    line.append(details);
    return line;
}

function doneSetsOf(entry) {
    return Array.isArray(entry?.completedSets) ? entry.completedSets : [];
}

/**
 * "10 × 60 kg, 9, —" o, en un unilateral, "izq 10 × 12,5 kg, — · der 9". — es una serie marcada sin repeticiones; sin
 * "× kg", una sin peso (peso corporal, sin anotar o guardada antes del peso por serie).
 */
function describeDoneSets(entry) {
    const sets = doneSetsOf(entry);
    if (sets.length === 0) return 'ninguna serie';
    const one = set => {
        const reps = typeof set?.reps === 'number' ? String(set.reps) : '—';
        return typeof set?.weightKg === 'number' ? `${reps} × ${formatKg(set.weightKg)} kg` : reps;
    };
    const reps = list => list.map(one).join(', ');
    if (entry.unilateral !== true) return reps(sets);
    return [['izq', 'left'], ['der', 'right']]
        .map(([name, side]) => [name, sets.filter(set => set?.side === side)])
        .filter(([, list]) => list.length > 0)
        .map(([name, list]) => `${name} ${reps(list)}`)
        .join(' · ');
}
