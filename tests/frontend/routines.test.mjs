// Recorre la página "Mis rutinas" con un navegador de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/routines.test.mjs`.
// Sirve para ver qué peticiones salen, qué se pinta y cómo reacciona a cada `code`; no prueba el CSS ni el DOM real.
import { check, finish, importFresh, quiet } from './support/harness.mjs';

let innerHtmlWrites = 0;
let all = [];
class FakeElement {
    constructor(tag) {
        this.tagName = tag; this.id = ''; this.value = ''; this.textContent = ''; this.innerText = '';
        this.children = []; this.listeners = {}; this.removed = false; this.attrs = {}; this.after_ = [];
        this.disabled = false; this.href = ''; this.target = ''; this.rel = ''; this.type = '';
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
    after(el) { this.after_.push(el); }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    removeAttribute(k) { delete this.attrs[k]; }
    focus() { this.focused = true; }
    scrollIntoView() {}
}

const PAGE_IDS = ['routine-form', 'form-title', 'name', 'entries', 'add-entry-btn', 'save-btn', 'cancel-btn', 'routine-list', 'empty-msg', 'no-exercises-msg',
    'in-progress-msg', 'new-btn', 'search-box', 'search', 'search-count', 'no-match-msg'];

/**
 * Abre la página con una sesión ya guardada y esas respuestas del servidor, en orden.
 * GET /training/workouts/in-progress no va en esa cola: lo contesta `inProgress`, una lista de respuestas que se dan en
 * orden (la última se repite); por defecto, ninguna sesión en curso. Sus peticiones quedan en `inProgressFetches`.
 */
async function open(responses, { confirmAnswer = true, inProgress = [inProgressOk(null)] } = {}) {
    all = []; innerHtmlWrites = 0;
    const byId = {};
    for (const id of PAGE_IDS) { const el = new FakeElement('x'); el.id = id; byId[id] = el; }
    // Como en el HTML: formulario, botón flotante, buscador y avisos empiezan ocultos.
    for (const id of ['empty-msg', 'no-exercises-msg', 'routine-form', 'in-progress-msg', 'new-btn', 'search-box', 'no-match-msg']) byId[id].classList.add('hidden');
    byId['routine-form'].reset = () => { byId['name'].value = ''; };
    const body = new FakeElement('body');
    const fetches = [];
    const inProgressFetches = [];
    const confirms = [];
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    const win = {
        location: { replace(url) { this.replaced = url; } },
        document: {
            getElementById: id => all.find(e => e.id === id && !e.removed) ?? null,
            getElementsByTagName: tag => tag === 'body' ? [body] : [],
            createElement: tag => new FakeElement(tag),
        },
        customElements: { define() {} },
        confirm: msg => { confirms.push(msg); return confirmAnswer; },
        sessionStorage: store(), localStorage: store(),
    };
    win.sessionStorage.setItem('accessTokenJkApp', 'token-de-prueba');
    win.localStorage.setItem('profileJKApp', JSON.stringify({ saved_at: Date.now(), profile: { userName: 'Ana' } }));
    globalThis.window = win; globalThis.document = win.document;
    globalThis.sessionStorage = win.sessionStorage; globalThis.localStorage = win.localStorage;
    globalThis.HTMLElement ??= class {};
    globalThis.setTimeout = () => 0; globalThis.clearTimeout = () => {};
    globalThis.fetch = async (url, config) => {
        const call = { url, method: config.method, body: config.body ? JSON.parse(config.body) : null, auth: config.headers.Authorization };
        const r = url.endsWith('/training/workouts/in-progress')
            ? (inProgressFetches.push(call), inProgress.length > 1 ? inProgress.shift() : inProgress[0])
            : (fetches.push(call), responses.shift() ?? { status: 500, json: { code: 'SERVER_ERROR', msg: 'sin respuesta preparada' } });
        if (r.network) throw new Error('Failed to fetch');
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    await importFresh('frontend/Training/Routines/routines.js');
    await quiet(settle);
    const toasts = () => body.children.filter(c => !c.removed).map(t => ({ classes: [...['toast--error', 'toast--success', 'toast--warning'].filter(c => t.classList.contains(c))], text: t.children[0]?.innerText }));
    return { el: byId, fetches, confirms, toasts, inProgressFetches };
}

function inProgressOk(inProgress) {
    return { status: 200, json: { status: 'success', code: null, msg: 'ok', data: { inProgress } } };
}

async function settle() { for (let i = 0; i < 10; i++) await new Promise(r => setImmediate(r)); }
async function fire(target, type, ev = { preventDefault() {} }) { await quiet(async () => { for (const fn of target.listeners[type] ?? []) await fn(ev); }); await quiet(settle); }

const ok = (key, items) => ({ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { [key]: items } } });
const exercisesOk = items => ok('exercises', items);
const routinesOk = items => ok('routines', items);
const cards = p => p.el['routine-list'].children;
const rows = p => p.el['entries'].children;
/** Todo lo que cuelga de un elemento, en orden de lectura. */
const tree = el => el.children.flatMap(c => [c, ...tree(c)]);
/** El primer descendiente con esa clase. */
const part = (el, cls) => tree(el).find(c => c.classList.contains(cls));
/** Un botón o enlace de la fila por su texto (Entrenar, Continuar, Editar, Borrar), esté donde esté. */
const action = (card, text) => tree(card).find(c => ['a', 'button'].includes(c.tagName) && c.textContent === text);
/** Las líneas de entradas de una rutina, dentro del desplegable. */
const entryLines = card => part(card, 'routine__entries').children;
const hidden = (p, id) => p.el[id].classList.contains('hidden');
const names = p => cards(p).map(c => part(c, 'exercise__name').textContent);
async function search(p, text) { p.el['search'].value = text; await fire(p.el['search'], 'input'); }
/** Los controles de una fila: select, series, mín., máx., peso, y los botones ↑ ↓ Quitar. */
const controls = row => {
    const [exercise, sets, repsMin, repsMax, weight] = row.children.slice(0, 5).map(label => label.children[1]);
    const [up, down, remove] = row.children[5].children;
    return { exercise, sets, repsMin, repsMax, weight, up, down, remove };
};
const type = async (input, value) => { input.value = value; await fire(input, input.tagName === 'select' ? 'change' : 'input'); };
const fieldError = () => all.find(e => e.id === 'field-error' && !e.removed);

const PRESS = { id: 'id-press', name: 'Press <img src=x onerror=alert(1)>', notes: null, videoUrl: 'https://example.com/p.gif' };
const DOM = { id: 'id-dom', name: 'Dominadas', notes: null, videoUrl: 'javascript:alert(1)' };
const TORSO = {
    id: 'id-torso', name: 'Torso',
    entries: [
        { exercise: { id: 'id-press', name: PRESS.name, videoUrl: PRESS.videoUrl }, sets: 4, repsMin: 8, repsMax: 12, weightKg: 22.5 },
        { exercise: { id: 'id-dom', name: 'Dominadas', videoUrl: 'javascript:alert(1)' }, sets: 3, repsMin: 5, repsMax: 5, weightKg: null },
    ],
};

console.log('== Cargar ==');
{
    const p = await open([exercisesOk([PRESS, DOM]), routinesOk([TORSO])]);
    check('salen GET /training/exercises y GET /training/routines con el access token',
        p.fetches.map(f => `${f.method} ${f.url} ${f.auth}`).join('|') === 'GET /api/training/exercises Bearer token-de-prueba|GET /api/training/routines Bearer token-de-prueba',
        JSON.stringify(p.fetches));
    check('con rutinas, el formulario empieza oculto y el botón flotante visible', hidden(p, 'routine-form') && !hidden(p, 'new-btn'));
    check('  el buscador se ve, con el total', !hidden(p, 'search-box') && p.el['search-count'].textContent === '1 rutina');
    await fire(p.el['new-btn'], 'click');
    check('el botón flotante abre el formulario con una entrada y se oculta', !hidden(p, 'routine-form') && rows(p).length === 1 && hidden(p, 'new-btn') && p.el['name'].focused === true);
    check('  el selector ofrece los ejercicios por su nombre, como texto', controls(rows(p)[0]).exercise.children.map(o => `${o.value}=${o.textContent}`).join('|') === `id-press=${PRESS.name}|id-dom=Dominadas`);
    const card = cards(p)[0];
    check('una fila por rutina, con el nombre como texto en el resumen de un <details>', cards(p).length === 1 && card.classList.contains('exercise--row') && part(card, 'exercise__details')?.tagName === 'details'
        && part(part(card, 'exercise__summary'), 'exercise__name')?.textContent === 'Torso');
    const lines = entryLines(card);
    check('  las entradas van en el desplegable', part(part(card, 'exercise__body'), 'routine__entries') !== undefined);
    check('  cada entrada en una línea: ejercicio, series × reps y peso', lines[0].textContent === `${PRESS.name} — 4 × 8-12 · 22,5 kg` && lines[1].textContent === 'Dominadas — 3 × 5 · peso corporal', lines.map(l => l.textContent).join(' | '));
    check('  el enlace https se pinta con noopener noreferrer; el javascript: no', lines[0].children[0]?.href === PRESS.videoUrl && lines[0].children[0].rel === 'noopener noreferrer' && lines[1].children.length === 0);
    check('el aviso de lista vacía sigue oculto', p.el['empty-msg'].classList.contains('hidden'));
    const train = action(card, 'Entrenar');
    check('  "Entrenar" es un enlace a la página de entrenar con el id tras #', train?.tagName === 'a' && train.href === '../Workout/workout.html#id-torso', JSON.stringify(train?.href));
    check('  en la fila, fuera del desplegable, solo está "Entrenar"', part(card, 'exercise__actions').children.map(c => c.textContent).join() === 'Entrenar'
        && part(part(card, 'exercise__details'), 'exercise__actions') === undefined);
    check('  Editar y Borrar van dentro del desplegable', ['Editar', 'Borrar'].every(t => action(part(card, 'exercise__body'), t)?.tagName === 'button'));
    check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
}
{
    const p = await open([exercisesOk([]), routinesOk([])]);
    check('sin ejercicios: aviso con enlace a "Mis ejercicios" y el formulario oculto', !p.el['no-exercises-msg'].classList.contains('hidden') && p.el['routine-form'].classList.contains('hidden'));
    check('  sin botón flotante ni buscador', hidden(p, 'new-btn') && hidden(p, 'search-box'));
    check('  y sin rutinas, el aviso de lista vacía', !p.el['empty-msg'].classList.contains('hidden'));
}
{
    const p = await open([{ status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }]);
    check('si los ejercicios no cargan: aviso de error y no pide las rutinas', p.toasts().some(t => t.classes.includes('toast--error')) && p.fetches.length === 1);
    check('  ni formulario ni botón flotante', hidden(p, 'routine-form') && hidden(p, 'new-btn'));
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([])]);
    check('con ejercicios y sin rutinas: el formulario de alta sale abierto, sin "Cancelar" ni botón flotante', !hidden(p, 'routine-form') && hidden(p, 'cancel-btn') && hidden(p, 'new-btn') && rows(p).length === 1);
    await fire(p.el['cancel-btn'], 'click');
    check('  y no se cierra', !hidden(p, 'routine-form'));
}
{
    const p = await open([exercisesOk([PRESS]), { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }]);
    check('si las rutinas no cargan: el formulario no se abre solo y el botón flotante sí está', hidden(p, 'routine-form') && !hidden(p, 'new-btn'));
    await fire(p.el['new-btn'], 'click');
    await fire(p.el['cancel-btn'], 'click');
    check('  abierto a mano, "Cancelar" lo cierra', hidden(p, 'routine-form') && !hidden(p, 'new-btn'));
}

