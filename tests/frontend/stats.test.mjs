// Recorre la página "Estadísticas" con un navegador de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/stats.test.mjs`.
// Prueba qué petición sale (con la zona horaria del navegador), qué se pinta con cada respuesta y la vuelta a UTC
// cuando el servidor no reconoce la zona; no prueba el CSS ni el DOM real. La sección de progreso por ejercicio, que
// se pide a la vez, tiene su propio test (progress.test.mjs): aquí solo responde una lista vacía.
import { check, finish, importFresh, quiet } from './support/harness.mjs';

let innerHtmlWrites = 0;
let all = [];
class FakeElement {
    constructor(tag) {
        this.tagName = tag; this.id = ''; this.textContent = ''; this.innerText = '';
        this.children = []; this.listeners = {}; this.removed = false; this.attrs = {};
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
    append(...els) { this.children.push(...els); }
    replaceChildren(...els) { this.children = els; }
    setAttribute(k, v) { this.attrs[k] = String(v); }
}

const PAGE_IDS = ['stats-zone', 'empty-msg', 'stats-list', 'progress', 'progress-empty', 'progress-list'];
const realIntl = globalThis.Intl;

/**
 * Abre la página con una sesión ya guardada y esas respuestas del servidor, en orden. `zone` es lo que dice el
 * navegador (Intl); 'none' imita uno que no la da (undefined) y 'throw' uno en el que Intl falla. Sin
 * `profileCopy`, la primera respuesta es la de /auth/me. La petición del progreso no gasta respuestas de la lista
 * ni cuenta en `fetches`: se contesta con `progress` y se anota en `progressFetches`, porque sale a la vez que la de
 * las estadísticas y su orden respecto a ella no es parte de lo que se prueba aquí.
 */
async function open(responses, { zone = 'America/Mexico_City', profileCopy = true, progress = PROGRESS_EMPTY } = {}) {
    all = []; innerHtmlWrites = 0;
    const byId = {};
    for (const id of PAGE_IDS) { const el = new FakeElement('x'); el.id = id; byId[id] = el; }
    byId['empty-msg'].classList.add('hidden');
    byId['stats-list'].classList.add('hidden');
    const body = new FakeElement('body');
    const fetches = [];
    const progressFetches = [];
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    const win = {
        location: { replace(url) { this.replaced = url; } },
        document: {
            getElementById: id => all.find(e => e.id === id && !e.removed) ?? null,
            getElementsByTagName: tag => tag === 'body' ? [body] : [],
            createElement: tag => new FakeElement(tag),
        },
        customElements: { define() {} },
        sessionStorage: store(), localStorage: store(),
    };
    win.sessionStorage.setItem('accessTokenJkApp', 'token-de-prueba');
    // Sin la copia del perfil, me() pregunta a /auth/me antes de nada.
    if (profileCopy) win.localStorage.setItem('profileJKApp', JSON.stringify({ saved_at: Date.now(), profile: { userName: 'Ana' } }));
    globalThis.window = win; globalThis.document = win.document;
    globalThis.sessionStorage = win.sessionStorage; globalThis.localStorage = win.localStorage;
    globalThis.HTMLElement ??= class {};
    globalThis.setTimeout = () => 0; globalThis.clearTimeout = () => {};
    globalThis.Intl = { DateTimeFormat: () => ({ resolvedOptions: () => {
        if (zone === 'throw') throw new RangeError('sin datos de zonas');
        return { timeZone: zone === 'none' ? undefined : zone };
    } }) };
    globalThis.fetch = async (url, config) => {
        if (url.endsWith('/training/exercise-progress')) {
            progressFetches.push({ url, method: config.method });
            return { ok: progress.status === 200, status: progress.status, json: async () => progress.json };
        }
        fetches.push({ url, method: config.method, body: config.body ?? null, auth: config.headers.Authorization });
        const r = responses.shift() ?? { status: 500, json: { code: 'SERVER_ERROR', msg: 'sin respuesta preparada' } };
        if (r.network) throw new Error('Failed to fetch');
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    try {
        await importFresh('frontend/Training/Stats/stats.js');
        await settle();
    } finally {
        globalThis.Intl = realIntl;
    }
    const toasts = () => body.children.filter(c => !c.removed).map(t => ({ classes: ['toast--error', 'toast--warning'].filter(c => t.classList.contains(c)), text: t.children[0]?.innerText }));
    return { el: byId, fetches, progressFetches, toasts };
}

async function settle() { await quiet(async () => { for (let i = 0; i < 10; i++) await new Promise(r => setImmediate(r)); }); }

const ok = (stats) => ({ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { stats } } });
const PROGRESS_EMPTY = { status: 200, json: { status: 'success', code: null, msg: 'ok', data: { exercises: [] } } };
const STATS = {
    timeZone: 'America/Mexico_City', totalWorkouts: 12, workoutsThisWeek: 2, weeklyAverage: 1.75,
    averageDurationSeconds: 3120, setsDone: 140, setsPlanned: 160, currentStreakWeeks: 3, bestStreakWeeks: 5,
};
const cards = p => p.el['stats-list'].children;
const part = (card, cls) => card?.children.find(c => c.classList.contains(cls));
/** Cada tarjeta como "Etiqueta: valor (detalle)". */
const read = p => cards(p).map(c => `${part(c, 'stat__label')?.textContent}: ${part(c, 'stat__value')?.textContent}` + (part(c, 'stat__detail') ? ` (${part(c, 'stat__detail').textContent})` : ''));
const card = (p, label) => read(p).find(t => t.startsWith(label + ':'));

console.log('== Cargar las estadísticas ==');
{
    const p = await open([ok(STATS)]);
    check('sale GET /training/stats con la zona del navegador en la query y el access token',
        p.fetches.length === 1 && p.fetches[0].method === 'GET' && p.fetches[0].auth === 'Bearer token-de-prueba'
        && p.fetches[0].url === 'http://localhost:8000/training/stats?timeZone=America%2FMexico_City', JSON.stringify(p.fetches));
    check('  sin cuerpo', p.fetches[0].body === null);
    check('a la vez sale una sola petición del progreso por ejercicio', p.progressFetches.length === 1, JSON.stringify(p.progressFetches));
    check('se pintan las siete tarjetas, en orden', JSON.stringify(read(p).map(t => t.split(':')[0])) === JSON.stringify(
        ['Racha actual', 'Mejor racha', 'Esta semana', 'Media semanal', 'Duración media', 'Series hechas', 'Sesiones en total']), JSON.stringify(read(p)));
    check('racha actual en semanas, y ya cuenta esta semana', card(p, 'Racha actual') === 'Racha actual: 3 semanas (Esta semana ya cuenta)', card(p, 'Racha actual'));
    check('mejor racha', card(p, 'Mejor racha') === 'Mejor racha: 5 semanas', card(p, 'Mejor racha'));
    check('sesiones de esta semana', card(p, 'Esta semana') === 'Esta semana: 2 sesiones', card(p, 'Esta semana'));
    check('media semanal con coma decimal', card(p, 'Media semanal') === 'Media semanal: 1,75 sesiones (en las 4 últimas semanas completas)', card(p, 'Media semanal'));
    check('duración media en minutos', card(p, 'Duración media') === 'Duración media: 52 min', card(p, 'Duración media'));
    check('series hechas en porcentaje, con las cuentas', card(p, 'Series hechas') === 'Series hechas: 88 % (140 de 160 series planeadas)', card(p, 'Series hechas'));
    check('sesiones en total', card(p, 'Sesiones en total') === 'Sesiones en total: 12', card(p, 'Sesiones en total'));
    check('la nota dice en qué zona se cuentan las semanas', p.el['stats-zone'].textContent === 'Semanas de lunes a domingo, en tu hora (America/Mexico_City).', p.el['stats-zone'].textContent);
    check('la lista se ve y el aviso de vacío no', !p.el['stats-list'].classList.contains('hidden') && p.el['empty-msg'].classList.contains('hidden'));
    check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
    check('ningún aviso', p.toasts().length === 0, JSON.stringify(p.toasts()));
}
{
    const p = await open([ok({ ...STATS, currentStreakWeeks: 1, bestStreakWeeks: 1, workoutsThisWeek: 1, totalWorkouts: 1, weeklyAverage: 0.25 })]);
    check('en singular: 1 semana, 1 sesión', card(p, 'Racha actual').startsWith('Racha actual: 1 semana (') && card(p, 'Mejor racha') === 'Mejor racha: 1 semana'
        && card(p, 'Esta semana') === 'Esta semana: 1 sesión', JSON.stringify(read(p)));
    check('  la media no se pone en singular (0,25 sesiones)', card(p, 'Media semanal').startsWith('Media semanal: 0,25 sesiones'), card(p, 'Media semanal'));
}
{
    const p = await open([ok({ ...STATS, workoutsThisWeek: 0 })]);
    check('con racha y sin sesión esta semana: invita a mantenerla', card(p, 'Racha actual') === 'Racha actual: 3 semanas (Entrena esta semana para mantenerla)', card(p, 'Racha actual'));
}
{
    const p = await open([ok({ ...STATS, workoutsThisWeek: 0, currentStreakWeeks: 0 })]);
    check('sin racha: invita a empezar una', card(p, 'Racha actual') === 'Racha actual: 0 semanas (Entrena esta semana para empezar una)', card(p, 'Racha actual'));
}
{
    const p = await open([ok({ ...STATS, averageDurationSeconds: 3929 })]);
    check('una hora o más: horas y minutos', card(p, 'Duración media') === 'Duración media: 1 h 5 min', card(p, 'Duración media'));
}
{
    const p = await open([ok({ ...STATS, averageDurationSeconds: 3150 })]);
    check('los minutos se redondean (52,5 → 53 min)', card(p, 'Duración media') === 'Duración media: 53 min', card(p, 'Duración media'));
}
{
    const p = await open([ok({ ...STATS, averageDurationSeconds: 3600 })]);
    check('una hora justa, sin "0 min"', card(p, 'Duración media') === 'Duración media: 1 h', card(p, 'Duración media'));
}
{
    const p = await open([ok({ ...STATS, setsDone: 0, setsPlanned: 0 })]);
    check('sin series planeadas (sesiones de antes de guardarlas): un guion y por qué',
        card(p, 'Series hechas') === 'Series hechas: — (Cuentan las sesiones guardadas con sus series)', card(p, 'Series hechas'));
}
{
    const p = await open([ok({ ...STATS, setsDone: 2, setsPlanned: 3 })]);
    check('el porcentaje se redondea (2 de 3 → 67 %)', card(p, 'Series hechas').startsWith('Series hechas: 67 % ('), card(p, 'Series hechas'));
}
{
    const p = await open([ok({ ...STATS, currentStreakWeeks: '3', weeklyAverage: null, averageDurationSeconds: -5, bestStreakWeeks: 2.5 })]);
    check('un dato que no es un número válido sale como guion', card(p, 'Racha actual').startsWith('Racha actual: — (') && card(p, 'Media semanal').startsWith('Media semanal: — (')
        && card(p, 'Duración media') === 'Duración media: —' && card(p, 'Mejor racha') === 'Mejor racha: —', JSON.stringify(read(p)));
}

{
    const p = await open([ok({ ...STATS, totalWorkouts: undefined })]);
    check('sin el total: las tarjetas salen igual, con un guion en el total', cards(p).length === 7 && card(p, 'Sesiones en total') === 'Sesiones en total: —'
        && p.el['empty-msg'].classList.contains('hidden'), JSON.stringify(read(p)));
}

console.log('== Sin sesiones ==');
{
    const p = await open([ok({ ...STATS, totalWorkouts: 0, workoutsThisWeek: 0, weeklyAverage: 0, averageDurationSeconds: null, setsDone: 0, setsPlanned: 0, currentStreakWeeks: 0, bestStreakWeeks: 0 })]);
    check('se muestra el aviso y no las tarjetas', !p.el['empty-msg'].classList.contains('hidden') && p.el['stats-list'].classList.contains('hidden') && cards(p).length === 0);
}

console.log('== Zona horaria ==');
{
    const p = await open([ok({ ...STATS, timeZone: 'UTC' })], { zone: 'none' });
    check('un navegador que no da la zona manda UTC', p.fetches[0]?.url.endsWith('?timeZone=UTC'), p.fetches[0]?.url);
}
{
    const p = await open([ok({ ...STATS, timeZone: 'UTC' })], { zone: 'throw' });
    check('si Intl falla, también UTC', p.fetches[0]?.url.endsWith('?timeZone=UTC'), p.fetches[0]?.url);
}
{
    const p = await open([{ status: 400, json: { code: 'INVALID_INPUT', msg: 'x' } }, ok({ ...STATS, timeZone: 'UTC' })], { zone: 'Asia/Calcutta' });
    check('una zona que el servidor no reconoce: se pide otra vez en UTC', p.fetches.length === 2 && p.fetches[0].url.endsWith('?timeZone=Asia%2FCalcutta') && p.fetches[1].url.endsWith('?timeZone=UTC'), JSON.stringify(p.fetches.map(f => f.url)));
    check('  y la nota lo dice, con la zona del navegador', p.el['stats-zone'].textContent === 'El servidor no reconoce tu zona horaria (Asia/Calcutta): las semanas se cuentan de lunes a domingo en UTC.', p.el['stats-zone'].textContent);
    check('  se pintan las tarjetas', cards(p).length === 7);
    check('  el progreso no se pide otra vez', p.progressFetches.length === 1, JSON.stringify(p.progressFetches));
}
{
    const p = await open([{ status: 400, json: { code: 'INVALID_INPUT', msg: 'x' } }, { status: 400, json: { code: 'INVALID_INPUT', msg: 'x' } }], { zone: 'Asia/Calcutta' });
    check('si tampoco vale UTC, no hay una tercera petición: aviso de error', p.fetches.length === 2 && p.toasts().some(t => t.classes.includes('toast--error')), JSON.stringify(p.fetches.map(f => f.url)));
}
{
    const p = await open([{ status: 400, json: { code: 'INVALID_INPUT', msg: 'x' } }], { zone: 'UTC' });
    check('si la que no vale ya era UTC, no se repite', p.fetches.length === 1 && p.toasts().some(t => t.classes.includes('toast--error')));
}

console.log('== Errores ==');
{
    const p = await open([{ status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }]);
    check('si el servidor falla: aviso de error y nada pintado', p.toasts().some(t => t.classes.includes('toast--error')) && cards(p).length === 0
        && p.el['stats-list'].classList.contains('hidden') && p.el['empty-msg'].classList.contains('hidden'), JSON.stringify(p.toasts()));
}
{
    const p = await open([{ network: true }]);
    check('sin red: aviso de error', p.toasts().some(t => t.classes.includes('toast--error')));
}
{
    const p = await open([{ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { stats: 'nada' } } }]);
    check('una respuesta sin estadísticas: aviso de error', p.toasts().some(t => t.classes.includes('toast--error')) && cards(p).length === 0);
}

