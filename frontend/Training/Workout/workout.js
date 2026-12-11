import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { fetchAPI, me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";

/*
 * Entrenar una rutina. Dos relojes:
 *   - el descanso (grande): corre siempre; "Reiniciar" o marcar una serie lo ponen a cero. No se guarda;
 *   - la duración de la rutina: de "Iniciar rutina" a "Terminar rutina". Es lo que se guarda.
 * Los relojes se calculan con Date.now() menos la hora de inicio, no sumando segundos: el navegador frena los
 * temporizadores de una pestaña en segundo plano o con el móvil bloqueado, y así no se pierde tiempo.
 *
 * La sesión en curso (inicio, fin pendiente de guardar, descanso y series marcadas) se guarda en localStorage,
 * una clave por rutina: una recarga o salir de la app no la pierde. Se borra al guardarla o al descartarla.
 * Las fechas las mide el navegador y se mandan en un solo POST al terminar (puede no haber red en el gimnasio).
 */

const STORAGE_PREFIX = 'workoutJKApp:';
const TICK_MS = 250;
const HISTORY_SIZE = 5;
const LONG_TOAST_MS = 6000;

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

/** La rutina que se entrena, tal como la devuelve GET /training/routines. */
let routine = null;
/**
 * startedAt: ms o null (sin empezar); endedAt: ms o null (si lo hay, está terminada y falta guardarla);
 * restStartedAt: ms desde el que cuenta el descanso, o null (parado hasta que se pulsa su botón o se marca una
 * serie); done: casillas marcadas, "entrada-serie" ("0-2") o, en un ejercicio unilateral, "entrada-serie-lado"
 * ("0-2-L", "0-2-R").
 */
let session = null;
let wakeLock = null;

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
    window.document.addEventListener('visibilitychange', () => {
        // El navegador suelta el bloqueo de pantalla al ocultar la pestaña: se pide otra vez al volver.
        if (window.document.visibilityState === 'visible' && isRunning()) keepScreenOn();
    });
    if (isRunning()) keepScreenOn();

    await loadHistory();
}

// ---- Estado guardado ----

function emptySession() {
    return { startedAt: null, endedAt: null, restStartedAt: null, done: [] };
}

/** Lee la sesión guardada; si no tiene la forma esperada (otra versión, editada a mano) se descarta. */
function readSession(routineId) {
    const key = STORAGE_PREFIX + routineId;
    try {
        const s = JSON.parse(window.localStorage.getItem(key) ?? 'null');
        const time = v => typeof v === 'number' && Number.isFinite(v);
        const valid = s !== null && typeof s === 'object'
            && (s.startedAt === null || time(s.startedAt))
            && (s.endedAt === null || (time(s.endedAt) && s.startedAt !== null))
            && (s.restStartedAt === null || time(s.restStartedAt))
            && Array.isArray(s.done) && s.done.every(d => typeof d === 'string');
        if (valid) return { startedAt: s.startedAt, endedAt: s.endedAt, restStartedAt: s.restStartedAt, done: s.done };
    } catch {
        // JSON ilegible: igual que una sesión que no vale.
    }
    window.localStorage.removeItem(key);
    return emptySession();
}

/**
 * Quita de la sesión las marcas que ya no tienen casilla: la rutina o el ejercicio cambiaron desde que se marcaron
 * (una serie menos, o un ejercicio que pasó a unilateral). Solo escribe si quitó alguna.
 */
function forgetMissingSets() {
    const keys = new Set(routineEntries().flatMap((entry, index) => setsOf(entry).map(({ s, side }) => setKey(index, s, side))));
    const kept = session.done.filter(key => keys.has(key));
    if (kept.length === session.done.length) return;
    session.done = kept;
    saveSession();
}

function saveSession() {
    window.localStorage.setItem(STORAGE_PREFIX + routine.id, JSON.stringify(session));
}