console.log('== Buscar ==');
{
    const LEGS = { id: 'id-legs', name: 'Pierna y glúteo', entries: [] };
    const TORSO_B = { ...TORSO, id: 'id-torso-b', name: 'Torso B' };
    const p = await open([exercisesOk([PRESS]), routinesOk([LEGS, TORSO, TORSO_B])], { inProgress: [inProgressOk({ routineId: 'id-torso-b', startedAt: '2026-12-07T16:50:00Z' })] });
    await search(p, 'TORSO');
    check('filtra por el nombre sin pedir nada al servidor', JSON.stringify(names(p)) === '["Torso","Torso B"]' && p.fetches.length === 2, JSON.stringify(names(p)));
    check('  contador "2 de 3"', p.el['search-count'].textContent === '2 de 3');
    check('  la rutina en curso sigue diciendo "Continuar" al volver a pintar', action(cards(p)[1], 'Continuar') !== undefined && action(cards(p)[0], 'Entrenar') !== undefined);
    await search(p, 'gluteo');
    check('sin acentos encuentra con acentos', JSON.stringify(names(p)) === '["Pierna y glúteo"]');
    await search(p, 'press');
    check('solo por el nombre de la rutina, no por sus ejercicios: sin coincidencias y aviso', cards(p).length === 0 && !hidden(p, 'no-match-msg') && p.el['no-match-msg'].textContent === 'Ninguna rutina coincide con «press».');
    check('  no es el aviso de "todavía no tienes rutinas"', hidden(p, 'empty-msg'));
}