console.log('== Sesión ==');
{
    const p = await open([{ status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }], { profileCopy: false });
    check('si no se puede comprobar la sesión: aviso y no se piden las estadísticas', p.fetches.length === 1 && p.fetches[0].url.endsWith('/auth/me')
        && p.progressFetches.length === 0
        && p.toasts().some(t => t.classes.includes('toast--error')), JSON.stringify(p.fetches.map(f => f.url)));
}
{
    const p = await open([{ status: 401, json: { code: 'NOT_AUTHORIZED', msg: 'x' } }], { profileCopy: false });
    check('sin sesión: no se piden las estadísticas ni se avisa (el guard lleva al login)', p.fetches.length === 1 && p.progressFetches.length === 0 && p.toasts().length === 0, JSON.stringify(p.fetches.map(f => f.url)));
}
{
    const p = await open([{ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { userName: 'Ana', lastName: 'Ruiz', email: 'ana@example.test', roles: ['user_role'] } } }, ok(STATS)], { profileCopy: false });
    check('con la sesión comprobada en el servidor: se piden las estadísticas', p.fetches.length === 2 && p.fetches[1].url.includes('/training/stats?') && cards(p).length === 7 && p.progressFetches.length === 1, JSON.stringify(p.fetches.map(f => f.url)));
}

console.log('== Navegación ==');
{
    const { PATHS_NAVIGATION } = await importFresh('frontend/shared/jk-navigation/jk-navigation.js');
    check('jk-navigation enlaza "Estadísticas" en lugar del enlace de relleno', PATHS_NAVIGATION.some(l => l.title === 'Estadísticas' && l.path === '/Training/Stats/stats.html')
        && !PATHS_NAVIGATION.some(l => l.path === '#'), JSON.stringify(PATHS_NAVIGATION));
}

finish();