function clearSession() {
    window.localStorage.removeItem(STORAGE_PREFIX + routine.id);
    session = emptySession();
    letScreenSleep();
    renderEntries();
    renderSession();
    renderClocks();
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
        saveSession();
        renderSession();
        renderClocks();
        keepScreenOn();
        return;
    }
    if (session.endedAt === null) {
        if (!window.confirm('¿Terminar la rutina y guardar cuánto duró?')) return;
        // El fin se fija ahora: si guardar falla, reintentar manda la misma sesión, no una más larga.
        session.endedAt = Date.now();
        saveSession();
        renderSession();
        renderClocks();
        letScreenSleep();
    }
    await saveWorkout();
}

async function saveWorkout() {
    sessionBtn.disabled = true;
    try {
        const response = await fetchAPI('/training/workouts/create', {
            routineId: routine.id,
            startedAt: new Date(session.startedAt).toISOString(),
            endedAt: new Date(session.endedAt).toISOString(),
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
        if (response.status === null) {
            toast(LONG_TOAST_MS, 'error', 'No se pudo conectar con el servidor. La sesión sigue en este dispositivo: pulsa "Guardar de nuevo".');
        } else if (code === 'INVALID_INPUT') {
            toast(LONG_TOAST_MS, 'error', 'El servidor no aceptó la sesión: dura más de 6 horas o la hora de este dispositivo no es correcta. Puedes descartarla.');
        } else if (code === 'NOT_FOUND') {
            toast(LONG_TOAST_MS, 'warning', 'Esta rutina ya no existe, así que la sesión no se puede guardar. Puedes descartarla.');
        } else {
            toast(LONG_TOAST_MS, 'error', 'No se pudo guardar la sesión. Pulsa "Guardar de nuevo" para reintentarlo.');
        }
    } finally {
        sessionBtn.disabled = false;
    }
}

function discard() {
    if (!window.confirm('¿Descartar esta sesión? No se guardará y se desmarcan las series.')) return;
    clearSession();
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
    entryList.replaceChildren(...routineEntries().map(entryCard));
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
    const weight = typeof entry.weightKg === 'number' ? `${String(entry.weightKg).replace('.', ',')} kg` : 'peso corporal';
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

    const sets = window.document.createElement('div');
    sets.classList.add('workout__sets');
    for (const { s, side } of setsOf(entry)) sets.append(setCheckbox(entry, index, s, side));
    item.append(sets);
    return item;
}

const SIDE_NAMES = { L: ['izquierda', 'izquierdo'], R: ['derecha', 'derecho'] };

function setCheckbox(entry, index, s, side) {
    const key = setKey(index, s, side);
    const label = window.document.createElement('label');
    label.classList.add('workout__set');
    const box = window.document.createElement('input');
    box.type = 'checkbox';
    box.checked = session.done.includes(key);
    const sideLabel = side === null ? '' : `, lado ${SIDE_NAMES[side][1]},`;
    box.setAttribute('aria-label', `Serie ${s + 1}${sideLabel} de ${entry.exercise?.name ?? 'este ejercicio'}`);
    const text = window.document.createElement('span');
    text.textContent = side === null ? `Serie ${s + 1}` : `Serie ${s + 1} · ${SIDE_NAMES[side][0]}`;
    label.classList.toggle('workout__set--done', box.checked);
    label.append(box, text);

    box.addEventListener('change', () => {
        if (box.checked) {
            if (!session.done.includes(key)) session.done.push(key);
            // Serie terminada: empieza a contar el descanso.
            session.restStartedAt = Date.now();
        } else {
            session.done = session.done.filter(d => d !== key);
        }
        label.classList.toggle('workout__set--done', box.checked);
        saveSession();
        renderSession();
        renderClocks();
    });
    return label;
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
    historyList.replaceChildren(...mine.map(historyLine));
    historyEmpty.textContent = 'Todavía no la has terminado ninguna vez.';
    historyEmpty.classList.toggle('hidden', mine.length > 0);
}

/** "3 dic, 18:30 · 52:10" en la hora de este dispositivo. */
function historyLine(workout) {
    const line = window.document.createElement('li');
    const started = new Date(workout.startedAt);
    const when = Number.isNaN(started.getTime())
        ? '—'
        : new Intl.DateTimeFormat('es', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(started);
    const seconds = typeof workout.durationSeconds === 'number' ? workout.durationSeconds : 0;
    line.textContent = `${when} · ${formatDuration(seconds * 1000)}`;
    return line;
}
