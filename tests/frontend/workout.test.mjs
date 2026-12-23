// Recorre la página de entrenar una rutina con un navegador de mentira y un reloj falso (Date.now y setInterval
// controlados). Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/workout.test.mjs`.
// Prueba qué peticiones salen, qué se pinta, los relojes y la sesión guardada en localStorage; no prueba el CSS
// (la vista dividida y el cronómetro fijo se ven en un navegador real).
import { check, finish, importFresh, quiet } from './support/harness.mjs';

let innerHtmlWrites = 0;
let all = [];
class FakeElement {
    constructor(tag) {
        this.tagName = tag; this.id = ''; this.value = ''; this.textContent = ''; this.innerText = '';
        this.children = []; this.listeners = {}; this.removed = false; this.attrs = {};
        this.disabled = false; this.href = ''; this.target = ''; this.rel = ''; this.type = ''; this.checked = false;
        this.inputMode = ''; this.min = ''; this.max = ''; this.step = ''; this.placeholder = '';
        const classes = new Set();
        this.classList = {
            add: (...c) => c.forEach(x => classes.add(x)), remove: (...c) => c.forEach(x => classes.delete(x)),
            contains: c => classes.has(c), toggle: (c, force) => (force ?? !classes.has(c)) ? classes.add(c) : classes.delete(c),
        };
        all.push(this);
    }
    set innerHTML(v) { innerHtmlWrites++; }
    remove() { this.removed = true; }
    addEventListener(type, fn) { (this.listeners[type] ??= []).push(fn); }
    getElementsByClassName(cls) { return this.children.filter(c => c.classList.contains(cls) && !c.removed); }
    appendChild(el) { this.children.push(el); }
    removeChild(el) { this.children = this.children.filter(c => c !== el); }
    append(...els) { this.children.push(...els); }
    replaceChildren(...els) { this.children = els; }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    removeAttribute(k) { delete this.attrs[k]; }
}

const PAGE_IDS = ['not-found-msg', 'workout', 'rest-time', 'rest-reset-btn', 'session-time', 'session-btn', 'discard-btn',
    'routine-name', 'entry-list', 'history-list', 'history-empty', 'sync-status', 'other-session', 'other-session-text',
    'other-session-link', 'other-session-discard'];
const KEY = 'workoutJKApp:id-torso';
/** La regla del servidor para el id de una sesión (UUIDv7::fromString). */
const V7 = /^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
const T0 = Date.UTC(2026, 11, 7, 17, 0, 0);

/** El reloj falso: Date.now() devuelve esto, y tick() ejecuta lo que la página programó con setInterval. */
let clock = T0;
Date.now = () => clock;

/**
 * Los ids de setTimeout no vuelven a empezar en cada página: toast.js se carga una vez para todo el archivo y recuerda el
 * id de su último aviso; si se repitiera, su clearTimeout cancelaría un temporizador de otra página.
 */
let timerIds = 0;

/** Los nombres que el servidor falso pone a la sesión en curso, como hace la API con la rutina guardada. */
const ROUTINE_NAMES = { 'id-torso': 'Torso <b>pesado</b>', 'id-otra': 'Pierna' };

/**
 * Las rutas de la sesión en curso (/training/workouts/in-progress…) no van en la cola de respuestas: las contesta este
 * servidor falso, con las reglas de versión de la API (SaveWorkoutInProgress). `inProgress` es la sesión guardada en
 * la cuenta; `offline`, que no hay red; `finished`, los ids de las sesiones ya terminadas; `failNext`, una respuesta
 * que se da una vez en vez de la suya.
 */
function fakeInProgressServer(initial) {
    const server = { inProgress: null, offline: false, finished: new Set(), failNext: null, ...initial };
    const reply = (status, json) => ({ status, json });
    const conflict = () => reply(409, { code: 'WORKOUT_CONFLICT', msg: 'La sesión en curso cambió en otro dispositivo.', data: null });
    server.handle = (method, path, body) => {
        if (server.offline) return { network: true };
        if (server.failNext) { const r = server.failNext; server.failNext = null; return r; }
        if (method === 'GET') return reply(200, { code: null, msg: 'ok', data: { inProgress: server.inProgress } });
        if (path.endsWith('/discard')) {
            if (server.inProgress?.id === body.id) server.inProgress = null;
            return reply(200, { code: null, msg: 'Sesión en curso descartada.', data: null });
        }
        if (server.finished.has(body.id)) return reply(409, { code: 'WORKOUT_FINISHED', msg: 'Esta sesión ya se terminó.', data: null });
        const saved = server.inProgress;
        if (saved === null && body.version !== null) return conflict();
        if (saved !== null && (saved.id !== body.id || body.version !== saved.version)) return saved.id === body.id && saved.routineId !== body.routineId ? reply(400, { code: 'INVALID_INPUT' }) : conflict();
        server.inProgress = {
            id: body.id, routineId: body.routineId, routineName: ROUTINE_NAMES[body.routineId],
            startedAt: saved?.startedAt ?? body.startedAt.replace(/\.\d{3}Z$/, 'Z'), version: (saved?.version ?? 0) + 1,
            completedSets: body.completedSets.map(c => ({ entry: c.entry, set: c.set, side: c.side ?? null, exerciseId: c.exerciseId, reps: c.reps ?? null, weightKg: c.weightKg ?? null })),
        };
        return reply(200, { code: null, msg: 'Sesión en curso guardada.', data: { inProgress: server.inProgress } });
    };
    return server;
}

/**
 * Abre la página con una sesión de la app ya guardada, el hash dado y esas respuestas del servidor, en orden.
 * `stored`: lo que ya había en localStorage para la rutina (una sesión de antes de recargar).
 * `server`: el estado inicial del servidor falso de la sesión en curso (por defecto, sin ninguna).
 */
async function open(responses, { hash = '#id-torso', stored, confirmAnswer = true, wakeLock = true, server: initial } = {}) {
    const server = fakeInProgressServer(initial);
    const syncFetches = [];
    const timers = new Map();
    all = []; innerHtmlWrites = 0; clock = T0;
    const byId = {};
    for (const id of PAGE_IDS) { const el = new FakeElement('x'); el.id = id; byId[id] = el; }
    for (const id of ['not-found-msg', 'workout', 'discard-btn', 'history-empty']) byId[id].classList.add('hidden');
    const body = new FakeElement('body');
    const fetches = [], confirms = [], intervals = [], lock = { requests: 0, releases: 0, onRelease: [] };
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    const doc = {
        listeners: {}, visibilityState: 'visible',
        getElementById: id => all.find(e => e.id === id && !e.removed) ?? null,
        getElementsByTagName: tag => tag === 'body' ? [body] : [],
        createElement: tag => new FakeElement(tag),
        addEventListener(type, fn) { (this.listeners[type] ??= []).push(fn); },
    };
    const win = {
        listeners: {},
        location: { hash, reloads: 0, reload() { this.reloads++; }, replace(url) { this.replaced = url; } },
        document: doc,
        customElements: { define() {} },
        confirm: msg => { confirms.push(msg); return confirmAnswer; },
        addEventListener(type, fn) { (this.listeners[type] ??= []).push(fn); },
        sessionStorage: store(), localStorage: store(),
    };
    win.sessionStorage.setItem('accessTokenJkApp', 'token-de-prueba');
    win.localStorage.setItem('profileJKApp', JSON.stringify({ saved_at: clock, profile: { userName: 'Ana' } }));
    if (stored !== undefined) win.localStorage.setItem(KEY, typeof stored === 'string' ? stored : JSON.stringify(stored));
    globalThis.window = win; globalThis.document = doc;
    globalThis.sessionStorage = win.sessionStorage; globalThis.localStorage = win.localStorage;
    globalThis.HTMLElement ??= class {};
    globalThis.setTimeout = (fn, ms = 0) => { timers.set(++timerIds, { fn, ms }); return timerIds; };
    globalThis.clearTimeout = id => { timers.delete(id); };
    globalThis.setInterval = fn => { intervals.push(fn); return intervals.length; };
    const fakeLock = {
        request: async () => {
            lock.requests++;
            return { release: async () => { lock.releases++; }, addEventListener: (type, fn) => { if (type === 'release') lock.onRelease.push(fn); } };
        },
    };
    Object.defineProperty(globalThis, 'navigator', { value: wakeLock ? { wakeLock: fakeLock } : {}, configurable: true, writable: true });
    globalThis.fetch = async (url, config) => {
        const call = { url, method: config.method, body: config.body ? JSON.parse(config.body) : null, auth: config.headers.Authorization };
        const path = url.replace('/api', '');
        if (path.startsWith('/training/workouts/in-progress')) {
            syncFetches.push(call);
            const r = server.handle(config.method, path, call.body);
            // Una respuesta que tarda: el servidor ya la atendió, pero el test decide cuándo llega.
            if (server.gate) await server.gate;
            if (r.network) throw new Error('Failed to fetch');
            return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
        }
        fetches.push(call);
        const r = responses.shift() ?? { status: 500, json: { code: 'SERVER_ERROR', msg: 'sin respuesta preparada' } };
        // Como la API: terminar con éxito borra la sesión en curso de ese id.
        if (path === '/training/workouts/create' && r.status === 201 && server.inProgress?.id === call.body?.id) server.inProgress = null;
        if (r.network) throw new Error('Failed to fetch');
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    await importFresh('frontend/Training/Workout/workout.js');
    await quiet(settle);
    const toasts = () => body.children.filter(c => !c.removed).map(t => ({
        classes: ['toast--error', 'toast--success', 'toast--warning'].filter(c => t.classList.contains(c)), text: t.children[0]?.innerText,
    }));
    /** Avanza el reloj y ejecuta los setInterval una vez (como si el navegador despertara la pestaña). */
    const tick = (ms = 0) => { clock += ms; intervals.forEach(fn => fn()); };
    const saved = () => JSON.parse(win.localStorage.getItem(KEY) ?? 'null');
    /**
     * Ejecuta los setTimeout pendientes de hasta `maxMs` (por defecto, la espera de la subida y no los avisos, que
     * duran 3 s o más), también los que programen ellos, y espera a que terminen sus peticiones.
     */
    const runTimers = async (maxMs = 2000) => {
        for (let round = 0; round < 10; round++) {
            const due = [...timers].filter(([, t]) => t.ms <= maxMs);
            if (due.length === 0) return;
            for (const [id, t] of due) { timers.delete(id); await quiet(async () => t.fn()); }
            await quiet(settle);
        }
    };
    const saves = () => syncFetches.filter(f => f.url.endsWith('/in-progress/save'));
    return { el: byId, win, doc, fetches, confirms, toasts, tick, saved, lock, intervals, now: () => clock, server, syncFetches, saves, runTimers, timers };
}

async function settle() { for (let i = 0; i < 20; i++) await new Promise(r => setImmediate(r)); }
async function fire(target, type, ev = {}) { await quiet(async () => { for (const fn of target.listeners[type] ?? []) await fn(ev); }); await quiet(settle); }

const ok = (key, items) => ({ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { [key]: items } } });
const created = seconds => ({ status: 201, json: { code: null, msg: 'Sesión guardada.', data: { workout: { id: 'w-new', routineId: 'id-torso', durationSeconds: seconds } } } });
const cards = p => p.el['entry-list'].children;
const part = (card, cls) => card.children.find(c => c.classList.contains(cls));
/**
 * Las series de todas las tarjetas, en el orden de la pantalla (en un unilateral, un grupo por lado): cada una es una
 * fila con el número, el peso y las repeticiones (cada uno en su pastilla) y la casilla (en su label).
 */