console.log('== Filas de entradas ==');
{
    const p = await open([exercisesOk([PRESS, DOM]), routinesOk([])]);
    check('con una sola entrada, ↑, ↓ y Quitar están desactivados', ['up', 'down', 'remove'].every(k => controls(rows(p)[0])[k].disabled));
    await type(controls(rows(p)[0]).sets, '5');
    await fire(p.el['add-entry-btn'], 'click');
    check('Añadir ejercicio suma una fila y conserva lo escrito en la otra', rows(p).length === 2 && controls(rows(p)[0]).sets.value === '5');
    await type(controls(rows(p)[1]).exercise, 'id-dom');
    await fire(controls(rows(p)[1]).up, 'click');
    check('↑ sube la segunda entrada', controls(rows(p)[0]).exercise.value === 'id-dom' && controls(rows(p)[1]).sets.value === '5');
    await fire(controls(rows(p)[0]).down, 'click');
    check('↓ la vuelve a bajar', controls(rows(p)[1]).exercise.value === 'id-dom');
    check('  los controles se nombran con su posición (aria-label)', controls(rows(p)[1]).sets.attrs['aria-label'] === 'Series de la entrada 2' && controls(rows(p)[1]).up.attrs['aria-label'] === 'Subir la entrada 2');
    await fire(controls(rows(p)[0]).remove, 'click');
    check('Quitar deja solo la otra', rows(p).length === 1 && controls(rows(p)[0]).exercise.value === 'id-dom');
    for (let i = 0; i < 30; i++) await fire(p.el['add-entry-btn'], 'click');
    check('no pasa de 30 entradas y avisa', rows(p).length === 30 && p.toasts().some(t => t.classes.includes('toast--warning')));
}

