// Recorre la sección "Progreso por ejercicio" de la página "Estadísticas" con un navegador de mentira (no es un
// navegador real). Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/progress.test.mjs`.
// Prueba qué petición sale, qué tabla se pinta con cada respuesta (fechas en hora local, coma decimal, guiones) y
// que un fallo del progreso no rompe las tarjetas de estadísticas ni al revés; no prueba el CSS ni el DOM real.

// Las fechas se pintan en la hora del navegador: se fija una zona con desfase (UTC-6, sin horario de verano) para
// que una fecha en UTC y la misma en hora local caigan en días distintos. Va antes de crear ninguna fecha.
process.env.TZ = 'America/Mexico_City';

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
    set outerHTML(v) { innerHtmlWrites++; }
    insertAdjacentHTML() { innerHtmlWrites++; }
    remove() { this.removed = true; }
    addEventListener(type, fn) { (this.listeners[type] ??= []).push(fn); }
    getElementsByClassName(cls) { return this.children.filter(c => c.classList.contains(cls) && !c.removed); }
    appendChild(el) { this.children.push(el); }
    append(...els) { this.children.push(...els); }
    replaceChildren(...els) { this.children = els; }
    setAttribute(k, v) { this.attrs[k] = String(v); }
}

const PAGE_IDS = ['stats-zone', 'empty-msg', 'stats-list', 'progress', 'progress-empty', 'progress-list'];
const HIDDEN_AT_START = ['empty-msg', 'stats-list', 'progress', 'progress-empty'];
const realIntl = globalThis.Intl;

/**
 * Abre la página con una sesión ya guardada. Las respuestas van por ruta, porque estadísticas y progreso se piden a
 * la vez: `progress` es la de /training/exercise-progress, `stats` la de /training/stats y `me` la de /auth/me (solo
 * se pide sin `profileCopy`) y `refresh` la de /auth/refresh. Una lista es una respuesta por petición, en orden. Una
 * respuesta { network: true } imita el servidor caído.
 */