const rows = p => cards(p).flatMap(card => card.children.filter(c => c.classList.contains('workout__sets')).flatMap(sets => sets.children));
const setText = row => row.children[0].textContent;
const weightInputs = p => rows(p).map(row => row.children[1].children[0]);
const repsInputs = p => rows(p).map(row => row.children[2].children[0]);
const boxes = p => rows(p).map(row => row.children[3].children[0]);
const toggle = async (box, checked) => { box.checked = checked; await fire(box, 'change'); };
const typeReps = async (input, value) => { input.value = value; await fire(input, 'input'); };
const typeWeight = typeReps;

const TORSO = {
    id: 'id-torso', name: 'Torso <b>pesado</b>',
    entries: [
        { exercise: { id: 'e1', name: 'Press', videoUrl: 'https://example.com/p.gif' }, sets: 4, repsMin: 8, repsMax: 12, weightKg: 22.5 },
        { exercise: { id: 'e2', name: 'Dominadas', videoUrl: 'javascript:alert(1)' }, sets: 3, repsMin: 5, repsMax: 5, weightKg: null },
    ],
};
const OTRA = { id: 'id-otra', name: 'Pierna', entries: [] };
const routines = ok('routines', [OTRA, TORSO]);
const history = (items = []) => ok('workouts', items);
const W = (routineId, seconds) => ({ id: 'w', routineId, routineName: 'x', startedAt: '2026-12-03T17:30:00Z', endedAt: '2026-12-03T18:22:10Z', durationSeconds: seconds });

console.log('== Cargar ==');
{
    const p = await open([routines, history()]);
    check('salen GET /training/routines y GET /training/workouts con el access token',
        p.fetches.map(f => `${f.method} ${f.url} ${f.auth}`).join('|') === 'GET /api/training/routines Bearer token-de-prueba|GET /api/training/workouts Bearer token-de-prueba',
        JSON.stringify(p.fetches));
    check('la rutina del hash se pinta, con su nombre como texto', !p.el['workout'].classList.contains('hidden') && p.el['routine-name'].textContent === TORSO.name);
    check('  una tarjeta por ejercicio, con "series × reps · peso"', cards(p).length === 2
        && part(cards(p)[0], 'workout__detail').textContent === '4 × 8-12 repeticiones · 22,5 kg'
        && part(cards(p)[1], 'workout__detail').textContent === '3 × 5 repeticiones · peso corporal');
    check('  la tarjeta es la loseta de .exercise, sin el modificador de fila de las listas (con él, desde 768px se repartía en dos columnas)',
        cards(p).every(c => c.classList.contains('exercise') && !c.classList.contains('exercise--row')));
    check('  el enlace https con noopener noreferrer; el javascript: no se pinta',
        part(cards(p)[0], 'exercise__link')?.rel === 'noopener noreferrer' && part(cards(p)[1], 'exercise__link') === undefined);
    check('  una casilla por serie (4 + 3), sin marcar, nombradas por serie y ejercicio',
        boxes(p).length === 7 && boxes(p).every(b => b.type === 'checkbox' && !b.checked)
        && boxes(p)[5].attrs['aria-label'] === 'Serie 2 de Dominadas' && setText(rows(p)[5]) === '2', boxes(p)[5]?.attrs['aria-label']);
    check('  y junto a cada una, sus repeticiones: un número de 1 a 100, desactivado mientras no se marca',
        repsInputs(p).length === 7 && repsInputs(p).every(i => i.type === 'number' && i.inputMode === 'numeric' && i.min === '1' && i.max === '100' && i.step === '1' && i.disabled && i.value === '')
        && repsInputs(p).every(i => i.attrs['aria-invalid'] === undefined && !i.classList.contains('workout__reps--invalid'))
        && repsInputs(p)[5].attrs['aria-label'] === 'Repeticiones de la serie 2 de Dominadas', repsInputs(p)[5]?.attrs['aria-label']);
    check('  y su peso en kg: más de 0 y hasta 1000, con 2 decimales, desactivado mientras no se marca',
        weightInputs(p).length === 7 && weightInputs(p).every(i => i.type === 'number' && i.inputMode === 'decimal' && i.min === '0.01' && i.max === '1000' && i.step === '0.01' && i.disabled && i.value === '')
        && weightInputs(p).every(i => i.attrs['aria-invalid'] === undefined && !i.classList.contains('workout__weight--invalid'))
        && weightInputs(p)[5].attrs['aria-label'] === 'Peso en kg de la serie 2 de Dominadas', weightInputs(p)[5]?.attrs['aria-label']);
    check('el descanso empieza en 0:00 y la rutina "Sin empezar", con "Iniciar rutina"',
        p.el['rest-time'].textContent === '0:00' && p.el['session-time'].textContent === 'Sin empezar' && p.el['session-btn'].textContent === 'Iniciar rutina');
    check('  "Descartar sesión" oculto: no hay nada que descartar', p.el['discard-btn'].classList.contains('hidden'));
    check('  sin sesiones: aviso de que no la has terminado nunca', !p.el['history-empty'].classList.contains('hidden'));
    check('  la pantalla puede apagarse: sin sesión iniciada no se pide el bloqueo', p.lock.requests === 0);
    check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
}
{
    const p = await open([routines], { hash: '#id-de-nadie' });
    check('una rutina que no está en tu lista: aviso con enlace a "Mis rutinas" y sin pedir sesiones',
        !p.el['not-found-msg'].classList.contains('hidden') && p.el['workout'].classList.contains('hidden') && p.fetches.length === 1);
}
{
    const p = await open([routines], { hash: '' });
    check('sin id en el hash: el mismo aviso', !p.el['not-found-msg'].classList.contains('hidden') && p.fetches.length === 1);
}
{
    const p = await open([{ status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }]);
    check('si las rutinas no cargan: aviso de error y no se pinta nada', p.toasts().some(t => t.classes.includes('toast--error')) && p.el['workout'].classList.contains('hidden'));
}
{
    const p = await open([routines, history()]);
    await fire(p.win, 'hashchange');
    check('otro enlace pegado en la misma pestaña (hashchange): recarga', p.win.location.reloads === 1);
}

console.log('== Últimas sesiones ==');
{
    const items = [W('id-torso', 3130), W('id-otra', 60), W(null, 60), ...Array.from({ length: 6 }, () => W('id-torso', 1800))];
    const p = await open([routines, history(items)]);
    const lines = p.el['history-list'].children;
    check('solo las de esta rutina, 5 como mucho', lines.length === 5, String(lines.length));
    check('  cada una con su duración: 3130 s → 52:10', lines[0].textContent.endsWith(' · 52:10') && lines[1].textContent.endsWith(' · 30:00'), lines[0]?.textContent);
    check('  el aviso de "ninguna vez" oculto', p.el['history-empty'].classList.contains('hidden'));
}
{
    const done = {
        ...W('id-torso', 3130),
        entries: [
            { exerciseId: 'e3', exerciseName: 'Curl a una mano', unilateral: true, sets: 2, repsMin: 8, repsMax: 12, weightKg: 10,
                completedSets: [{ set: 0, side: 'left', reps: 10, weightKg: 10 }, { set: 0, side: 'right', reps: 9, weightKg: 12.5 }, { set: 1, side: 'left', reps: null, weightKg: null }] },
            { exerciseId: null, exerciseName: 'Remo <i>viejo</i>', unilateral: false, sets: 3, repsMin: 5, repsMax: 5, weightKg: null,
                // Una serie de antes del peso por serie no trae weightKg.
                completedSets: [{ set: 0, side: null, reps: 5 }, { set: 2, side: null, reps: null, weightKg: 40 }] },
            { exerciseId: 'e1', exerciseName: 'Press', unilateral: false, sets: 2, repsMin: 5, repsMax: 5, weightKg: null, completedSets: [] },
        ],
    };
    const p = await open([routines, history([done, { ...W('id-torso', 60), entries: [] }])]);
    const [first, old] = p.el['history-list'].children;
    const details = first.children[0];
    check('una sesión con series: se pliega, y el resumen cuenta casillas (2 × 2 lados + 3 + 2 = 9)',
        details?.tagName === 'details' && details.children[0].tagName === 'summary' && /· 52:10 · 5\/9 series$/.test(details.children[0].textContent), details?.children[0]?.textContent);
    check('  al desplegar, cada ejercicio con sus repeticiones y su peso por lado; — es una serie marcada sin repeticiones',
        details.children[1].children.map(li => li.textContent).join(' | ') === 'Curl a una mano: izq 10 × 10 kg, — · der 9 × 12,5 kg | Remo <i>viejo</i>: 5, — × 40 kg | Press: ninguna serie',
        details.children[1].children.map(li => li.textContent).join(' | '));
    check('una sesión sin entradas (anterior a guardar las series): solo la línea, sin plegar', old.children.length === 0 && old.textContent.endsWith(' · 1:00'), old.textContent);
    check('nada escribe innerHTML', innerHtmlWrites === 0);
}
{
    const p = await open([routines, { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }]);
    check('si las sesiones no cargan: se dice en su sitio y la página sigue', /No se pudieron/.test(p.el['history-empty'].textContent) && !p.el['history-empty'].classList.contains('hidden') && !p.el['workout'].classList.contains('hidden'));
}