console.log('== Ejercicios unilaterales ==');
{
    const CURL = { id: 'id-curl', name: 'Curl a una mano', notes: null, videoUrl: null, unilateral: true };
    const BRAZO = {
        id: 'id-brazo', name: 'Brazo',
        entries: [
            { exercise: { id: 'id-curl', name: 'Curl a una mano', videoUrl: null, unilateral: true }, sets: 4, repsMin: 8, repsMax: 12, weightKg: 10 },
            { exercise: { id: 'id-press', name: 'Press', videoUrl: null, unilateral: false }, sets: 3, repsMin: 6, repsMax: 6, weightKg: null },
        ],
    };
    const created = { status: 201, json: { code: null, data: { routine: BRAZO } } };
    const p = await open([exercisesOk([{ ...PRESS, unilateral: false }, CURL]), routinesOk([BRAZO]), created, routinesOk([BRAZO])]);
    const lines = entryLines(cards(p)[0]);
    await fire(p.el['new-btn'], 'click');
    check('en la tarjeta, la entrada unilateral dice que las series son por lado', lines[0].textContent === 'Curl a una mano — 4 × 8-12 por lado · 10 kg' && lines[1].textContent === 'Press — 3 × 6 · peso corporal', lines.map(l => l.textContent).join(' | '));
    const hint = row => row.children[1].children[2];
    check('con un ejercicio bilateral elegido, no hay aviso de lados', hint(rows(p)[0])?.classList.contains('hidden') && hint(rows(p)[0]).textContent === '');
    await type(controls(rows(p)[0]).exercise, 'id-curl');
    check('al elegir uno unilateral: "× 2 lados = 6" con las 3 series de partida', !hint(rows(p)[0]).classList.contains('hidden') && hint(rows(p)[0]).textContent === '× 2 lados = 6', hint(rows(p)[0])?.textContent);
    check('  el aviso se anuncia al cambiar (aria-live)', hint(rows(p)[0]).attrs['aria-live'] === 'polite');
    await type(controls(rows(p)[0]).sets, '4');
    check('  al escribir 4 series: "× 2 lados = 8"', hint(rows(p)[0]).textContent === '× 2 lados = 8', hint(rows(p)[0]).textContent);
    await type(controls(rows(p)[0]).sets, '4.5');
    check('  con unas series que no son un entero, sin cuenta', hint(rows(p)[0]).classList.contains('hidden'));
    await type(controls(rows(p)[0]).sets, '4');
    p.el['name'].value = 'Brazo';
    await fire(p.el['routine-form'], 'submit');
    check('  se guardan las series por lado (4), no las 8', p.fetches[2]?.body?.entries?.[0]?.sets === 4, JSON.stringify(p.fetches[2]?.body));
    await fire(action(cards(p)[0], 'Editar'), 'click');
    check('al editar una rutina con un unilateral, su fila ya muestra el aviso', hint(rows(p)[0]).textContent === '× 2 lados = 8' && hint(rows(p)[1]).classList.contains('hidden'));
    await type(controls(rows(p)[0]).exercise, 'id-press');
    check('  y lo quita al cambiar a uno bilateral', hint(rows(p)[0]).classList.contains('hidden'));
}

