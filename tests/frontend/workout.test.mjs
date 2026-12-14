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
    'routine-name', 'entry-list', 'history-list', 'history-empty'];
const KEY = 'workoutJKApp:id-torso';
/** La regla del servidor para el id de una sesión (UUIDv7::fromString). */
const V7 = /^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;
const T0 = Date.UTC(2026, 11, 7, 17, 0, 0);

/** El reloj falso: Date.now() devuelve esto, y tick() ejecuta lo que la página programó con setInterval. */
let clock = T0;
Date.now = () => clock;

/**
 * Abre la página con una sesión de la app ya guardada, el hash dado y esas respuestas del servidor, en orden.
 * `stored`: lo que ya había en localStorage para la rutina (una sesión de antes de recargar).
 */
async function open(responses, { hash = '#id-torso', stored, confirmAnswer = true, wakeLock = true } = {}) {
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
    globalThis.setTimeout = () => 0; globalThis.clearTimeout = () => {};
    globalThis.setInterval = fn => { intervals.push(fn); return intervals.length; };
    const fakeLock = {
        request: async () => {
            lock.requests++;
            return { release: async () => { lock.releases++; }, addEventListener: (type, fn) => { if (type === 'release') lock.onRelease.push(fn); } };
        },
    };
    Object.defineProperty(globalThis, 'navigator', { value: wakeLock ? { wakeLock: fakeLock } : {}, configurable: true, writable: true });
    globalThis.fetch = async (url, config) => {
        fetches.push({ url, method: config.method, body: config.body ? JSON.parse(config.body) : null, auth: config.headers.Authorization });
        const r = responses.shift() ?? { status: 500, json: { code: 'SERVER_ERROR', msg: 'sin respuesta preparada' } };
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
    return { el: byId, win, doc, fetches, confirms, toasts, tick, saved, lock, intervals, now: () => clock };
}

async function settle() { for (let i = 0; i < 20; i++) await new Promise(r => setImmediate(r)); }
async function fire(target, type, ev = {}) { await quiet(async () => { for (const fn of target.listeners[type] ?? []) await fn(ev); }); await quiet(settle); }

const ok = (key, items) => ({ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { [key]: items } } });
const created = seconds => ({ status: 201, json: { code: null, msg: 'Sesión guardada.', data: { workout: { id: 'w-new', routineId: 'id-torso', durationSeconds: seconds } } } });
const cards = p => p.el['entry-list'].children;
const part = (card, cls) => card.children.find(c => c.classList.contains(cls));
/** Las series de todas las tarjetas, en orden: cada una es una fila con la casilla (en su label), las repeticiones y el peso. */
const rows = p => cards(p).flatMap(card => part(card, 'workout__sets').children);
const boxes = p => rows(p).map(row => row.children[0].children[0]);
const setText = row => row.children[0].children[1].textContent;
const repsInputs = p => rows(p).map(row => row.children[1]);
const weightInputs = p => rows(p).map(row => row.children[2]);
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
        p.fetches.map(f => `${f.method} ${f.url} ${f.auth}`).join('|') === 'GET http://localhost:8000/training/routines Bearer token-de-prueba|GET http://localhost:8000/training/workouts Bearer token-de-prueba',
        JSON.stringify(p.fetches));
    check('la rutina del hash se pinta, con su nombre como texto', !p.el['workout'].classList.contains('hidden') && p.el['routine-name'].textContent === TORSO.name);
    check('  una tarjeta por ejercicio, con "series × reps · peso"', cards(p).length === 2
        && part(cards(p)[0], 'workout__detail').textContent === '4 × 8-12 repeticiones · 22,5 kg'
        && part(cards(p)[1], 'workout__detail').textContent === '3 × 5 repeticiones · peso corporal');
    check('  el enlace https con noopener noreferrer; el javascript: no se pinta',
        part(cards(p)[0], 'exercise__link')?.rel === 'noopener noreferrer' && part(cards(p)[1], 'exercise__link') === undefined);
    check('  una casilla por serie (4 + 3), sin marcar, nombradas por serie y ejercicio',
        boxes(p).length === 7 && boxes(p).every(b => b.type === 'checkbox' && !b.checked)
        && boxes(p)[5].attrs['aria-label'] === 'Serie 2 de Dominadas' && setText(rows(p)[5]) === 'Serie 2', boxes(p)[5]?.attrs['aria-label']);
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
        post?.method === 'POST' && post.url === 'http://localhost:8000/training/workouts/create'
        && JSON.stringify(post.body) === JSON.stringify({
            id, routineId: 'id-torso', startedAt: '2026-12-07T17:00:00.000Z', endedAt: '2026-12-07T17:52:10.000Z', version: null,
            completedSets: [{ entry: 0, set: 0, side: null, exerciseId: 'e1', reps: null, weightKg: 22.5 }],
        }),
        JSON.stringify(post?.body));
    check('  201: aviso con la duración y vuelve a "Iniciar rutina"', p.toasts().some(t => t.classes.includes('toast--success') && t.text.includes('52:10')) && p.el['session-btn'].textContent === 'Iniciar rutina');
    check('  se borra lo guardado, se desmarcan las series y se suelta la pantalla', p.saved() === null && boxes(p).every(b => !b.checked) && p.lock.releases === 1);
    p.tick(30_000);
    check('  y el descanso vuelve a quedar parado en 0:00', p.el['rest-time'].textContent === '0:00' && p.el['rest-reset-btn'].textContent === 'Iniciar');
    check('  y se recargan las últimas sesiones', p.fetches[3]?.url === 'http://localhost:8000/training/workouts' && p.el['history-list'].children.length === 1);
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
    const p = await open([routines, history()], { stored: { id: 'no-es-un-uuid', startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: [] } });
    check('  un id guardado que no es un UUIDv7 se cambia por uno nuevo', V7.test(p.saved()?.id ?? '') && p.saved()?.startedAt === T0 - 600_000, JSON.stringify(p.saved()));
}
{
    const id = '019b1c2e-0000-7000-8000-000000000001';
    const p = await open([routines, history()], { stored: { id, startedAt: T0 - 600_000, endedAt: null, restStartedAt: null, done: [] } });
    check('  uno válido se conserva', p.saved()?.id === id, JSON.stringify(p.saved()));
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
    check('  2 series por lado pintan 4 casillas, en pares izquierda/derecha; el bilateral, 1',
        rows(p).map(setText).join(' | ') === 'Serie 1 · izquierda | Serie 1 · derecha | Serie 2 · izquierda | Serie 2 · derecha | Serie 1',
        rows(p).map(setText).join(' | '));
    check('  cada casilla se nombra con la serie, el lado y el ejercicio',
        boxes(p)[1].attrs['aria-label'] === 'Serie 1, lado derecho, de Curl a una mano' && boxes(p)[2].attrs['aria-label'] === 'Serie 2, lado izquierdo, de Curl a una mano', boxes(p)[1].attrs['aria-label']);
    check('  y sus repeticiones también', repsInputs(p)[1].attrs['aria-label'] === 'Repeticiones de la serie 1, lado derecho, de Curl a una mano', repsInputs(p)[1].attrs['aria-label']);
    p.tick(5_000);
    await toggle(boxes(p)[1], true);
    p.tick(10_000);
    check('marcar un lado lo guarda con su lado ("0-0-R") y pone el descanso en marcha',
        JSON.stringify(p.saved()?.done) === '["0-0-R"]' && p.el['rest-time'].textContent === '0:10' && rows(p)[1].classList.contains('workout__set--done') && !rows(p)[0].classList.contains('workout__set--done'),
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
        JSON.stringify(p.saved()?.done) === '["0-1-L","1-0"]' && boxes(p).map(b => b.checked ? 1 : 0).join('') === '00101',
        JSON.stringify(p.saved()?.done));
    check('  con sus repeticiones: las de las que se quitan, también', JSON.stringify(p.saved()?.reps) === '{"0-1-L":"9"}' && repsInputs(p)[2].value === '9', JSON.stringify(p.saved()?.reps));
    check('  y con sus pesos', JSON.stringify(p.saved()?.weights) === '{"0-1-L":"12.5"}' && weightInputs(p)[2].value === '12.5', JSON.stringify(p.saved()?.weights));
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
    await toggle(boxes(p)[0], true);
    await typeWeight(weightInputs(p)[0], '12');
    await toggle(boxes(p)[1], true);
    check('en un unilateral, el otro lado sale con el peso del lado que acabas de hacer', weightInputs(p)[0].value === '12' && weightInputs(p)[1].value === '12', weightInputs(p)[1].value);
    await toggle(boxes(p)[1], false);
    await toggle(boxes(p)[0], false);
    await toggle(boxes(p)[2], true);
    check('  sin ninguna marcada de ese ejercicio, vuelve al de la rutina (10 kg)', weightInputs(p)[2].value === '10', weightInputs(p)[2].value);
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

finish();