console.log('== Descanso ==');
{
    const p = await open([routines, history()]);
    p.tick(75_000);
    check('al abrir la página el descanso está parado: a los 75 s sigue en 0:00 y su botón dice "Iniciar"',
        p.el['rest-time'].textContent === '0:00' && p.el['rest-reset-btn'].textContent === 'Iniciar', p.el['rest-time'].textContent);
    check('  y no se guarda nada', p.saved() === null);
    await fire(p.el['rest-reset-btn'], 'click');
    check('"Iniciar" lo pone en marcha desde 0:00 y el botón pasa a "Reiniciar"',
        p.el['rest-time'].textContent === '0:00' && p.el['rest-reset-btn'].textContent === 'Reiniciar' && p.saved()?.restStartedAt === p.now());
    p.tick(75_000);
    check('el descanso corre: a los 75 s marca 1:15', p.el['rest-time'].textContent === '1:15', p.el['rest-time'].textContent);
    await fire(p.el['rest-reset-btn'], 'click');
    check('"Reiniciar" lo pone a 0:00', p.el['rest-time'].textContent === '0:00');
    p.tick(10_000);
    check('  y sigue corriendo desde ahí', p.el['rest-time'].textContent === '0:10');
    p.tick(3_600_000);
    check('se calcula con la hora, no contando ticks: una hora sin ticks (pestaña dormida) y un tick → 1:00:10', p.el['rest-time'].textContent === '1:00:10', p.el['rest-time'].textContent);
}
{
    const p = await open([routines, history()]);
    p.tick(90_000);
    await toggle(boxes(p)[1], true);
    check('marcar una serie pone en marcha el descanso desde 0:00', p.el['rest-time'].textContent === '0:00' && p.el['rest-reset-btn'].textContent === 'Reiniciar');
    check('  la serie queda marcada y tachada, y se guarda', rows(p)[1].classList.contains('workout__set--done') && JSON.stringify(p.saved()?.done) === '["0-1"]');
    check('  ya hay algo que descartar', !p.el['discard-btn'].classList.contains('hidden'));
    p.tick(30_000);
    await toggle(boxes(p)[0], true);
    check('marcar otra lo vuelve a poner a 0:00', p.el['rest-time'].textContent === '0:00');
    await toggle(boxes(p)[0], false);
    p.tick(20_000);
    await toggle(boxes(p)[1], false);
    check('desmarcarla no toca el descanso y la quita de lo guardado', p.el['rest-time'].textContent === '0:20' && JSON.stringify(p.saved()?.done) === '[]' && !rows(p)[1].classList.contains('workout__set--done'));
}

console.log('== Iniciar y terminar ==');
{
    const p = await open([routines, history(), created(3130), history([W('id-torso', 3130)])]);
    await fire(p.el['session-btn'], 'click');
    check('"Iniciar rutina": el botón pasa a "Terminar rutina" y la duración empieza en 0:00', p.el['session-btn'].textContent === 'Terminar rutina' && p.el['session-time'].textContent === '0:00');
    check('  se guarda el inicio y se pide que la pantalla no se apague', p.saved()?.startedAt === T0 && p.lock.requests === 1);
    const id = p.saved()?.id;
    check('  y un id UUIDv7 nuevo, con la hora de inicio', V7.test(id ?? '') && parseInt(id.slice(0, 8) + id.slice(9, 13), 16) === T0, id);
    p.tick(40_000);
    check('  "Iniciar rutina" no pone en marcha el descanso', p.el['rest-time'].textContent === '0:00' && p.el['rest-reset-btn'].textContent === 'Iniciar');
    await toggle(boxes(p)[0], true);
    p.tick(3_090_000);
    check('a los 52 min 10 s la duración marca 52:10', p.el['session-time'].textContent === '52:10');
    await fire(p.el['session-btn'], 'click');
    check('"Terminar" pide confirmación', p.confirms.length === 1);
    const post = p.fetches[2];
    check('sale POST /training/workouts/create con el id, la rutina, el inicio y el fin en ISO UTC, sin versión (no se subió) y la serie marcada (sin repeticiones, con el peso de la rutina)',
        post?.method === 'POST' && post.url === '/api/training/workouts/create'
        && JSON.stringify(post.body) === JSON.stringify({
            id, routineId: 'id-torso', startedAt: '2026-12-07T17:00:00.000Z', endedAt: '2026-12-07T17:52:10.000Z', version: null,
            completedSets: [{ entry: 0, set: 0, side: null, exerciseId: 'e1', reps: null, weightKg: 22.5 }],
        }),
        JSON.stringify(post?.body));
    check('  201: aviso con la duración y vuelve a "Iniciar rutina"', p.toasts().some(t => t.classes.includes('toast--success') && t.text.includes('52:10')) && p.el['session-btn'].textContent === 'Iniciar rutina');
    check('  se borra lo guardado, se desmarcan las series y se suelta la pantalla', p.saved() === null && boxes(p).every(b => !b.checked) && p.lock.releases === 1);
    p.tick(30_000);
    check('  y el descanso vuelve a quedar parado en 0:00', p.el['rest-time'].textContent === '0:00' && p.el['rest-reset-btn'].textContent === 'Iniciar');
    check('  y se recargan las últimas sesiones', p.fetches[3]?.url === '/api/training/workouts' && p.el['history-list'].children.length === 1);
}
{
    const p = await open([routines, history()], { confirmAnswer: false });
    await fire(p.el['session-btn'], 'click');
    p.tick(60_000);
    await fire(p.el['session-btn'], 'click');
    check('si no se confirma "Terminar", no sale nada y la rutina sigue corriendo', p.fetches.length === 2 && p.el['session-btn'].textContent === 'Terminar rutina' && p.saved()?.endedAt === null);
}