console.log('== Crear ==');
{
    const created = { status: 201, json: { code: null, msg: 'Rutina creada.', data: { routine: TORSO } } };
    const p = await open([exercisesOk([PRESS, DOM]), routinesOk([]), created, routinesOk([TORSO])]);
    p.el['name'].value = ' Torso ';
    const first = controls(rows(p)[0]);
    await type(first.sets, '4'); await type(first.repsMin, '8'); await type(first.repsMax, '12'); await type(first.weight, '22,5');
    await fire(p.el['add-entry-btn'], 'click');
    const second = controls(rows(p)[1]);
    await type(second.exercise, 'id-dom'); await type(second.repsMin, '5'); await type(second.repsMax, '5');
    await fire(p.el['routine-form'], 'submit');
    const post = p.fetches[2];
    check('sale POST /training/routines/create', post?.method === 'POST' && post.url === '/api/training/routines/create');
    check('  con el nombre tal cual, las entradas en orden y los números como números JSON', JSON.stringify(post?.body) === JSON.stringify({
        name: ' Torso ',
        entries: [
            { exerciseId: 'id-press', sets: 4, repsMin: 8, repsMax: 12, weightKg: 22.5 },
            { exerciseId: 'id-dom', sets: 3, repsMin: 5, repsMax: 5, weightKg: null },
        ],
    }), JSON.stringify(post?.body));
    check('  después recarga las rutinas, avisa y vuelve a un formulario limpio', p.fetches[3]?.url.endsWith('/training/routines') && cards(p).length === 1 && p.toasts().some(t => t.classes.includes('toast--success')) && rows(p).length === 1 && p.el['name'].value === '');
    check('  con la primera rutina ya creada, el formulario se cierra y vuelve el botón flotante', hidden(p, 'routine-form') && !hidden(p, 'new-btn') && !hidden(p, 'cancel-btn'));
}
{
    const LEGS = { id: 'id-legs', name: 'Pierna', entries: [] };
    const created = { status: 201, json: { code: null, data: { routine: LEGS } } };
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO]), created, routinesOk([LEGS, TORSO])]);
    await search(p, 'torso');
    await fire(p.el['new-btn'], 'click');
    p.el['name'].value = 'Pierna';
    await fire(p.el['routine-form'], 'submit');
    check('tras un alta se limpia la búsqueda y se ve la nueva', p.el['search'].value === '' && names(p).includes('Pierna'), JSON.stringify(names(p)));
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([])]);
    const cases = [
        ['nombre en blanco', () => { p.el['name'].value = '  '; }, 'name'],
        ['series 0', async () => { p.el['name'].value = 'Torso'; await type(controls(rows(p)[0]).sets, '0'); }, 'entries'],
        ['series con decimales', async () => { await type(controls(rows(p)[0]).sets, '3.5'); }, 'entries'],
        ['mínimo > máximo', async () => { await type(controls(rows(p)[0]).sets, '3'); await type(controls(rows(p)[0]).repsMin, '12'); await type(controls(rows(p)[0]).repsMax, '8'); }, 'entries'],
        ['peso con 3 decimales', async () => { await type(controls(rows(p)[0]).repsMin, '8'); await type(controls(rows(p)[0]).weight, '12.125'); }, 'entries'],
        ['peso 0', async () => { await type(controls(rows(p)[0]).weight, '0'); }, 'entries'],
        ['peso de más de 1000', async () => { await type(controls(rows(p)[0]).weight, '1000.5'); }, 'entries'],
    ];
    for (const [name, prepare, where] of cases) {
        await prepare();
        await fire(p.el['routine-form'], 'submit');
        check(`${name}: no sale petición y avisa bajo ${where === 'name' ? 'el nombre' : 'las entradas'} (role=alert)`,
            p.fetches.length === 2 && fieldError()?.attrs.role === 'alert' && p.el[where].attrs['aria-describedby'] === 'field-error'
            && all.filter(e => e.id === 'field-error' && !e.removed).length === 1, fieldError()?.textContent);
    }
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([]), { status: 409, json: { code: 'UNIQUE_EXCEPTION', msg: 'Ya tienes una rutina con ese nombre.' } }]);
    p.el['name'].value = 'Torso';
    await fire(p.el['routine-form'], 'submit');
    check('409: el mensaje del servidor va bajo el nombre y se conserva lo escrito', fieldError()?.textContent === 'Ya tienes una rutina con ese nombre.' && p.el['name'].value === 'Torso' && p.el['name'].classList.contains('error'));
}
{
    const p = await open([exercisesOk([PRESS, DOM]), routinesOk([]), { status: 400, json: { code: 'INVALID_INPUT', msg: 'x' } }, exercisesOk([PRESS])]);
    p.el['name'].value = 'Torso';
    await fire(p.el['add-entry-btn'], 'click');
    await type(controls(rows(p)[1]).exercise, 'id-dom');
    await fire(p.el['routine-form'], 'submit');
    check('400 INVALID_INPUT (otra pestaña borró un ejercicio): aviso bajo las entradas y recarga los ejercicios', fieldError()?.attrs.role === 'alert' && p.el['entries'].classList.contains('error') && p.fetches[3]?.url.endsWith('/training/exercises'));
    check('  conserva lo escrito y el selector ya solo ofrece los que existen', rows(p).length === 2 && p.el['name'].value === 'Torso' && controls(rows(p)[1]).exercise.children.length === 1);
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([]), { network: true }]);
    p.el['name'].value = 'Torso';
    await fire(p.el['routine-form'], 'submit');
    check('sin servidor: aviso de conexión, se conserva lo escrito y el botón vuelve a estar activo', p.toasts().some(t => /conectar/.test(t.text)) && p.el['name'].value === 'Torso' && p.el['save-btn'].disabled === false);
}