async function open({ progress = ok({ exercises: [] }), stats = okStats(STATS), me = null, refresh = null, profileCopy = true } = {}) {
    all = []; innerHtmlWrites = 0;
    const byId = {};
    for (const id of PAGE_IDS) { const el = new FakeElement('x'); el.id = id; byId[id] = el; }
    for (const id of HIDDEN_AT_START) byId[id].classList.add('hidden');
    const body = new FakeElement('body');
    const fetches = [];
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    const win = {
        location: { replace(url) { this.replaced = url; } },
        document: {
            getElementById: id => all.find(e => e.id === id && !e.removed) ?? null,
            getElementsByTagName: tag => tag === 'body' ? [body] : [],
            createElement: tag => new FakeElement(tag),
            // La gráfica (chart.js) dibuja el SVG con createElementNS: se guarda el espacio de nombres.
            createElementNS: (ns, tag) => { const el = new FakeElement(tag); el.ns = ns; return el; },
        },
        customElements: { define() {} },
        sessionStorage: store(), localStorage: store(),
    };
    win.sessionStorage.setItem('accessTokenJkApp', 'token-de-prueba');
    if (profileCopy) win.localStorage.setItem('profileJKApp', JSON.stringify({ saved_at: Date.now(), profile: { userName: 'Ana' } }));
    globalThis.window = win; globalThis.document = win.document;
    globalThis.sessionStorage = win.sessionStorage; globalThis.localStorage = win.localStorage;
    globalThis.HTMLElement ??= class {};
    globalThis.setTimeout = () => 0; globalThis.clearTimeout = () => {};
    // Los tests sustituyen Intl: el progreso no debe necesitarlo para las fechas.
    globalThis.Intl = { DateTimeFormat: () => ({ resolvedOptions: () => ({ timeZone: 'America/Mexico_City' }) }) };
    globalThis.fetch = async (url, config) => {
        fetches.push({ url, method: config.method, body: config.body ?? null, auth: config.headers.Authorization });
        const route = url.includes('/training/exercise-progress') ? progress
            : url.includes('/training/stats') ? stats
            : url.includes('/auth/me') ? me
            : url.includes('/auth/refresh') ? refresh : null;
        // Se cede un turno antes de responder, como la red: así las dos peticiones de la página están en vuelo a la vez.
        await new Promise(r => setImmediate(r));
        const r = Array.isArray(route) ? (route.shift() ?? null) : route;
        if (r === null) return { ok: false, status: 500, json: async () => ({ code: 'SERVER_ERROR', msg: 'sin respuesta preparada' }) };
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
    return { el: byId, fetches, toasts };
}

async function settle() { await quiet(async () => { for (let i = 0; i < 10; i++) await new Promise(r => setImmediate(r)); }); }

const ok = (data) => ({ status: 200, json: { status: 'success', code: null, msg: 'ok', data } });
const okStats = (stats) => ok({ stats });
const STATS = {
    timeZone: 'America/Mexico_City', totalWorkouts: 12, workoutsThisWeek: 2, weeklyAverage: 1.75,
    averageDurationSeconds: 3120, setsDone: 140, setsPlanned: 160, currentStreakWeeks: 3, bestStreakWeeks: 5,
};

const ID_CURL = '019b0000-0000-7000-8000-000000000001';
const ID_SENTADILLA = '019b0000-0000-7000-8000-000000000002';
const CURL = {
    exerciseId: ID_CURL, name: 'Curl', unilateral: true,
    sessions: [
        { workoutId: '019b0000-0000-7000-8000-0000000000a1', startedAt: '2026-03-05T18:00:00Z', setsDone: 6, totalReps: 58, maxWeightKg: 12.5, volumeKg: 725 },
        // 03:00 UTC del 2 de diciembre es el 1 de diciembre a las 21:00 en Ciudad de México.
        { workoutId: '019b0000-0000-7000-8000-0000000000a2', startedAt: '2026-12-02T03:00:00Z', setsDone: 8, totalReps: 80, maxWeightKg: 15, volumeKg: 870 },
    ],
};
const SENTADILLA = {
    exerciseId: ID_SENTADILLA, name: 'Sentadilla', unilateral: false,
    sessions: [
        { workoutId: '019b0000-0000-7000-8000-0000000000b1', startedAt: '2026-11-20T16:00:00Z', setsDone: 4, totalReps: 40, maxWeightKg: null, volumeKg: null },
    ],
};

/** Descendientes con esa etiqueta, en orden de documento (ninguno si el elemento no existe: el test falla, no se cae). */
function find(el, tag) {
    const out = [];
    for (const c of el?.children ?? []) { if (c.tagName === tag) out.push(c); out.push(...find(c, tag)); }
    return out;
}
function byClass(el, cls) {
    const out = [];
    for (const c of el?.children ?? []) { if (c.classList.contains(cls)) out.push(c); out.push(...byClass(c, cls)); }
    return out;
}
const exercises = p => p.el['progress-list'].children.filter(c => c.tagName === 'details');
const named = (p, name) => exercises(p).find(d => byClass(d, 'progress__name')[0]?.textContent === name);
const summaryOf = d => find(d, 'summary')[0];
const tagsOf = d => byClass(summaryOf(d), 'progress__tag').map(t => t.textContent);
const captionOf = d => find(d, 'caption')[0]?.textContent;
const headOf = d => find(find(d, 'thead')[0] ?? { children: [] }, 'th').map(th => th.textContent);
/** Cada fila de datos como su lista de celdas (la fecha es un th de fila; el resto, td). */
const rowsOf = d => find(find(d, 'tbody')[0] ?? { children: [] }, 'tr').map(tr => tr.children.map(c => c.textContent));
const hidden = (p, id) => p.el[id].classList.contains('hidden');
const progressFetches = p => p.fetches.filter(f => f.url.includes('/training/exercise-progress'));
const statCards = p => p.el['stats-list'].children;
const hasErrorToast = p => p.toasts().some(t => t.classes.includes('toast--error'));

console.log('== Pedir el progreso ==');
{
    const p = await open({ progress: ok({ exercises: [CURL, SENTADILLA] }) });
    const f = progressFetches(p);
    check('sale un GET /training/exercise-progress sin query, con el access token y sin cuerpo',
        f.length === 1 && f[0].url === 'http://localhost:8000/training/exercise-progress' && f[0].method === 'GET'
        && f[0].auth === 'Bearer token-de-prueba' && f[0].body === null, JSON.stringify(f));
    check('también se piden las estadísticas', p.fetches.some(x => x.url.includes('/training/stats?')), JSON.stringify(p.fetches.map(x => x.url)));
}

console.log('== Un desplegable por ejercicio ==');
{
    const p = await open({ progress: ok({ exercises: [CURL, SENTADILLA] }) });
    check('la sección se ve y su aviso de vacío no', !hidden(p, 'progress') && hidden(p, 'progress-empty'));
    check('un <details> por ejercicio, en el orden del servidor', JSON.stringify(exercises(p).map(d => byClass(d, 'progress__name')[0]?.textContent)) === '["Curl","Sentadilla"]',
        JSON.stringify(p.el['progress-list'].children.map(c => c.tagName)));
    check('  el nombre va en el <summary>', summaryOf(named(p, 'Curl'))?.children.some(c => c.textContent === 'Curl'));
    check('cada uno con su tabla y su caption', exercises(p).every(d => find(d, 'table').length === 1)
        && captionOf(named(p, 'Curl')) === 'Progreso de Curl' && captionOf(named(p, 'Sentadilla')) === 'Progreso de Sentadilla',
        JSON.stringify(exercises(p).map(captionOf)));
    check('  la tabla y su caption van dentro del <details>, no en el <summary>', find(summaryOf(named(p, 'Curl')), 'table').length === 0);
    check('columnas: Fecha, Series, Repeticiones, Peso máx., Volumen', JSON.stringify(headOf(named(p, 'Curl'))) === '["Fecha","Series","Repeticiones","Peso máx.","Volumen"]',
        JSON.stringify(headOf(named(p, 'Curl'))));
    check('  las cabeceras son de columna', find(find(named(p, 'Curl'), 'thead')[0], 'th').every(th => th.attrs.scope === 'col'));
    check('  y la fecha, de fila', find(find(named(p, 'Curl'), 'tbody')[0], 'tr').every(tr => tr.children[0].tagName === 'th' && tr.children[0].attrs.scope === 'row'));
    check('la tabla se puede desplazar con el teclado (región con nombre y tabindex)', exercises(p).every(d => {
        const scroll = byClass(d, 'progress__scroll')[0];
        return scroll?.attrs.tabindex === '0' && scroll.attrs.role === 'region' && scroll.attrs['aria-label'] === captionOf(d) && find(scroll, 'table').length === 1;
    }));
    check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
    check('ningún aviso', p.toasts().length === 0, JSON.stringify(p.toasts()));
}

console.log('== Gráfica ==');
{
    const p = await open({ progress: ok({ exercises: [CURL, SENTADILLA] }) });
    const curl = named(p, 'Curl');
    const figures = find(curl, 'figure');
    check('cada ejercicio con peso lleva una gráfica del peso máximo', figures.length === 1 && figures[0].attrs.class === 'chart'
        && find(figures[0], 'figcaption')[0]?.textContent === 'Peso máximo de Curl', JSON.stringify(figures.map(f => f.attrs)));
    check('  un punto por sesión, en SVG', find(figures[0], 'circle').length === 2 && find(figures[0], 'svg')[0]?.ns === 'http://www.w3.org/2000/svg');
    check('  en kg', /kg/.test(find(figures[0], 'desc')[0]?.textContent ?? ''), find(figures[0], 'desc')[0]?.textContent);
    check('  va dentro del <details>, antes de la tabla (que queda como alternativa en texto)',
        curl.children.findIndex(c => c.tagName === 'figure') >= 0
        && curl.children.findIndex(c => c.tagName === 'figure') < curl.children.findIndex(c => c.classList.contains('progress__scroll')),
        JSON.stringify(curl.children.map(c => c.tagName)));
    const sentadilla = find(named(p, 'Sentadilla'), 'figure');
    check('sin peso: la gráfica es de las repeticiones totales', sentadilla.length === 1
        && find(sentadilla[0], 'figcaption')[0]?.textContent === 'Repeticiones de Sentadilla' && /reps/.test(find(sentadilla[0], 'desc')[0]?.textContent ?? ''),
        JSON.stringify(sentadilla.map(f => find(f, 'figcaption')[0]?.textContent)));
    check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
}
{
    // Una sesión con peso y otra sin él: se grafica el peso, y la que no lo tiene se salta.
    const mixed = { ...CURL, name: 'Remo', sessions: [{ ...CURL.sessions[0], maxWeightKg: null }, CURL.sessions[1]] };
    const p = await open({ progress: ok({ exercises: [mixed] }) });
    const figure = find(named(p, 'Remo'), 'figure')[0];
    check('con peso en alguna sesión, la gráfica es del peso y salta las que no lo tienen',
        find(figure, 'figcaption')[0]?.textContent === 'Peso máximo de Remo' && find(figure, 'circle').length === 1);
}
{
    const nothing = { ...SENTADILLA, name: 'Plancha', sessions: [{ ...SENTADILLA.sessions[0], totalReps: null }] };
    const p = await open({ progress: ok({ exercises: [nothing] }) });
    check('sin nada que dibujar no hay gráfica, pero sí la tabla', find(named(p, 'Plancha'), 'figure').length === 0 && find(named(p, 'Plancha'), 'table').length === 1);
}
{
    const { readFileSync } = await import('node:fs');
    const { ROOT } = await import('./support/harness.mjs');
    const html = readFileSync(`${ROOT}/frontend/Training/Stats/stats.html`, 'utf8');
    check('la página enlaza el CSS de la gráfica', html.includes('href="chart.css"'));
}

console.log('== Filas y formatos ==');
{
    const p = await open({ progress: ok({ exercises: [CURL, SENTADILLA] }) });
    check('la sesión más nueva arriba, con la fecha en hora local (dd/mm/aaaa)', JSON.stringify(rowsOf(named(p, 'Curl'))) === JSON.stringify([
        ['01/12/2026', '8', '80', '15 kg', '870 kg'],
        ['05/03/2026', '6', '58', '12,5 kg', '725 kg'],
    ]), JSON.stringify(rowsOf(named(p, 'Curl'))));
    check('sin peso: peso máximo y volumen con guion, y cuentan las repeticiones', JSON.stringify(rowsOf(named(p, 'Sentadilla'))) === JSON.stringify([
        ['20/11/2026', '4', '40', '—', '—'],
    ]), JSON.stringify(rowsOf(named(p, 'Sentadilla'))));
}
{
    const session = (extra) => ({ workoutId: '019b0000-0000-7000-8000-0000000000c1', startedAt: '2026-01-09T12:00:00Z', setsDone: 3, totalReps: 30, maxWeightKg: 20, volumeKg: 600, ...extra });
    const p = await open({ progress: ok({ exercises: [{ exerciseId: ID_CURL, name: 'Remo', unilateral: false, sessions: [
        session({ startedAt: '2026-01-10T12:00:00Z', maxWeightKg: 22.75, volumeKg: 36.300000000000004 }),
        session({ startedAt: '2026-01-11T12:00:00Z', setsDone: '3', totalReps: -1, maxWeightKg: '15', volumeKg: Infinity }),
        session({ startedAt: 'ayer', setsDone: 2.5, totalReps: null, maxWeightKg: -2, volumeKg: '600' }),
        session({ startedAt: 1700000000000, setsDone: null, totalReps: '30', maxWeightKg: NaN, volumeKg: -1 }),
        session({ startedAt: null, setsDone: 0, totalReps: 0, maxWeightKg: 0, volumeKg: 0 }),
    ] }] }) });
    const rows = rowsOf(named(p, 'Remo'));
    check('con decimales: coma decimal, redondeado a centésimas', JSON.stringify(rows[4]) === '["10/01/2026","3","30","22,75 kg","36,3 kg"]', JSON.stringify(rows[4]));
    check('un número que no vale sale como guion', JSON.stringify(rows[3]) === '["11/01/2026","—","—","—","—"]', JSON.stringify(rows[3]));
    check('  una fecha que no se puede leer, un decimal en las series y pesos negativos o en texto, también',
        JSON.stringify(rows[2]) === '["—","—","—","—","—"]', JSON.stringify(rows[2]));
    check('  una fecha que no es texto, también', JSON.stringify(rows[1]) === '["—","—","—","—","—"]', JSON.stringify(rows[1]));
    check('  el cero sí es un número válido', JSON.stringify(rows[0]) === '["—","0","0","0 kg","0 kg"]', JSON.stringify(rows[0]));
}
{
    const p = await open({ progress: ok({ exercises: [{ exerciseId: ID_CURL, name: 'Press', unilateral: false, sessions: [
        { workoutId: 'w', startedAt: '2026-02-03T12:00:00.250Z', setsDone: 1, totalReps: 5, maxWeightKg: 100, volumeKg: 500 },
    ] }] }) });
    check('la fecha con fracción de segundo se lee, y día y mes llevan dos cifras', rowsOf(named(p, 'Press'))[0]?.[0] === '03/02/2026', JSON.stringify(rowsOf(named(p, 'Press'))));
}

console.log('== Unilateral y borrado ==');
{
    const p = await open({ progress: ok({ exercises: [CURL, SENTADILLA] }) });
    check('unilateral: marca "por lado" en el summary', JSON.stringify(tagsOf(named(p, 'Curl'))) === '["por lado"]', JSON.stringify(tagsOf(named(p, 'Curl'))));
    check('  y una nota dentro que dice que las series cuentan cada lado',
        byClass(named(p, 'Curl'), 'progress__note').some(n => n.textContent.includes('cada lado')), JSON.stringify(byClass(named(p, 'Curl'), 'progress__note').map(n => n.textContent)));
    check('bilateral: ni marca ni nota', tagsOf(named(p, 'Sentadilla')).length === 0 && byClass(named(p, 'Sentadilla'), 'progress__note').length === 0,
        JSON.stringify(tagsOf(named(p, 'Sentadilla'))));
}
{
    const p = await open({ progress: ok({ exercises: [{ ...CURL, name: 'Curl texto', unilateral: 'true' }, { ...CURL, name: 'Curl uno', unilateral: 1 }] }) });
    check('solo `true` cuenta como unilateral (no "true" ni 1)', tagsOf(named(p, 'Curl texto')).length === 0 && tagsOf(named(p, 'Curl uno')).length === 0,
        JSON.stringify(exercises(p).map(tagsOf)));
}
{
    const deleted = { ...SENTADILLA, exerciseId: null, name: 'Fondos' };
    const p = await open({ progress: ok({ exercises: [deleted, SENTADILLA] }) });
    const d = named(p, 'Fondos');
    check('un ejercicio borrado (exerciseId null) sale igual, con su tabla', d !== undefined && captionOf(d) === 'Progreso de Fondos'
        && JSON.stringify(rowsOf(d)) === '[["20/11/2026","4","40","—","—"]]', JSON.stringify(rowsOf(d ?? { children: [] })));
    check('  con la marca "borrado"', JSON.stringify(tagsOf(d)) === '["borrado"]', JSON.stringify(tagsOf(d)));
    check('  y el que no está borrado no la lleva', tagsOf(named(p, 'Sentadilla')).length === 0);
}
{
    const p = await open({ progress: ok({ exercises: [{ ...CURL, exerciseId: null, name: 'Curl viejo' }] }) });
    check('borrado y unilateral: las dos marcas', JSON.stringify(tagsOf(named(p, 'Curl viejo'))) === '["por lado","borrado"]', JSON.stringify(tagsOf(named(p, 'Curl viejo'))));
}

{
    const { exerciseId, ...withoutId } = SENTADILLA;
    const p = await open({ progress: ok({ exercises: [{ ...withoutId, name: 'Sin id' }, { ...SENTADILLA, exerciseId: '', name: 'Id vacío' }] }) });
    check('solo `null` es borrado (no un id ausente ni vacío)', exercises(p).length === 2 && exercises(p).every(d => tagsOf(d).length === 0),
        JSON.stringify(exercises(p).map(tagsOf)));
}

console.log('== Sin series guardadas ==');
{
    const p = await open({ progress: ok({ exercises: [] }) });
    check('lista vacía: la sección se ve con su aviso y sin desplegables', !hidden(p, 'progress') && !hidden(p, 'progress-empty')
        && p.el['progress-list'].children.length === 0);
    check('  sin aviso de error', p.toasts().length === 0, JSON.stringify(p.toasts()));
}

console.log('== Datos que no valen ==');
{
    const p = await open({ progress: ok({ exercises: [null, 'Curl', 5, [CURL], CURL, { name: 'Sin sesiones', unilateral: false }, { ...SENTADILLA, sessions: 'nada' }] }) });
    check('un elemento que no es un objeto, o un ejercicio sin lista de sesiones, se ignora', JSON.stringify(exercises(p).map(d => byClass(d, 'progress__name')[0]?.textContent)) === '["Curl"]',
        JSON.stringify(exercises(p).map(d => byClass(d, 'progress__name')[0]?.textContent)));
    check('  sin aviso de error', p.toasts().length === 0);
}
{
    const p = await open({ progress: ok({ exercises: [{ ...SENTADILLA, sessions: [null, 'x', 3, [], SENTADILLA.sessions[0]] }] }) });
    check('una sesión que no es un objeto se ignora', JSON.stringify(rowsOf(named(p, 'Sentadilla'))) === '[["20/11/2026","4","40","—","—"]]', JSON.stringify(rowsOf(named(p, 'Sentadilla'))));
}
{
    const p = await open({ progress: ok({ exercises: [null, { ...SENTADILLA, sessions: [] }, { ...CURL, sessions: [null] }] }) });
    check('si no queda ningún ejercicio que pintar: el aviso de vacío', !hidden(p, 'progress-empty') && exercises(p).length === 0);
}
{
    const p = await open({ progress: ok({ exercises: [{ ...SENTADILLA, name: 42 }] }) });
    check('un nombre que no es texto sale como guion', byClass(exercises(p)[0], 'progress__name')[0]?.textContent === '—' && captionOf(exercises(p)[0]) === 'Progreso de —',
        JSON.stringify(exercises(p).map(captionOf)));
}
{
    const name = '<img src=x onerror=alert(1)>';
    const p = await open({ progress: ok({ exercises: [{ ...SENTADILLA, name }] }) });
    check('un nombre con HTML sale como texto, sin interpretar', named(p, name) !== undefined && captionOf(named(p, name)) === `Progreso de ${name}`
        && find(p.el['progress-list'], 'img').length === 0);
    check('  y nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
}

console.log('== Errores ==');
for (const [desc, progress] of [
    ['el servidor falla (500)', { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }],
    ['sin red', { network: true }],
    ['una respuesta sin `exercises`', ok({})],
    ['`exercises` que no es una lista', ok({ exercises: { 0: CURL } })],
    ['`exercises` en texto', ok({ exercises: 'nada' })],
    ['un 200 sin data', { status: 200, json: { status: 'success', code: null, msg: 'ok', data: null } }],
    ['un 4xx con una lista', { status: 400, json: { status: 'error', code: 'INVALID_INPUT', msg: 'x', data: { exercises: [CURL] } } }],
]) {
    const p = await open({ progress });
    check(`${desc}: aviso de error y nada pintado`, hasErrorToast(p) && hidden(p, 'progress') && hidden(p, 'progress-empty')
        && p.el['progress-list'].children.length === 0, JSON.stringify(p.toasts()));
    check('  las tarjetas de estadísticas salen igual', statCards(p).length === 7 && !hidden(p, 'stats-list'), String(statCards(p).length));
}
{
    const p = await open({ progress: { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } } });
    check('el aviso habla del progreso', p.toasts().some(t => t.text?.includes('progreso')), JSON.stringify(p.toasts()));
}

console.log('== Independiente de las estadísticas ==');
for (const [desc, stats] of [
    ['las estadísticas fallan (500)', { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }],
    ['sin red para las estadísticas', { network: true }],
]) {
    const p = await open({ stats, progress: ok({ exercises: [CURL] }) });
    check(`${desc}: el progreso se pinta igual`, !hidden(p, 'progress') && exercises(p).length === 1 && rowsOf(named(p, 'Curl')).length === 2,
        JSON.stringify(p.fetches.map(f => f.url)));
    check('  y sí sale el aviso de las estadísticas', hasErrorToast(p) && statCards(p).length === 0);
}
{
    // Las estadísticas dicen que no hay sesiones: el progreso no depende de lo que digan ellas.
    const p = await open({ stats: okStats({ totalWorkouts: 0 }), progress: ok({ exercises: [CURL] }) });
    check('sin sesiones en las estadísticas, el progreso sigue saliendo', exercises(p).length === 1 && !hidden(p, 'empty-msg'));
}

console.log('== Access token caducado ==');
{
    const expired = { status: 401, json: { status: 'error', code: 'ACCESS_TOKEN_EXPIRED', msg: 'x' } };
    const p = await open({
        progress: [expired, ok({ exercises: [CURL] })],
        stats: [expired, okStats(STATS)],
        refresh: [ok({ accessToken: 'token-nuevo' })],
    });
    const urls = p.fetches.map(f => f.url.replace('http://localhost:8000', ''));
    check('las dos peticiones caducadas a la vez renuevan una sola vez (la cookie solo sirve una vez)',
        urls.filter(u => u === '/auth/refresh').length === 1, JSON.stringify(urls));
    check('  y las dos se repiten con el token nuevo', progressFetches(p).length === 2 && progressFetches(p)[1].auth === 'Bearer token-nuevo'
        && p.fetches.filter(f => f.url.includes('/training/stats')).at(-1)?.auth === 'Bearer token-nuevo', JSON.stringify(p.fetches));
    check('  y se pintan las dos secciones', exercises(p).length === 1 && statCards(p).length === 7 && p.toasts().length === 0, JSON.stringify(p.toasts()));
}

console.log('== Sesión ==');
{
    const p = await open({ me: { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }, profileCopy: false });
    check('si no se puede comprobar la sesión: no se pide el progreso', progressFetches(p).length === 0 && hidden(p, 'progress'), JSON.stringify(p.fetches.map(f => f.url)));
}
{
    const p = await open({ me: { status: 401, json: { code: 'NOT_AUTHORIZED', msg: 'x' } }, profileCopy: false });
    check('sin sesión: no se pide el progreso', progressFetches(p).length === 0 && hidden(p, 'progress'), JSON.stringify(p.fetches.map(f => f.url)));
}

finish();