console.log('== Recargar ==');
{
    const stored = { startedAt: T0 - 600_000, endedAt: null, restStartedAt: T0 - 30_000, done: ['0-1', '1-2'] };
    const p = await open([routines, history()], { stored });
    check('una sesión empezada sigue tras recargar: "Terminar rutina" y la duración desde el inicio guardado',
        p.el['session-btn'].textContent === 'Terminar rutina' && p.el['session-time'].textContent === '10:00' && p.el['rest-time'].textContent === '0:30',
        `${p.el['session-time'].textContent} ${p.el['rest-time'].textContent}`);
    check('  con sus series marcadas y el descanso en marcha ("Reiniciar")', boxes(p).map(b => b.checked ? 1 : 0).join('') === '0100001' && p.el['rest-reset-btn'].textContent === 'Reiniciar');
    check('  y vuelve a pedir que la pantalla no se apague', p.lock.requests === 1);
    // El navegador suelta el bloqueo al ocultar la pestaña y avisa con el evento "release".
    p.lock.onRelease.forEach(fn => fn());
    p.doc.visibilityState = 'hidden';
    await fire(p.doc, 'visibilitychange');
    check('con la pestaña oculta no se pide el bloqueo', p.lock.requests === 1);
    p.doc.visibilityState = 'visible';
    await fire(p.doc, 'visibilitychange');
    check('al volver a la pestaña con la sesión en marcha, se pide otra vez', p.lock.requests === 2, String(p.lock.requests));
    await fire(p.doc, 'visibilitychange');
    check('  y no se pide dos veces mientras se tiene', p.lock.requests === 2, String(p.lock.requests));
}
{
    const p = await open([routines, history()]);
    await fire(p.doc, 'visibilitychange');
    check('sin sesión en marcha, volver a la pestaña no pide el bloqueo', p.lock.requests === 0);
}
{
    const p = await open([routines, history()], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: [] } });
    p.tick(30_000);
    check('una sesión con el descanso sin iniciar lo sigue teniendo parado tras recargar', p.el['rest-time'].textContent === '0:00' && p.el['rest-reset-btn'].textContent === 'Iniciar' && p.saved()?.startedAt === T0 - 600_000);
}
{
    const stored = { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'] };
    const p = await open([routines, history()], { stored });
    const id = p.saved()?.id;
    check('una sesión empezada de antes del id (sin "id") sigue valiendo y recibe uno nuevo, guardado',
        V7.test(id ?? '') && p.saved()?.startedAt === T0 - 600_000 && boxes(p)[0].checked, JSON.stringify(p.saved()));
}
{
    const p = await open([routines, history()], { stored: { id: 'no-es-un-uuid', startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: [], version: 4, dirty: false } });
    check('  un id guardado que no es un UUIDv7 se cambia por uno nuevo, que nunca se subió (sin versión y pendiente)',
        V7.test(p.saved()?.id ?? '') && p.saved()?.startedAt === T0 - 600_000 && p.saved()?.version === null && p.saved()?.dirty === true, JSON.stringify(p.saved()));
}
{
    const id = '019b1c2e-0000-7000-8000-000000000001';
    const p = await open([routines, history()], { stored: { id, startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: [] } });
    check('  uno válido se conserva', p.saved()?.id === id, JSON.stringify(p.saved()));
    await p.runTimers();
    check('  y sin la marca de cambios (de antes de subirse a la cuenta) se sube con ese id', p.saves().length === 1 && p.saves()[0].body.id === id && p.saves()[0].body.version === null);
}
{
    const p = await open([routines, history()], { stored: { startedAt: null, endedAt: null, restStartedAt: null, done: ['0-0'] } });
    check('  sin empezar todavía no lleva id (se crea al pulsar "Iniciar rutina")', p.saved()?.id === null || p.saved()?.id === undefined, JSON.stringify(p.saved()));
}
for (const [name, stored] of [
    ['JSON ilegible', '{no'],
    ['sin restStartedAt', { startedAt: null, endedAt: null, done: [] }],
    ['el descanso como texto', { startedAt: null, endedAt: null, restStartedAt: 'ya', done: [] }],
    ['un fin sin inicio', { startedAt: null, endedAt: T0, restStartedAt: T0, done: [] }],
    ['done que no es una lista de textos', { startedAt: null, endedAt: null, restStartedAt: T0, done: [1] }],
    ['el inicio como texto', { startedAt: '2026-12-07', endedAt: null, restStartedAt: T0, done: [] }],
    ['reps que no es un objeto', { startedAt: null, endedAt: null, restStartedAt: null, done: [], reps: ['10'] }],
    ['reps en null', { startedAt: null, endedAt: null, restStartedAt: null, done: [], reps: null }],
    ['unas repeticiones que no son texto', { startedAt: null, endedAt: null, restStartedAt: null, done: ['0-0'], reps: { '0-0': 10 } }],
]) {
    const p = await open([routines, history()], { stored });
    check(`lo guardado no vale (${name}): se descarta y se empieza de cero`, p.saved() === null && p.el['session-btn'].textContent === 'Iniciar rutina' && boxes(p).every(b => !b.checked));
}

console.log('== Ejercicios unilaterales ==');
const BRAZO = {
    id: 'id-torso', name: 'Brazo',
    entries: [
        { exercise: { id: 'e3', name: 'Curl a una mano', videoUrl: null, unilateral: true }, sets: 2, repsMin: 8, repsMax: 12, weightKg: 10 },
        { exercise: { id: 'e1', name: 'Press', videoUrl: null, unilateral: false }, sets: 1, repsMin: 5, repsMax: 5, weightKg: null },
    ],
};
{
    const p = await open([ok('routines', [BRAZO]), history()]);
    check('el detalle de un unilateral dice que las series son por lado',
        part(cards(p)[0], 'workout__detail').textContent === '2 × 8-12 repeticiones por lado · 10 kg'
        && part(cards(p)[1], 'workout__detail').textContent === '1 × 5 repeticiones · peso corporal', part(cards(p)[0], 'workout__detail').textContent);
    check('  2 series por lado pintan 4 casillas: primero las dos del lado izquierdo y después las dos del derecho; el bilateral, 1',
        rows(p).map(setText).join(' | ') === '1 | 2 | 1 | 2 | 1', rows(p).map(setText).join(' | '));
    check('  cada lado bajo su subtítulo; el bilateral, sin subtítulo',
        cards(p)[0].children.filter(c => c.classList.contains('workout__side')).map(h => h.textContent).join(' | ') === 'Izquierda | Derecha'
        && cards(p)[1].children.every(c => !c.classList.contains('workout__side')));
    check('  cada casilla se nombra con la serie, el lado y el ejercicio',
        boxes(p)[2].attrs['aria-label'] === 'Serie 1, lado derecho, de Curl a una mano' && boxes(p)[1].attrs['aria-label'] === 'Serie 2, lado izquierdo, de Curl a una mano', boxes(p)[2].attrs['aria-label']);
    check('  y sus repeticiones también', repsInputs(p)[2].attrs['aria-label'] === 'Repeticiones de la serie 1, lado derecho, de Curl a una mano', repsInputs(p)[2].attrs['aria-label']);
    p.tick(5_000);
    await toggle(boxes(p)[2], true);
    p.tick(10_000);
    check('marcar un lado lo guarda con su lado ("0-0-R") y pone el descanso en marcha',
        JSON.stringify(p.saved()?.done) === '["0-0-R"]' && p.el['rest-time'].textContent === '0:10' && rows(p)[2].classList.contains('workout__set--done') && !rows(p)[0].classList.contains('workout__set--done'),
        JSON.stringify(p.saved()?.done));
    await toggle(boxes(p)[4], true);
    check('  el bilateral sigue guardando sin lado ("1-0")', JSON.stringify(p.saved()?.done) === '["0-0-R","1-0"]', JSON.stringify(p.saved()?.done));
}
{
    // El ejercicio cambió entre una carga y otra (pasó a unilateral) y la rutina perdió una serie: las marcas que
    // ya no tienen casilla se quitan de lo guardado; las demás se quedan.
    const stored = { startedAt: T0 - 60_000, endedAt: null, restStartedAt: null, done: ['0-0', '0-1-L', '1-0', '1-3'], reps: { '0-0': '8', '0-1-L': '9', '1-3': '7' }, weights: { '0-0': '20', '0-1-L': '12.5' } };
    const p = await open([ok('routines', [BRAZO]), history()], { stored });
    check('al cargar se quitan las marcas que ya no tienen casilla y se guarda',
        JSON.stringify(p.saved()?.done) === '["0-1-L","1-0"]' && boxes(p).map(b => b.checked ? 1 : 0).join('') === '01001',
        JSON.stringify(p.saved()?.done));
    check('  con sus repeticiones: las de las que se quitan, también', JSON.stringify(p.saved()?.reps) === '{"0-1-L":"9"}' && repsInputs(p)[1].value === '9', JSON.stringify(p.saved()?.reps));
    check('  y con sus pesos', JSON.stringify(p.saved()?.weights) === '{"0-1-L":"12.5"}' && weightInputs(p)[1].value === '12.5', JSON.stringify(p.saved()?.weights));
}
{
    // Las marcas valen todas, pero hay repeticiones de una casilla sin marcar (lo guardado se editó a mano).
    const stored = { startedAt: null, endedAt: null, restStartedAt: null, done: ['0-0-L'], reps: { '0-0-L': '8', '0-0-R': '9' } };
    const p = await open([ok('routines', [BRAZO]), history()], { stored });
    check('  unas repeticiones sin su marca también se quitan', JSON.stringify(p.saved()?.reps) === '{"0-0-L":"8"}', JSON.stringify(p.saved()?.reps));
}
{
    const stored = { startedAt: null, endedAt: null, restStartedAt: null, done: ['0-0-L'], reps: {}, weights: { '0-0-L': '8', '0-0-R': '9' } };
    const p = await open([ok('routines', [BRAZO]), history()], { stored });
    check('  y un peso sin su marca, también', JSON.stringify(p.saved()?.weights) === '{"0-0-L":"8"}', JSON.stringify(p.saved()?.weights));
}
{
    const stored = { startedAt: null, endedAt: null, restStartedAt: null, done: ['0-0-L', '0-0-R', '0-0-X'] };
    const p = await open([ok('routines', [BRAZO]), history()], { stored });
    check('  un lado desconocido tampoco cuenta', JSON.stringify(p.saved()?.done) === '["0-0-L","0-0-R"]', JSON.stringify(p.saved()?.done));
}
{
    // Con id: sin él, la sesión empezada recibe uno y se reescribe (eso lo prueba "Recargar").
    const stored = { id: '019b1c2e-0000-7000-8000-000000000001', startedAt: T0 - 60_000, endedAt: null, restStartedAt: null, done: ['0-0-L'] };
    const p = await open([ok('routines', [BRAZO]), history()], { stored });
    check('  si todas siguen valiendo, lo guardado no cambia', JSON.stringify(p.saved()) === JSON.stringify(stored), JSON.stringify(p.saved()));
}


console.log('== Repeticiones ==');
{
    const p = await open([routines, history()]);
    await toggle(boxes(p)[1], true);
    check('marcar una serie activa sus repeticiones; las demás siguen desactivadas', !repsInputs(p)[1].disabled && repsInputs(p)[0].disabled);
    await typeReps(repsInputs(p)[1], '10');
    check('  lo escrito se guarda con la clave de la casilla', JSON.stringify(p.saved()?.reps) === '{"0-1":"10"}', JSON.stringify(p.saved()?.reps));
    check('  y no cambia el descanso ni las marcas', JSON.stringify(p.saved()?.done) === '["0-1"]');
    await typeReps(repsInputs(p)[1], '');
    check('  borrarlo lo quita de lo guardado, y vacío no es inválido',
        JSON.stringify(p.saved()?.reps) === '{}' && repsInputs(p)[1].attrs['aria-invalid'] === undefined, JSON.stringify(p.saved()?.reps));
    await typeReps(repsInputs(p)[1], '12');
    await toggle(boxes(p)[1], false);
    check('desmarcar la serie borra sus repeticiones y las desactiva',
        repsInputs(p)[1].value === '' && repsInputs(p)[1].disabled && JSON.stringify(p.saved()?.reps) === '{}', JSON.stringify(p.saved()?.reps));
}
{
    const stored = { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0', '1-2'], reps: { '0-0': '11' } };
    const p = await open([routines, history()], { stored });
    check('tras recargar, cada serie marcada tiene sus repeticiones y está activa',
        repsInputs(p)[0].value === '11' && !repsInputs(p)[0].disabled && repsInputs(p)[6].value === '' && !repsInputs(p)[6].disabled && repsInputs(p)[1].disabled);
}
{
    const p = await open([routines, history()], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'] } });
    check('una sesión guardada antes de las repeticiones (sin "reps") sigue valiendo', p.saved()?.startedAt === T0 - 600_000 && boxes(p)[0].checked && !repsInputs(p)[0].disabled);
}
for (const bad of ['0', '101', '10.5', '-3', '1e2']) {
    const p = await open([routines, history()], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'] } });
    await typeReps(repsInputs(p)[0], bad);
    check(`"${bad}" no vale: se marca como inválido`, repsInputs(p)[0].attrs['aria-invalid'] === 'true' && repsInputs(p)[0].classList.contains('workout__reps--invalid'));
    await fire(p.el['session-btn'], 'click');
    check('  y "Terminar" avisa sin preguntar ni mandar nada; la rutina sigue corriendo',
        p.toasts().some(t => t.classes.includes('toast--warning') && /de 1 a 100/.test(t.text)) && p.confirms.length === 0 && p.fetches.length === 2 && p.saved()?.endedAt === null);
}
{
    const p = await open([routines, history(), created(600), history()], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-2', '1-0', '0-0'], reps: { '0-0': '12', '1-0': '0' } } });
    check('una repetición inválida guardada se ve como inválida al recargar', repsInputs(p)[4].attrs['aria-invalid'] === 'true');
    await typeReps(repsInputs(p)[4], '5');
    check('  al corregirla deja de serlo', repsInputs(p)[4].attrs['aria-invalid'] === undefined && !repsInputs(p)[4].classList.contains('workout__reps--invalid'));
    await fire(p.el['session-btn'], 'click');
    check('se mandan las series en el orden de la rutina, con sus repeticiones como números (o null)',
        JSON.stringify(p.fetches[2]?.body?.completedSets) === JSON.stringify([
            { entry: 0, set: 0, side: null, exerciseId: 'e1', reps: 12, weightKg: null },
            { entry: 0, set: 2, side: null, exerciseId: 'e1', reps: null, weightKg: null },
            { entry: 1, set: 0, side: null, exerciseId: 'e2', reps: 5, weightKg: null },
        ]), JSON.stringify(p.fetches[2]?.body?.completedSets));
    check('  y con el 201 se limpian también las repeticiones', p.saved() === null && repsInputs(p).every(i => i.value === '' && i.disabled));
}
{
    const p = await open([ok('routines', [BRAZO]), history(), created(600), history()], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-1-R', '0-0-L', '1-0'], reps: { '0-1-R': '8' } } });
    await fire(p.el['session-btn'], 'click');
    check('en un unilateral cada casilla lleva su lado ("left"/"right"); el bilateral, null',
        JSON.stringify(p.fetches[2]?.body?.completedSets) === JSON.stringify([
            { entry: 0, set: 0, side: 'left', exerciseId: 'e3', reps: null, weightKg: null },
            { entry: 0, set: 1, side: 'right', exerciseId: 'e3', reps: 8, weightKg: null },
            { entry: 1, set: 0, side: null, exerciseId: 'e1', reps: null, weightKg: null },
        ]), JSON.stringify(p.fetches[2]?.body?.completedSets));
}
{
    const p = await open([routines, history(), { network: true }], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'] } });
    await fire(p.el['session-btn'], 'click');
    await typeReps(repsInputs(p)[0], '200');
    await fire(p.el['session-btn'], 'click');
    check('"Guardar de nuevo" con unas repeticiones inválidas tampoco manda nada', p.fetches.length === 3 && p.toasts().some(t => t.classes.includes('toast--warning')), String(p.fetches.length));
}

console.log('== Peso ==');
{
    const p = await open([routines, history()]);
    await toggle(boxes(p)[0], true);
    check('marcar la primera serie de un ejercicio activa su peso con el de la rutina (22,5 kg) y lo guarda',
        !weightInputs(p)[0].disabled && weightInputs(p)[0].value === '22.5' && weightInputs(p)[1].disabled && JSON.stringify(p.saved()?.weights) === '{"0-0":"22.5"}',
        JSON.stringify(p.saved()?.weights));
    await typeWeight(weightInputs(p)[0], '25');
    check('  lo escrito se guarda con la clave de la casilla', JSON.stringify(p.saved()?.weights) === '{"0-0":"25"}', JSON.stringify(p.saved()?.weights));
    await toggle(boxes(p)[3], true);
    check('  la siguiente que marcas sale con el peso de la última que marcaste de ese ejercicio, no con el de la rutina',
        weightInputs(p)[3].value === '25' && p.saved()?.weights['0-3'] === '25', weightInputs(p)[3].value);
    await typeWeight(weightInputs(p)[3], '27.5');
    await toggle(boxes(p)[1], true);
    check('  "la última que marcaste" es por orden de marcado, no por número de serie', weightInputs(p)[1].value === '27.5', weightInputs(p)[1].value);
    await toggle(boxes(p)[4], true);
    check('  otro ejercicio no hereda el peso: las dominadas (peso corporal en la rutina) salen vacías y sin guardar',
        weightInputs(p)[4].value === '' && !weightInputs(p)[4].disabled && !('1-0' in p.saved()?.weights), JSON.stringify(p.saved()?.weights));
    await typeWeight(weightInputs(p)[1], '');
    check('  borrarlo lo quita de lo guardado, y vacío no es inválido',
        !('0-1' in p.saved()?.weights) && weightInputs(p)[1].attrs['aria-invalid'] === undefined && !weightInputs(p)[1].classList.contains('workout__weight--invalid'));
    await toggle(boxes(p)[2], true);
    check('  si la última marcada se quedó sin peso, la siguiente también sale vacía', weightInputs(p)[2].value === '' && !('0-2' in p.saved()?.weights), weightInputs(p)[2].value);
    await toggle(boxes(p)[3], false);
    check('desmarcar la serie borra su peso y lo desactiva',
        weightInputs(p)[3].value === '' && weightInputs(p)[3].disabled && !('0-3' in p.saved()?.weights), JSON.stringify(p.saved()?.weights));
    await toggle(boxes(p)[3], true);
    check('  al volver a marcarla sale con el de la última marcada (la serie 3, vacía)', weightInputs(p)[3].value === '', weightInputs(p)[3].value);
}
{
    const p = await open([ok('routines', [BRAZO]), history()]);
    await toggle(boxes(p)[1], true);
    await typeWeight(weightInputs(p)[1], '12');
    await toggle(boxes(p)[2], true);
    check('en un unilateral, el otro lado sale con el peso del lado que acabas de hacer', weightInputs(p)[1].value === '12' && weightInputs(p)[2].value === '12', weightInputs(p)[2].value);
    await toggle(boxes(p)[2], false);
    await toggle(boxes(p)[1], false);
    await toggle(boxes(p)[3], true);
    check('  sin ninguna marcada de ese ejercicio, vuelve al de la rutina (10 kg)', weightInputs(p)[3].value === '10', weightInputs(p)[3].value);
}
{
    const stored = { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0', '1-2'], reps: {}, weights: { '0-0': '30' } };
    const p = await open([routines, history()], { stored });
    check('tras recargar, cada serie marcada tiene su peso y está activa',
        weightInputs(p)[0].value === '30' && !weightInputs(p)[0].disabled && weightInputs(p)[6].value === '' && !weightInputs(p)[6].disabled && weightInputs(p)[1].disabled);
}
{
    const p = await open([routines, history()], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'], reps: {}, weights: { '0-0': 30 } } });
    check('un peso guardado que no es texto: la sesión no vale y se descarta', p.saved() === null && !boxes(p)[0].checked);
}
for (const good of ['0.01', '1000', '12.5', '12.50', '7']) {
    const p = await open([routines, history()], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'] } });
    await typeWeight(weightInputs(p)[0], good);
    check(`"${good}" vale`, weightInputs(p)[0].attrs['aria-invalid'] === undefined && !weightInputs(p)[0].classList.contains('workout__weight--invalid'));
}
for (const bad of ['0', '1000.01', '12.345', '-5', '1e2', '0.00', '.5', '12.']) {
    const p = await open([routines, history()], { stored: { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'] } });
    await typeWeight(weightInputs(p)[0], bad);
    check(`"${bad}" kg no vale: se marca como inválido`, weightInputs(p)[0].attrs['aria-invalid'] === 'true' && weightInputs(p)[0].classList.contains('workout__weight--invalid'));
    await fire(p.el['session-btn'], 'click');
    check('  y "Terminar" avisa sin preguntar ni mandar nada; la rutina sigue corriendo',
        p.toasts().some(t => t.classes.includes('toast--warning') && /1000 kg/.test(t.text)) && p.confirms.length === 0 && p.fetches.length === 2 && p.saved()?.endedAt === null);
}
{
    const stored = { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['1-0', '0-1', '0-0'], reps: { '0-0': '10' }, weights: { '0-0': '22.5', '0-1': '25', '1-0': '0' } };
    const p = await open([routines, history(), created(600), history()], { stored });
    check('un peso inválido guardado se ve como inválido al recargar', weightInputs(p)[4].attrs['aria-invalid'] === 'true');
    await typeWeight(weightInputs(p)[4], '10');
    await fire(p.el['session-btn'], 'click');
    check('se manda el peso de cada serie como número de kilos (null si está vacío)',
        JSON.stringify(p.fetches[2]?.body?.completedSets) === JSON.stringify([
            { entry: 0, set: 0, side: null, exerciseId: 'e1', reps: 10, weightKg: 22.5 },
            { entry: 0, set: 1, side: null, exerciseId: 'e1', reps: null, weightKg: 25 },
            { entry: 1, set: 0, side: null, exerciseId: 'e2', reps: null, weightKg: 10 },
        ]), JSON.stringify(p.fetches[2]?.body?.completedSets));
    check('  y con el 201 se limpian también los pesos', p.saved() === null && weightInputs(p).every(i => i.value === '' && i.disabled));
}

console.log('== Sugerencias en gris y la serie que toca ==');
const weightHints = p => weightInputs(p).map(i => i.placeholder).join(' | ');
const repsHints = p => repsInputs(p).map(i => i.placeholder).join(' | ');
const current = p => rows(p).map(row => row.children[0].classList.contains('workout__set-num--current') ? 1 : 0).join('');
{
    const p = await open([routines, history()]);
    check('sin vez anterior, el gris sale de la rutina: el peso (vacío si es peso corporal) y las repeticiones ("8-12" o "5")',
        weightHints(p) === '22.5 | 22.5 | 22.5 | 22.5 |  |  | ' && repsHints(p) === '8-12 | 8-12 | 8-12 | 8-12 | 5 | 5 | 5', `${weightHints(p)} / ${repsHints(p)}`);
    check('  el punto va en la primera serie sin marcar de cada ejercicio', current(p) === '1000100', current(p));
    await toggle(boxes(p)[0], true);
    check('al marcar, el peso en gris pasa a ser el suyo; un rango de repeticiones no se copia y queda vacío',
        weightInputs(p)[0].value === '22.5' && repsInputs(p)[0].value === '' && JSON.stringify(p.saved()?.reps) === '{}', `${weightInputs(p)[0].value} / ${repsInputs(p)[0].value}`);
    check('  ya marcada, sus campos no llevan gris: vacío es "sin anotar"', weightInputs(p)[0].placeholder === '' && repsInputs(p)[0].placeholder === '');
    check('  y el punto pasa a la siguiente', current(p) === '0100100', current(p));
    await toggle(boxes(p)[4], true);
    check('unas repeticiones planeadas como un solo número sí se copian (las dominadas, 5)',
        repsInputs(p)[4].value === '5' && p.saved()?.reps['1-0'] === '5' && weightInputs(p)[4].value === '' && !('1-0' in p.saved()?.weights), JSON.stringify(p.saved()?.reps));
    await toggle(boxes(p)[4], false);
    check('  desmarcarla las borra y vuelve el gris', repsInputs(p)[4].value === '' && repsInputs(p)[4].placeholder === '5' && !('1-0' in p.saved()?.reps));
}
{
    // La vez anterior: la más reciente de esta rutina con series (la primera es de antes de guardarlas y no cuenta).
    const before = { ...W('id-torso', 3000), entries: [
        { exerciseId: 'e1', exerciseName: 'Press', unilateral: false, sets: 4, repsMin: 8, repsMax: 12, weightKg: 22.5, completedSets: [
            { set: 0, side: null, reps: 10, weightKg: 25 }, { set: 1, side: null, reps: 9, weightKg: null }] },
        { exerciseId: 'e2', exerciseName: 'Dominadas', unilateral: false, sets: 3, repsMin: 5, repsMax: 5, weightKg: null, completedSets: [
            { set: 0, side: null, reps: 6, weightKg: 5 }] },
    ] };
    const older = { ...W('id-torso', 2000), entries: [
        { exerciseId: 'e1', exerciseName: 'Press', unilateral: false, sets: 4, repsMin: 8, repsMax: 12, weightKg: 20, completedSets: [{ set: 2, side: null, reps: 12, weightKg: 20 }] },
    ] };
    const p = await open([routines, history([W('id-torso', 60), W('id-otra', 60), before, older])]);
    check('con vez anterior, cada serie muestra lo que hiciste en ella; lo que falta (sin peso, serie sin hacer) sale de la rutina',
        weightHints(p) === '25 | 22.5 | 22.5 | 22.5 | 5 |  | ' && repsHints(p) === '10 | 9 | 8-12 | 8-12 | 6 | 5 | 5', `${weightHints(p)} / ${repsHints(p)}`);
    await toggle(boxes(p)[0], true);
    check('al marcar, lo de la vez anterior pasa a ser lo anotado', weightInputs(p)[0].value === '25' && repsInputs(p)[0].value === '10'
        && p.saved()?.weights['0-0'] === '25' && p.saved()?.reps['0-0'] === '10', JSON.stringify(p.saved()));
    check('  y en el peso manda lo de hoy: las series que quedan del press muestran el de la que acabas de marcar',
        weightHints(p) === ' | 25 | 25 | 25 | 5 |  | ' && repsHints(p) === ' | 9 | 8-12 | 8-12 | 6 | 5 | 5', `${weightHints(p)} / ${repsHints(p)}`);
    await typeWeight(weightInputs(p)[0], '27.5');
    check('  cambiar el peso de la marcada cambia el gris de las que quedan', weightInputs(p)[1].placeholder === '27.5', weightInputs(p)[1].placeholder);
    await toggle(boxes(p)[1], true);
    check('  y es el que se anota al marcar la siguiente, con sus repeticiones de la vez anterior', weightInputs(p)[1].value === '27.5' && repsInputs(p)[1].value === '9');
}
{
    // La rutina se reordenó después de la vez anterior: se empareja por ejercicio.
    const before = { ...W('id-torso', 3000), entries: [
        { exerciseId: 'e2', exerciseName: 'Dominadas', unilateral: false, sets: 3, repsMin: 5, repsMax: 5, weightKg: null, completedSets: [{ set: 0, side: null, reps: 7, weightKg: null }] },
        { exerciseId: 'e1', exerciseName: 'Press', unilateral: false, sets: 4, repsMin: 8, repsMax: 12, weightKg: 22.5, completedSets: [{ set: 0, side: null, reps: 11, weightKg: 30 }] },
    ] };
    const p = await open([routines, history([before])]);
    check('si la rutina cambió de orden, la vez anterior se busca por ejercicio', repsInputs(p)[0].placeholder === '11' && weightInputs(p)[0].placeholder === '30' && repsInputs(p)[4].placeholder === '7',
        `${repsHints(p)} / ${weightHints(p)}`);
}
{
    const before = { ...W('id-torso', 3000), entries: [
        { exerciseId: 'e3', exerciseName: 'Curl a una mano', unilateral: true, sets: 2, repsMin: 8, repsMax: 12, weightKg: 10, completedSets: [
            { set: 0, side: 'left', reps: 11, weightKg: 12 }, { set: 0, side: 'right', reps: 7, weightKg: 10 }] },
    ] };
    const p = await open([ok('routines', [BRAZO]), history([before])]);
    check('en un unilateral, cada lado muestra lo de su lado', repsHints(p) === '11 | 8-12 | 7 | 8-12 | 5' && weightHints(p) === '12 | 10 | 10 | 10 | ', `${repsHints(p)} / ${weightHints(p)}`);
    check('  el punto recorre primero el lado izquierdo', current(p) === '10001', current(p));
    await toggle(boxes(p)[0], true);
    await toggle(boxes(p)[1], true);
    check('  y al terminarlo pasa al derecho', current(p) === '00101', current(p));
}
{
    const p = await open([routines, { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }]);
    check('si el historial no carga, el gris sale de la rutina', weightHints(p) === '22.5 | 22.5 | 22.5 | 22.5 |  |  | ' && repsHints(p) === '8-12 | 8-12 | 8-12 | 8-12 | 5 | 5 | 5');
}

console.log('== Guardar falla ==');
{
    const p = await open([routines, history(), { network: true }, created(600), history()]);
    await fire(p.el['session-btn'], 'click');
    p.tick(600_000);
    await fire(p.el['session-btn'], 'click');
    check('sin red: aviso, el botón pasa a "Guardar de nuevo" y la sesión sigue guardada con su fin',
        p.toasts().some(t => t.classes.includes('toast--error') && /Guardar de nuevo/.test(t.text))
        && p.el['session-btn'].textContent === 'Guardar de nuevo' && p.saved()?.endedAt === T0 + 600_000);
    check('  el botón vuelve a estar activo', p.el['session-btn'].disabled === false);
    p.tick(300_000);
    check('  la duración se queda parada en el fin (10:00), aunque pase el tiempo', p.el['session-time'].textContent === '10:00');
    await fire(p.el['session-btn'], 'click');
    check('reintentar manda el mismo fin, sin volver a confirmar', p.fetches[3]?.body?.endedAt === '2026-12-07T17:10:00.000Z' && p.confirms.length === 1, JSON.stringify(p.fetches[3]?.body));
    check('  y el mismo id: el servidor devuelve la sesión ya guardada en vez de duplicarla', V7.test(p.fetches[2]?.body?.id ?? '') && p.fetches[3]?.body?.id === p.fetches[2]?.body?.id, JSON.stringify(p.fetches[3]?.body));
    check('  y con el 201 se limpia', p.saved() === null && p.el['session-btn'].textContent === 'Iniciar rutina');
}
{
    const p = await open([routines, history(), { status: 400, json: { code: 'INVALID_INPUT', msg: 'x' } }]);
    await fire(p.el['session-btn'], 'click');
    p.tick(60_000);
    await fire(p.el['session-btn'], 'click');
    check('400 INVALID_INPUT: explica que la rutina cambió, las 6 horas o la hora del dispositivo, y la sesión se queda',
        p.toasts().some(t => t.classes.includes('toast--error') && /la rutina cambió mientras entrenabas/.test(t.text) && /6 horas/.test(t.text)) && p.saved()?.endedAt !== null);
    await fire(p.el['discard-btn'], 'click');
    check('  "Descartar sesión" (confirmado) la borra', p.saved() === null && p.el['session-btn'].textContent === 'Iniciar rutina' && p.el['discard-btn'].classList.contains('hidden'));
}
{
    const p = await open([routines, history(), { status: 404, json: { code: 'NOT_FOUND', msg: 'La rutina no existe.' } }]);
    await fire(p.el['session-btn'], 'click');
    p.tick(60_000);
    await fire(p.el['session-btn'], 'click');
    check('404 (la rutina se borró en otra pestaña): aviso y se puede descartar', p.toasts().some(t => t.classes.includes('toast--warning') && /ya no existe/.test(t.text)) && !p.el['discard-btn'].classList.contains('hidden'));
}

console.log('== Descartar y pantalla ==');
{
    const p = await open([routines, history()], { stored: { startedAt: T0, endedAt: null, restStartedAt: T0, done: ['0-0'] }, confirmAnswer: false });
    await fire(p.el['discard-btn'], 'click');
    check('si no se confirma "Descartar", todo sigue igual', p.saved()?.startedAt === T0 && boxes(p)[0].checked);
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await toggle(boxes(p)[0], true);
    await fire(p.el['discard-btn'], 'click');
    check('descartar una sesión en marcha: se borra, se desmarcan las series y se suelta la pantalla',
        p.saved() === null && !boxes(p)[0].checked && p.el['session-time'].textContent === 'Sin empezar' && p.lock.requests === 1 && p.lock.releases === 1);
    p.tick(30_000);
    check('  y el descanso vuelve a quedar parado en 0:00', p.el['rest-time'].textContent === '0:00' && p.el['rest-reset-btn'].textContent === 'Iniciar');
}
{
    const p = await open([routines, history()], { wakeLock: false });
    await fire(p.el['session-btn'], 'click');
    check('sin Wake Lock en el navegador, iniciar funciona igual', p.el['session-btn'].textContent === 'Terminar rutina' && p.saved()?.startedAt === T0);
}

console.log('== Sesión en curso en tu cuenta ==');
/** Una sesión en curso guardada en la cuenta (empezada en otro dispositivo a las 16:50, 10 min antes de T0). */
const OTHER_ID = '019b1c2e-0000-7000-8000-0000000000aa';
const serverSession = (o = {}) => ({
    id: OTHER_ID, routineId: 'id-torso', routineName: TORSO.name, startedAt: '2026-12-07T16:50:00Z', version: 3,
    completedSets: [
        { entry: 0, set: 1, side: null, exerciseId: 'e1', reps: 9, weightKg: 25 },
        { entry: 1, set: 0, side: null, exerciseId: 'e2', reps: null, weightKg: null },
    ], ...o,
});
const statusText = p => p.el['sync-status'].classList.contains('hidden') ? null : p.el['sync-status'].textContent;
const SAVED_TEXT = 'Guardada en tu cuenta: puedes seguirla en otro dispositivo.';
{
    const p = await open([routines, history()]);
    check('al cargar se pide la sesión en curso de la cuenta, con el access token',
        p.syncFetches.length === 1 && p.syncFetches[0].method === 'GET' && p.syncFetches[0].url === '/api/training/workouts/in-progress' && p.syncFetches[0].auth === 'Bearer token-de-prueba',
        JSON.stringify(p.syncFetches));
    check('  sin sesión empezada no hay estado de la sincronización ni se sube nada', statusText(p) === null && p.saves().length === 0);
    await toggle(boxes(p)[0], true);
    await p.runTimers();
    check('  marcar series sin "Iniciar rutina" tampoco sube nada (todavía no hay id)', p.saves().length === 0);

    await fire(p.el['session-btn'], 'click');
    check('"Iniciar rutina": "Guardando en tu cuenta…" y todavía no sale nada (espera un poco por si hay más cambios)',
        statusText(p) === 'Guardando en tu cuenta…' && p.saves().length === 0, statusText(p));
    await p.runTimers();
    const id = p.saved()?.id;
    check('  al rato sale POST …/in-progress/save con el id, la rutina, el inicio, sin versión y las series marcadas',
        p.saves().length === 1 && p.saves()[0].method === 'POST' && JSON.stringify(p.saves()[0].body) === JSON.stringify({
            id, routineId: 'id-torso', startedAt: '2026-12-07T17:00:00.000Z', version: null,
            completedSets: [{ entry: 0, set: 0, side: null, exerciseId: 'e1', reps: null, weightKg: 22.5 }],
        }), JSON.stringify(p.saves()[0]?.body));
    check('  se guarda la versión que dio el servidor (1), sin cambios pendientes, y lo dice',
        p.saved()?.version === 1 && p.saved()?.dirty === false && statusText(p) === SAVED_TEXT, `${JSON.stringify(p.saved())} ${statusText(p)}`);
    await typeReps(repsInputs(p)[0], '1');
    await typeReps(repsInputs(p)[0], '10');
    await toggle(boxes(p)[1], true);
    check('  cada cambio queda pendiente', p.saved()?.dirty === true && statusText(p) === 'Guardando en tu cuenta…' && p.saves().length === 1);
    await p.runTimers();
    check('  varios cambios seguidos salen en una sola subida, desde la versión 1',
        p.saves().length === 2 && p.saves()[1].body.version === 1
        && JSON.stringify(p.saves()[1].body.completedSets.map(c => [c.set, c.reps, c.weightKg])) === '[[0,10,22.5],[1,null,22.5]]', JSON.stringify(p.saves()[1]?.body));
    check('  y queda la versión 2', p.saved()?.version === 2 && p.server.inProgress?.version === 2 && statusText(p) === SAVED_TEXT);
    await fire(p.el['rest-reset-btn'], 'click');
    await p.runTimers();
    check('el descanso no se sube: reiniciarlo no deja nada pendiente', p.saves().length === 2 && p.saved()?.dirty === false);
    await fire(p.win, 'online');
    check('sin nada pendiente, volver la red no sube nada', p.saves().length === 2);
    check('"Guardada" no se pinta como aviso', !p.el['sync-status'].classList.contains('workout__sync--warning'));
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    await toggle(boxes(p)[0], true);
    await typeReps(repsInputs(p)[0], '200');
    await p.runTimers();
    check('con unas repeticiones en rojo no se sube nada y lo dice, como aviso',
        p.saves().length === 1 && statusText(p) === 'Sin sincronizar: corrige lo marcado en rojo.' && p.el['sync-status'].classList.contains('workout__sync--warning'), statusText(p));
    check('  "Guardando…" no es un aviso', (await typeReps(repsInputs(p)[0], ''), statusText(p) === 'Guardando en tu cuenta…' && !p.el['sync-status'].classList.contains('workout__sync--warning')));
    await typeReps(repsInputs(p)[0], '200');
    await typeReps(repsInputs(p)[0], '12');
    check('  corregidas, vuelve a "Guardando…"', statusText(p) === 'Guardando en tu cuenta…');
    await p.runTimers();
    check('  y se suben', p.saves().length === 2 && p.saves()[1].body.completedSets[0].reps === 12 && statusText(p) === SAVED_TEXT);
    await typeWeight(weightInputs(p)[0], '0');
    await p.runTimers();
    check('  un peso en rojo tampoco deja subir', p.saves().length === 2 && statusText(p) === 'Sin sincronizar: corrige lo marcado en rojo.');
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    p.server.offline = true;
    await toggle(boxes(p)[0], true);
    await p.runTimers();
    check('sin red: lo dice y el cambio sigue pendiente en el dispositivo',
        p.saves().length === 2 && statusText(p) === 'Sin conexión: se guardará en tu cuenta cuando vuelva.' && p.saved()?.dirty === true, statusText(p));
    check('  y programa otro intento más tarde (30 s)', [...p.timers.values()].some(t => t.ms === 30_000));
    p.server.offline = false;
    await p.runTimers(30_000);
    check('  cuando vuelve la red, el intento lo sube', p.server.inProgress?.version === 2 && p.saved()?.dirty === false && statusText(p) === SAVED_TEXT, statusText(p));
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    p.server.offline = true;
    await p.runTimers();
    p.server.offline = false;
    await fire(p.win, 'online');
    check('el evento "online" del navegador sube lo pendiente sin esperar', p.server.inProgress?.version === 1 && p.saved()?.dirty === false);
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    p.server.failNext = { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } };
    await p.runTimers();
    check('un 500 al subir: "el servidor no aceptó la sesión" y se reintenta más tarde',
        statusText(p) === 'Sin sincronizar: el servidor no aceptó la sesión.' && [...p.timers.values()].some(t => t.ms === 30_000), statusText(p));
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    p.server.failNext = { status: 400, json: { code: 'INVALID_INPUT', msg: 'x' } };
    await p.runTimers();
    check('un 400 al subir no se reintenta solo (no cambiará): espera al siguiente cambio',
        statusText(p) === 'Sin sincronizar: el servidor no aceptó la sesión.' && ![...p.timers.values()].some(t => t.ms === 30_000), statusText(p));
}
{
    const stored = { id: OTHER_ID, startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'], version: 2, dirty: true };
    const p = await open([routines, history()], { stored, server: { offline: true } });
    check('sin red al abrir, con cambios pendientes: lo dice y lo intenta más tarde',
        statusText(p) === 'Sin conexión: se guardará en tu cuenta cuando vuelva.' && [...p.timers.values()].some(t => t.ms === 30_000) && p.saved()?.startedAt === T0 - 600_000, statusText(p));
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    let arrive;
    p.server.gate = new Promise(resolve => { arrive = resolve; });
    await toggle(boxes(p)[0], true);
    const [[, upload]] = [...p.timers].filter(([, t]) => t.ms === 1500);
    await quiet(async () => {
        upload.fn();
        await settle();
        await toggle(boxes(p)[1], true);
        // La red vuelve mientras sube: no sale otra a la vez.
        for (const fn of p.win.listeners.online ?? []) fn();
        await settle();
    });
    check('mientras una subida va en camino no sale otra', p.saves().length === 2, String(p.saves().length));
    p.server.gate = null;
    arrive();
    await quiet(settle);
    check('  lo cambiado mientras subía sigue pendiente', p.saved()?.dirty === true && p.saved()?.version === 2);
    await p.runTimers();
    check('  y se sube después, desde la versión que dio la anterior', p.saves().length === 3 && p.saves()[2].body.version === 2 && p.saves()[2].body.completedSets.length === 2 && p.saved()?.dirty === false);
}

console.log('== Retomar en otro dispositivo ==');
{
    const p = await open([routines, history()], { server: { inProgress: serverSession() } });
    check('sin nada en este dispositivo, se retoma la de la cuenta: inicio, series, repeticiones y peso',
        p.el['session-btn'].textContent === 'Terminar rutina' && p.el['session-time'].textContent === '10:00'
        && boxes(p).map(b => b.checked ? 1 : 0).join('') === '0100100' && repsInputs(p)[1].value === '9' && weightInputs(p)[1].value === '25'
        && weightInputs(p)[4].value === '', `${p.el['session-time'].textContent} ${boxes(p).map(b => b.checked ? 1 : 0).join('')}`);
    check('  se queda con su id y su versión, sin nada pendiente y sin subir nada',
        p.saved()?.id === OTHER_ID && p.saved()?.version === 3 && p.saved()?.dirty === false && p.saves().length === 0 && statusText(p) === SAVED_TEXT);
    check('  avisa de que la retomas y pide que la pantalla no se apague', p.toasts().some(t => t.classes.includes('toast--success') && /Retomas/.test(t.text)) && p.lock.requests === 1);
    await toggle(boxes(p)[0], true);
    await p.runTimers();
    check('  al seguir, sube desde la versión 3', p.saves().length === 1 && p.saves()[0].body.version === 3 && p.saves()[0].body.id === OTHER_ID && p.server.inProgress.version === 4);
}
{
    const stored = { id: OTHER_ID, startedAt: Date.parse('2026-12-07T16:50:00Z'), endedAt: null, restStartedAt: T0 - 20_000, done: ['0-1', '1-0'], reps: { '0-1': '9' }, weights: { '0-1': '25' }, version: 3, dirty: false };
    const p = await open([routines, history()], { stored, server: { inProgress: serverSession() } });
    check('la misma sesión y la misma versión, sin cambios: ni aviso ni subida', p.toasts().length === 0 && p.saves().length === 0 && p.el['rest-time'].textContent === '0:20');
}
{
    const stored = { id: OTHER_ID, startedAt: Date.parse('2026-12-07T16:50:00Z'), endedAt: null, restStartedAt: null, done: ['0-1', '1-0', '0-2'], reps: {}, weights: {}, version: 3, dirty: true };
    const p = await open([routines, history()], { stored, server: { inProgress: serverSession() } });
    await p.runTimers();
    check('la misma versión con cambios sin subir (se cerró sin red): se suben', p.saves().length === 1 && p.saves()[0].body.version === 3 && p.saves()[0].body.completedSets.length === 3 && p.toasts().length === 0);
}
{
    const stored = { id: OTHER_ID, startedAt: Date.parse('2026-12-07T16:50:00Z'), endedAt: null, restStartedAt: T0 - 20_000, done: ['0-0'], reps: { '0-0': '7' }, weights: {}, version: 2, dirty: true };
    const p = await open([routines, history()], { stored, server: { inProgress: serverSession() } });
    check('otro dispositivo la siguió (versión 3 frente a 2): manda la de la cuenta, aunque aquí hubiera cambios, y avisa',
        boxes(p).map(b => b.checked ? 1 : 0).join('') === '0100100' && p.saved()?.version === 3 && p.saved()?.dirty === false && !('0-0' in p.saved().reps)
        && p.toasts().some(t => t.classes.includes('toast--warning') && /otro dispositivo/.test(t.text)), JSON.stringify(p.saved()));
    check('  el descanso es de este dispositivo: sigue corriendo', p.el['rest-time'].textContent === '0:20');
    await p.runTimers();
    check('  y no se sube nada', p.saves().length === 0);
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    // Otro dispositivo la sigue: en la cuenta queda la versión 2 con otra serie marcada.
    p.server.inProgress = { ...p.server.inProgress, version: 2, completedSets: [{ entry: 0, set: 3, side: null, exerciseId: 'e1', reps: 6, weightKg: 30 }] };
    await toggle(boxes(p)[0], true);
    await p.runTimers();
    check('al subir desde una versión vieja (409 WORKOUT_CONFLICT): se pide la de la cuenta y se carga',
        p.saves().length === 2 && p.syncFetches.at(-1).method === 'GET' && boxes(p).map(b => b.checked ? 1 : 0).join('') === '0001000'
        && weightInputs(p)[3].value === '30' && p.saved()?.version === 2 && p.saved()?.dirty === false, boxes(p).map(b => b.checked ? 1 : 0).join(''));
    check('  avisa de que cambió en otro dispositivo', p.toasts().some(t => t.classes.includes('toast--warning') && /otro dispositivo/.test(t.text)));
}
{
    const p = await open([routines, history(), history([W('id-torso', 600)])]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    p.server.finished.add(p.saved().id);
    p.server.inProgress = null;
    await toggle(boxes(p)[0], true);
    await p.runTimers();
    check('si ya se terminó en otro dispositivo (409 WORKOUT_FINISHED): se borra de aquí, avisa y recarga las últimas sesiones',
        p.saved() === null && p.el['session-btn'].textContent === 'Iniciar rutina' && boxes(p).every(b => !b.checked)
        && p.toasts().some(t => /ya se terminó en otro dispositivo/.test(t.text)) && p.el['history-list'].children.length === 1 && statusText(p) === null);
}
{
    const stored = { id: OTHER_ID, startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'], version: 2, dirty: false };
    const p = await open([routines, history()], { stored });
    check('subida antes y ya no está en la cuenta: se terminó o se descartó en otro dispositivo; se borra de aquí y avisa',
        p.saved() === null && p.el['session-btn'].textContent === 'Iniciar rutina' && p.toasts().some(t => /se terminó o se descartó en otro dispositivo/.test(t.text)));
}
{
    const stored = { startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'] };
    const p = await open([routines, history()], { stored });
    await p.runTimers();
    check('una empezada antes de la sincronización (sin versión) y nada en la cuenta: se sube como nueva',
        p.saves().length === 1 && p.saves()[0].body.version === null && p.saves()[0].body.id === p.saved()?.id && p.saved()?.version === 1);
}
{
    const stored = { id: OTHER_ID, startedAt: T0 - 600_000, endedAt: T0 - 60_000, restStartedAt: null, done: ['0-0'], version: 2, dirty: false };
    const p = await open([routines, history()], { stored, server: { inProgress: serverSession({ version: 5 }) } });
    check('una terminada aquí que falta guardar no se toca al cargar: la decide "Guardar de nuevo"',
        p.saved()?.endedAt === T0 - 60_000 && p.el['session-btn'].textContent === 'Guardar de nuevo' && p.saved()?.version === 2 && statusText(p) === null);
}

{
    const p = await open([routines, history()], { server: { inProgress: serverSession({ version: '3' }) } });
    check('una sesión en curso que no tiene la forma esperada no se toca', p.saved() === null && p.el['session-btn'].textContent === 'Iniciar rutina' && p.toasts().length === 0);
}
{
    const stored = { id: OTHER_ID, startedAt: T0 - 600_000, endedAt: T0 - 60_000, restStartedAt: null, done: ['0-0'], version: 2, dirty: false };
    const p = await open([routines, history()], { stored });
    check('una terminada aquí y pendiente de guardar tampoco se borra porque no esté en la cuenta', p.saved()?.endedAt === T0 - 60_000 && p.el['session-btn'].textContent === 'Guardar de nuevo');
}
{
    const unilateral = serverSession({ completedSets: [
        { entry: 0, set: 0, side: 'left', exerciseId: 'e3', reps: 10, weightKg: 12 },
        { entry: 0, set: 0, side: 'right', exerciseId: 'e3', reps: 9, weightKg: 12 },
    ] });
    const p = await open([ok('routines', [BRAZO]), history()], { server: { inProgress: unilateral } });
    check('al retomar un unilateral, cada lado va a su casilla', boxes(p).map(b => b.checked ? 1 : 0).join('') === '10100' && repsInputs(p)[2].value === '9'
        && JSON.stringify(p.saved()?.done) === '["0-0-L","0-0-R"]', JSON.stringify(p.saved()?.done));
}
{
    // La rutina tiene 4 series de press: la serie 9 ya no tiene casilla (la rutina cambió después de marcarla).
    const p = await open([routines, history()], { server: { inProgress: serverSession({ completedSets: [
        { entry: 0, set: 1, side: null, exerciseId: 'e1', reps: 9, weightKg: 25 }, { entry: 0, set: 9, side: null, exerciseId: 'e1', reps: 5, weightKg: null },
    ] }) } });
    check('al retomar, las marcas que ya no tienen casilla se quitan', JSON.stringify(p.saved()?.done) === '["0-1"]' && p.saved()?.dirty === true, JSON.stringify(p.saved()));
    await p.runTimers();
    check('  y eso se sube', p.saves().length === 1 && p.saves()[0].body.version === 3 && p.saves()[0].body.completedSets.length === 1, JSON.stringify(p.saves()));
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    let arrive;
    p.server.gate = new Promise(resolve => { arrive = resolve; });
    await toggle(boxes(p)[0], true);
    const [[, upload]] = [...p.timers].filter(([, t]) => t.ms === 1500);
    await quiet(async () => {
        upload.fn();
        await settle();
        // Mientras la respuesta viene en camino, otro dispositivo descarta esta y empieza otra de la misma rutina.
        p.server.inProgress = serverSession({ version: 1 });
        p.server.gate = null;
        p.doc.visibilityState = 'visible';
        for (const fn of p.doc.listeners.visibilitychange ?? []) await fn();
        arrive();
        await settle();
    });
    check('la respuesta que llega de una sesión que ya se cambió por otra no se aplica a la nueva',
        p.saved()?.id === OTHER_ID && p.saved()?.version === 1, JSON.stringify(p.saved()));
}

console.log('== Otra rutina en curso ==');
{
    const other = serverSession({ routineId: 'id-otra', routineName: 'Pierna' });
    const p = await open([routines, history()], { server: { inProgress: other } });
    check('si en la cuenta hay una sesión en curso de otra rutina, se avisa con su nombre como texto y un enlace a ella',
        !p.el['other-session'].classList.contains('hidden') && /«Pierna»/.test(p.el['other-session-text'].textContent)
        && p.el['other-session-link'].href === 'workout.html#id-otra', p.el['other-session-text'].textContent);
    check('  esta rutina no se retoma ni se toca', p.el['session-btn'].textContent === 'Iniciar rutina' && boxes(p).every(b => !b.checked));
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    check('  se puede empezar aquí, pero no se sube y lo dice', p.saves().length === 0 && statusText(p) === 'Sin sincronizar: tienes otra sesión en curso.', statusText(p));
    await fire(p.el['other-session-discard'], 'click');
    check('  "Descartar esa sesión" pregunta y manda POST …/in-progress/discard con su id',
        p.confirms.some(c => /«Pierna»/.test(c)) && JSON.stringify(p.syncFetches.find(f => f.url.endsWith('/discard'))?.body) === JSON.stringify({ id: OTHER_ID }));
    await p.runTimers();
    check('  descartada: el aviso se va y esta ya se sube', p.el['other-session'].classList.contains('hidden') && p.saves().length === 1 && p.server.inProgress?.routineId === 'id-torso' && statusText(p) === SAVED_TEXT);
}
{
    const p = await open([routines, history()], { server: { inProgress: serverSession({ routineId: 'id-otra', routineName: 'Pierna' }) }, confirmAnswer: false });
    await fire(p.el['other-session-discard'], 'click');
    check('si no se confirma, no se descarta', !p.syncFetches.some(f => f.url.endsWith('/discard')) && !p.el['other-session'].classList.contains('hidden'));
}
{
    const p = await open([routines, history()], { server: { inProgress: serverSession({ routineId: 'id-otra', routineName: 'Pierna' }) } });
    p.server.offline = true;
    await fire(p.el['other-session-discard'], 'click');
    check('sin red al descartarla: avisa y el aviso de la otra sigue', p.toasts().some(t => t.classes.includes('toast--error')) && !p.el['other-session'].classList.contains('hidden'));
}
{
    const stored = { id: '019b1c2e-0000-7000-8000-0000000000bb', startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: ['0-0'], version: 4, dirty: false };
    const p = await open([routines, history()], { stored, server: { inProgress: serverSession({ routineId: 'id-otra', routineName: 'Pierna' }) } });
    check('si esta se había subido y en la cuenta ya hay otra: esta se terminó o descartó en otro dispositivo; se borra y se avisa de la otra',
        p.saved() === null && p.toasts().some(t => /se terminó o se descartó en otro dispositivo/.test(t.text)) && !p.el['other-session'].classList.contains('hidden'));
}

console.log('== Descartar y terminar con la cuenta ==');
{
    const p = await open([routines, history(), created(600), history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    const id = p.saved().id;
    await toggle(boxes(p)[0], true);
    p.server.finished.add(id);
    let arrive;
    p.server.gate = new Promise(resolve => { arrive = resolve; });
    const [[, upload]] = [...p.timers].filter(([, t]) => t.ms === 1500);
    p.tick(600_000);
    await quiet(async () => {
        upload.fn();
        const finishing = Promise.all((p.el['session-btn'].listeners.click ?? []).map(fn => fn({})));
        await settle();
        p.server.gate = null;
        arrive();
        await finishing;
        await settle();
    });
    check('si se pulsa "Terminar" mientras sube, lo que responda la subida no borra la sesión antes de terminarla',
        p.fetches[2]?.body?.id === id && p.saved() === null, JSON.stringify(p.fetches[2]?.body));
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    await toggle(boxes(p)[0], true);
    p.server.offline = true;
    await fire(p.el['discard-btn'], 'click');
    p.server.offline = false;
    await p.runTimers();
    check('si descartar falla, lo que estaba pendiente se sigue subiendo', p.saves().length === 2 && p.saved()?.dirty === false);
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    const id = p.saved().id;
    await fire(p.el['discard-btn'], 'click');
    check('descartar una subida la descarta también en la cuenta', JSON.stringify(p.syncFetches.at(-1)?.body) === JSON.stringify({ id }) && p.server.inProgress === null && p.saved() === null && statusText(p) === null);
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    p.server.offline = true;
    await fire(p.el['discard-btn'], 'click');
    check('sin red, una subida no se descarta: avisa y sigue en marcha', p.toasts().some(t => t.classes.includes('toast--error') && /descartar/.test(t.text)) && p.saved()?.startedAt === T0);
}
{
    const p = await open([routines, history()]);
    await fire(p.el['session-btn'], 'click');
    p.server.offline = true;
    await fire(p.el['discard-btn'], 'click');
    check('sin red, una que nunca se subió sí se descarta aquí', p.saved() === null && p.el['session-btn'].textContent === 'Iniciar rutina');
    check('  y lo pendiente ya no se sube', (await p.runTimers(), p.saves().length === 0));
}
{
    const p = await open([routines, history(), created(600), history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    await toggle(boxes(p)[0], true);
    p.tick(600_000);
    await fire(p.el['session-btn'], 'click');
    check('terminar manda la versión de la última subida y las series de ahora, sin esperar a subirlas',
        p.fetches[2]?.body?.version === 1 && p.fetches[2].body.completedSets.length === 1 && p.saves().length === 1, JSON.stringify(p.fetches[2]?.body));
    await p.runTimers();
    check('  con el 201 no queda nada pendiente de subir, ni en la cuenta', p.saves().length === 1 && p.server.inProgress === null && statusText(p) === null);
}
{
    const conflict = { status: 409, json: { code: 'WORKOUT_CONFLICT', msg: 'La sesión en curso cambió en otro dispositivo.', data: null } };
    const p = await open([routines, history(), conflict]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    p.server.inProgress = { ...p.server.inProgress, version: 2, completedSets: [{ entry: 1, set: 2, side: null, exerciseId: 'e2', reps: 5, weightKg: null }] };
    p.tick(600_000);
    await fire(p.el['session-btn'], 'click');
    check('terminar con 409 WORKOUT_CONFLICT: carga la de la cuenta, vuelve a estar en marcha y pide terminarla otra vez',
        p.el['session-btn'].textContent === 'Terminar rutina' && p.saved()?.endedAt === null && p.saved()?.version === 2
        && boxes(p).map(b => b.checked ? 1 : 0).join('') === '0000001' && p.toasts().some(t => /vuelve a terminarla/.test(t.text)), JSON.stringify(p.saved()));
    check('  y la pantalla vuelve a quedarse encendida', p.lock.requests === 2);
}
{
    const p = await open([routines, history()], { server: { inProgress: null } });
    p.server.inProgress = serverSession();
    p.doc.visibilityState = 'visible';
    await fire(p.doc, 'visibilitychange');
    check('al volver a la pestaña se mira otra vez la cuenta: retoma lo que se empezó en otro dispositivo',
        p.syncFetches.filter(f => f.method === 'GET').length === 2 && p.saved()?.id === OTHER_ID && p.el['session-btn'].textContent === 'Terminar rutina');
}
for (const [name, extra] of [['la versión como texto', { version: '2' }], ['la versión 0', { version: 0 }], ['dirty que no es booleano', { dirty: 'sí' }]]) {
    // Sin empezar: así nada más la borraría (empezada y con versión, la borraría también no estar en la cuenta).
    const p = await open([routines, history()], { stored: { startedAt: null, endedAt: null, restStartedAt: null, done: ['0-0'], ...extra } });
    check(`lo guardado no vale (${name}): se descarta`, p.saved() === null && p.el['session-btn'].textContent === 'Iniciar rutina');
}
{
    const p = await open([routines, history(), created(600), history()]);
    await fire(p.el['session-btn'], 'click');
    await p.runTimers();
    await toggle(boxes(p)[0], true);
    let arrive;
    p.server.gate = new Promise(resolve => { arrive = resolve; });
    const [[, upload]] = [...p.timers].filter(([, t]) => t.ms === 1500);
    p.tick(600_000);
    // Un solo quiet() para todo: dos superpuestos dejarían console.log apagado al terminar.
    let waited;
    await quiet(async () => {
        upload.fn();
        const finishing = Promise.all((p.el['session-btn'].listeners.click ?? []).map(fn => fn({})));
        await settle();
        waited = p.fetches.length === 2;
        p.server.gate = null;
        arrive();
        await finishing;
        await settle();
    });
    check('terminar mientras una subida va en camino espera su respuesta', waited);
    check('  y manda la versión que dio esa subida (2), no la de antes', p.fetches[2]?.body?.version === 2 && p.saved() === null, JSON.stringify(p.fetches[2]?.body));
}
check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));

finish();