console.log('== Editar ==');
{
    const updated = { status: 200, json: { code: null, data: { routine: TORSO } } };
    const p = await open([exercisesOk([PRESS, DOM]), routinesOk([TORSO]), updated, routinesOk([TORSO])]);
    await fire(action(cards(p)[0], 'Editar'), 'click');
    check('Editar rellena el nombre y una fila por entrada, en orden', p.el['name'].value === 'Torso' && rows(p).length === 2 && controls(rows(p)[0]).exercise.value === 'id-press' && controls(rows(p)[0]).weight.value === '22.5' && controls(rows(p)[1]).weight.value === '');
    check('  abre el formulario con el título de edición y oculta el botón flotante', p.el['form-title'].textContent === 'Editar rutina' && !hidden(p, 'routine-form') && !hidden(p, 'cancel-btn') && hidden(p, 'new-btn'));
    await fire(controls(rows(p)[1]).up, 'click');
    await fire(p.el['routine-form'], 'submit');
    check('al guardar sale POST /training/routines/update con el id y la lista entera reordenada', p.fetches[2]?.url === '/api/training/routines/update' && p.fetches[2].body.id === 'id-torso' && p.fetches[2].body.entries.map(e => e.exerciseId).join() === 'id-dom,id-press');
    check('  después vuelve al alta y se cierra', p.el['form-title'].textContent === 'Nueva rutina' && hidden(p, 'routine-form') && !hidden(p, 'new-btn'));
}
{
    const p = await open([exercisesOk([PRESS, DOM]), routinesOk([TORSO]), { status: 404, json: { code: 'NOT_FOUND', msg: 'La rutina no existe.' } }, routinesOk([])]);
    await fire(action(cards(p)[0], 'Editar'), 'click');
    await fire(p.el['routine-form'], 'submit');
    check('404 al editar (la borró otra pestaña): aviso, vuelve al alta y recarga', p.toasts().some(t => t.classes.includes('toast--warning')) && p.el['form-title'].textContent === 'Nueva rutina' && cards(p).length === 0);
}
{
    const p = await open([exercisesOk([PRESS, DOM]), routinesOk([TORSO])]);
    await fire(action(cards(p)[0], 'Editar'), 'click');
    await fire(p.el['cancel-btn'], 'click');
    check('Cancelar edición: formulario de alta con una entrada vacía', p.el['form-title'].textContent === 'Nueva rutina' && p.el['name'].value === '' && rows(p).length === 1);
    check('  cerrado y con el foco en el botón flotante', hidden(p, 'routine-form') && !hidden(p, 'new-btn') && p.el['new-btn'].focused === true);
}
{
    const updated = { status: 200, json: { code: null, data: { routine: TORSO } } };
    const LEGS = { id: 'id-legs', name: 'Pierna', entries: [] };
    const p = await open([exercisesOk([PRESS, DOM]), routinesOk([LEGS, TORSO]), updated, routinesOk([LEGS, TORSO])]);
    await search(p, 'tor');
    await fire(action(cards(p)[0], 'Editar'), 'click');
    await fire(p.el['routine-form'], 'submit');
    check('al editar se conserva la búsqueda', p.el['search'].value === 'tor' && JSON.stringify(names(p)) === '["Torso"]', JSON.stringify(names(p)));
}

console.log('== Borrar ==');
{
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO])], { confirmAnswer: false });
    await fire(action(cards(p)[0], 'Borrar'), 'click');
    check('si no se confirma, no sale ninguna petición; la pregunta nombra la rutina', p.fetches.length === 2 && p.confirms[0]?.includes('"Torso"'));
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO]), { status: 200, json: { code: null, msg: 'Rutina eliminada.' } }, routinesOk([])]);
    await fire(action(cards(p)[0], 'Borrar'), 'click');
    check('confirmado: POST /training/routines/delete con el id y nada más, y recarga', p.fetches[2]?.url === '/api/training/routines/delete' && JSON.stringify(p.fetches[2].body) === JSON.stringify({ id: 'id-torso' }) && cards(p).length === 0);
    check('  al borrar la última, el formulario de alta sale abierto y sin "Cancelar"', !hidden(p, 'routine-form') && hidden(p, 'cancel-btn') && hidden(p, 'search-box'));
}
{
    const LEGS = { id: 'id-legs', name: 'Pierna', entries: [] };
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO, LEGS]), { status: 200, json: { code: null } }, routinesOk([LEGS])]);
    await fire(action(cards(p)[0], 'Editar'), 'click');
    await fire(action(cards(p)[0], 'Borrar'), 'click');
    check('borrar la rutina que se está editando cierra el formulario', hidden(p, 'routine-form') && p.el['form-title'].textContent === 'Nueva rutina');
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO]), { status: 500, json: { code: 'SERVER_ERROR', msg: 'Ha ocurrido un error en el servidor.' } }]);
    await fire(action(cards(p)[0], 'Borrar'), 'click');
    check('si el borrado falla: aviso y no recarga', p.toasts().some(t => t.classes.includes('toast--error')) && p.fetches.length === 3);
}

console.log('== Sesión en curso ==');
/** La sesión en curso de la cuenta (la API la manda con el nombre que tenía la rutina al pedirla). */
const inProgressOf = (routineId, o = {}) => ({
    id: '019b1c2e-0000-7000-8000-0000000000aa', routineId, routineName: 'Nombre viejo', startedAt: '2026-12-07T16:50:00Z', version: 2, completedSets: [], ...o,
});
const LEGS = { id: 'id-legs', name: 'Pierna <b>dura</b>', entries: [] };
const notice = p => p.el['in-progress-msg'];
{
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO, LEGS])]);
    check('se pide la sesión en curso con el access token',
        p.inProgressFetches.length === 1 && p.inProgressFetches[0].method === 'GET' && p.inProgressFetches[0].auth === 'Bearer token-de-prueba');
    check('  sin ninguna: sin aviso y todas dicen "Entrenar"', notice(p).classList.contains('hidden') && cards(p).every(c => action(c, 'Entrenar') !== undefined));
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO, LEGS])], { inProgress: [inProgressOk(inProgressOf('id-legs'))] });
    const [text, link] = notice(p).children;
    check('con una en curso: aviso con el nombre de la rutina (el de ahora, como texto) y cuándo empezó',
        !notice(p).classList.contains('hidden') && /^Tienes una sesión en curso de «Pierna <b>dura<\/b>», empezada el .+\. $/.test(text?.textContent ?? ''), text?.textContent);
    check('  y un enlace "Continuarla" a su página de entrenar', link?.tagName === 'a' && link.textContent === 'Continuarla' && link.href === '../Workout/workout.html#id-legs');
    const continueLink = action(cards(p)[1], 'Continuar');
    check('  en su tarjeta, "Entrenar" pasa a "Continuar", con el mismo enlace y marcado', continueLink?.href === '../Workout/workout.html#id-legs'
        && continueLink.classList.contains('routine__train--continue') && action(cards(p)[1], 'Entrenar') === undefined);
    check('  las demás siguen con "Entrenar"', action(cards(p)[0], 'Entrenar') !== undefined && !action(cards(p)[0], 'Entrenar').classList.contains('routine__train--continue'));
    check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO])], { inProgress: [inProgressOk(inProgressOf('id-legs', { startedAt: 'nunca' }))] });
    check('una en curso de una rutina que no está en la lista: sin aviso', notice(p).classList.contains('hidden') && action(cards(p)[0], 'Entrenar') !== undefined);
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO])], { inProgress: [inProgressOk(inProgressOf('id-torso', { startedAt: 'nunca' }))] });
    check('una fecha que no se entiende: el aviso sin "empezada el"', notice(p).children[0]?.textContent === 'Tienes una sesión en curso de «Torso». ', notice(p).children[0]?.textContent);
}
for (const [name, inProgress] of [
    ['un 500', { status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }],
    ['sin red', { network: true }],
    ['una respuesta sin la forma esperada', inProgressOk('id-torso')],
]) {
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO])], { inProgress: [inProgress] });
    check(`si falla (${name}): sin aviso ni error, y las rutinas se ven igual`, notice(p).classList.contains('hidden') && cards(p).length === 1 && p.toasts().length === 0);
}
{
    const p = await open([exercisesOk([PRESS]), routinesOk([TORSO]), { status: 200, json: { code: null, msg: 'Rutina eliminada.' } }, routinesOk([])],
        { inProgress: [inProgressOk(inProgressOf('id-torso')), inProgressOk(null)] });
    check('con la sesión en curso de una rutina…', !notice(p).classList.contains('hidden'));
    await fire(action(cards(p)[0], 'Borrar'), 'click');
    check('  al borrarla (la API borra también su sesión en curso) se vuelve a mirar y el aviso se va',
        p.inProgressFetches.length === 2 && notice(p).classList.contains('hidden') && notice(p).children.length === 0);
}

finish();
