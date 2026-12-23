// Recorre la página "Mis ejercicios" con un navegador de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/exercises.test.mjs`.
// Sirve para ver qué peticiones salen, qué se pinta y cómo reacciona a cada `code`; no prueba el CSS ni el DOM real.
import { pathToFileURL } from 'node:url';
import path from 'node:path';

import { ROOT as root } from './support/harness.mjs';
let failures = 0;
function check(desc, ok, detail = '') {
    if (!ok) failures++;
    console.log(`${ok ? 'ok   ' : 'FALLA'} ${desc}${detail ? '  → ' + detail : ''}`);
}

let innerHtmlWrites = 0;
let all = [];
class FakeElement {
    constructor(tag) {
        this.tagName = tag; this.id = ''; this.value = ''; this.textContent = ''; this.innerText = '';
        this.children = []; this.listeners = {}; this.removed = false; this.attrs = {}; this.after_ = [];
        this.disabled = false; this.checked = false; this.href = ''; this.target = ''; this.rel = ''; this.type = '';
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

const PAGE_IDS = ['exercise-form', 'form-title', 'name', 'notes', 'videoUrl', 'unilateral', 'save-btn', 'cancel-btn', 'exercise-list', 'empty-msg',
    'new-btn', 'search-box', 'search', 'search-count', 'no-match-msg'];
let n = 0;

/** Abre la página con una sesión ya guardada (token y copia del perfil) y esas respuestas del servidor, en orden. */
async function open(responses, { confirmAnswer = true } = {}) {
    all = []; innerHtmlWrites = 0;
    const byId = {};
    for (const id of PAGE_IDS) { const el = new FakeElement('x'); el.id = id; byId[id] = el; }
    // Como en el HTML: formulario, buscador y avisos empiezan ocultos.
    for (const id of ['exercise-form', 'search-box', 'empty-msg', 'no-match-msg']) byId[id].classList.add('hidden');
    byId['exercise-form'].reset = () => { for (const f of ['name', 'notes', 'videoUrl']) byId[f].value = ''; byId['unilateral'].checked = false; };
    const body = new FakeElement('body');
    const fetches = [];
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
        fetches.push({ url, method: config.method, body: config.body ? JSON.parse(config.body) : null, auth: config.headers.Authorization });
        const r = responses.shift() ?? { status: 500, json: { code: 'SERVER_ERROR', msg: 'sin respuesta preparada' } };
        if (r.network) throw new Error('Failed to fetch');
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    await quiet(() => import(pathToFileURL(path.join(root, 'frontend/Training/Exercises/exercises.js')).href + '?p' + (++n)));
    await settle();
    const toasts = () => body.children.filter(c => !c.removed).map(t => ({ classes: [...['toast--error', 'toast--success', 'toast--warning'].filter(c => t.classList.contains(c))], text: t.children[0]?.innerText }));
    return { el: byId, fetches, confirms, toasts, body };
}

async function quiet(fn) { const l = console.log; console.log = () => {}; try { return await fn(); } finally { console.log = l; } }
async function settle() { for (let i = 0; i < 10; i++) await new Promise(r => setImmediate(r)); }
async function fire(target, type, ev = { preventDefault() {} }) { await quiet(async () => { for (const fn of target.listeners[type] ?? []) await fn(ev); }); await settle(); }
const list = (exercises) => ({ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { exercises } } });
const cards = p => p.el['exercise-list'].children;
/** El primer descendiente con esa clase, a cualquier profundidad. */
const part = (el, cls) => { for (const c of el.children) { if (c.classList.contains(cls)) return c; const d = part(c, cls); if (d) return d; } return undefined; };
const buttons = card => part(card, 'exercise__actions').children;
const hidden = (p, id) => p.el[id].classList.contains('hidden');
const names = p => cards(p).map(c => part(c, 'exercise__name').textContent);
async function search(p, text) { p.el['search'].value = text; await fire(p.el['search'], 'input'); }
const fieldError = p => all.find(e => e.id === 'field-error' && !e.removed);

const PRESS = { id: 'id-press', name: 'Press <img src=x onerror=alert(1)>', notes: 'Bajar lento\nSin rebote', videoUrl: 'https://example.com/p.gif', unilateral: false };
const MALO = { id: 'id-malo', name: 'Malo', notes: null, videoUrl: 'javascript:alert(1)', unilateral: false };
const CURL = { id: 'id-curl', name: 'Curl a una mano', notes: null, videoUrl: null, unilateral: true };

console.log('== Cargar la lista ==');
{
    const p = await open([list([PRESS, MALO])]);
    check('sale GET /training/exercises con el access token', p.fetches.length === 1 && p.fetches[0].method === 'GET' && p.fetches[0].url === '/api/training/exercises' && p.fetches[0].auth === 'Bearer token-de-prueba', JSON.stringify(p.fetches[0]));
    check('se pinta una tarjeta por ejercicio', cards(p).length === 2);
    check('el nombre va como texto, sin interpretarse', part(cards(p)[0], 'exercise__name').textContent === PRESS.name);
    check('las notas van como texto, con sus saltos', part(cards(p)[0], 'exercise__notes')?.textContent === PRESS.notes);
    const link = part(cards(p)[0], 'exercise__link');
    check('el enlace https abre en otra pestaña con noopener noreferrer', link?.href === PRESS.videoUrl && link.target === '_blank' && link.rel === 'noopener noreferrer');
    check('un enlace javascript: no se pinta', part(cards(p)[1], 'exercise__link') === undefined);
    check('sin notas, no hay párrafo de notas', part(cards(p)[1], 'exercise__notes') === undefined);
    check('el aviso de lista vacía sigue oculto', p.el['empty-msg'].classList.contains('hidden'));
    check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
    check('un ejercicio bilateral no lleva la etiqueta "Unilateral"', part(cards(p)[0], 'exercise__tag') === undefined);
    check('cada fila lleva la loseta (exercise) y el modificador de fila (exercise--row)', cards(p).every(c => c.classList.contains('exercise') && c.classList.contains('exercise--row')));
    check('cada fila es un <details> con el nombre en el <summary>', part(cards(p)[0], 'exercise__details')?.tagName === 'details' && part(part(cards(p)[0], 'exercise__summary'), 'exercise__name') !== undefined);
    check('  las notas y el enlace van en el desplegable, fuera del resumen', part(part(cards(p)[0], 'exercise__body'), 'exercise__notes') !== undefined && part(part(cards(p)[0], 'exercise__summary'), 'exercise__link') === undefined);
    check('  los botones van fuera del <details>', part(part(cards(p)[0], 'exercise__details'), 'exercise__actions') === undefined && part(cards(p)[0], 'exercise__actions') !== undefined);
    check('sin notas ni enlace, el desplegable lo dice', part(cards(p)[1], 'exercise__none')?.textContent === 'Sin notas ni enlace.');
    check('con ejercicios, el formulario empieza oculto y el botón flotante visible', hidden(p, 'exercise-form') && !hidden(p, 'new-btn'));
    check('  el buscador se ve, con el total', !hidden(p, 'search-box') && p.el['search-count'].textContent === '2 ejercicios');
}
{
    const p = await open([list([CURL, { ...PRESS, unilateral: 'true' }])]);
    check('un ejercicio unilateral lleva la etiqueta "Unilateral"', part(cards(p)[0], 'exercise__tag')?.textContent === 'Unilateral');
    check('  solo con un booleano true (un texto "true" no cuenta)', part(cards(p)[1], 'exercise__tag') === undefined);
    check('  y va dentro del resumen, junto al nombre', part(part(cards(p)[0], 'exercise__summary'), 'exercise__tag') !== undefined);
}
{
    const p = await open([list([])]);
    check('lista vacía: se muestra el aviso', !p.el['empty-msg'].classList.contains('hidden') && cards(p).length === 0);
    check('  el formulario de alta sale abierto, sin "Cancelar" y sin botón flotante', !hidden(p, 'exercise-form') && hidden(p, 'cancel-btn') && hidden(p, 'new-btn'));
    check('  sin buscador', hidden(p, 'search-box'));
    await fire(p.el['cancel-btn'], 'click');
    check('  y no se cierra (es lo único que se puede hacer)', !hidden(p, 'exercise-form'));
}
{
    const p = await open([{ status: 500, json: { code: 'SERVER_ERROR', msg: 'x' } }]);
    check('si el listado falla: aviso de error', p.toasts().some(t => t.classes.includes('toast--error')), JSON.stringify(p.toasts()));
    check('  el formulario no se abre solo (no se sabe si hay ejercicios)', hidden(p, 'exercise-form') && !hidden(p, 'new-btn'));
    await fire(p.el['new-btn'], 'click');
    await fire(p.el['cancel-btn'], 'click');
    check('  abierto a mano, "Cancelar" lo cierra', hidden(p, 'exercise-form') && !hidden(p, 'new-btn'));
}

console.log('== Buscar ==');
{
    const BICEPS = { id: 'id-biceps', name: 'Curl de BÍCEPS', notes: null, videoUrl: null, unilateral: false };
    const SENTADILLA = { id: 'id-sent', name: 'Sentadilla', notes: null, videoUrl: null, unilateral: false };
    const p = await open([list([CURL, BICEPS, SENTADILLA])]);
    await search(p, 'curl');
    check('filtra por lo que contiene el nombre, sin pedir nada al servidor', JSON.stringify(names(p)) === JSON.stringify(['Curl a una mano', 'Curl de BÍCEPS']) && p.fetches.length === 1, JSON.stringify(names(p)));
    check('  el contador dice cuántos de cuántos', p.el['search-count'].textContent === '2 de 3');
    await search(p, '  biceps ');
    check('sin distinguir mayúsculas ni acentos, e ignorando espacios a los lados', JSON.stringify(names(p)) === JSON.stringify(['Curl de BÍCEPS']), JSON.stringify(names(p)));
    await search(p, 'MANO');
    check('  en mayúsculas también', JSON.stringify(names(p)) === JSON.stringify(['Curl a una mano']));
    await search(p, 'remo <b>');
    check('sin coincidencias: lista vacía y aviso que nombra lo buscado, como texto', cards(p).length === 0 && !hidden(p, 'no-match-msg') && p.el['no-match-msg'].textContent === 'Ningún ejercicio coincide con «remo <b>».');
    check('  no es el aviso de "todavía no tienes ejercicios"', hidden(p, 'empty-msg') && p.el['search-count'].textContent === '0 de 3');
    await search(p, '');
    check('búsqueda vacía: todos, sin aviso y con el total', cards(p).length === 3 && hidden(p, 'no-match-msg') && p.el['search-count'].textContent === '3 ejercicios');
    check('  nada escribe innerHTML', innerHtmlWrites === 0);
}
{
    const p = await open([list([CURL])]);
    check('con un solo ejercicio, el contador va en singular', p.el['search-count'].textContent === '1 ejercicio');
}

console.log('== Crear ==');
{
    const p = await open([list([]), { status: 201, json: { code: null, msg: 'Ejercicio creado.', data: { exercise: PRESS } } }, list([PRESS])]);
    p.el['name'].value = ' Press '; p.el['notes'].value = 'Bajar lento'; p.el['videoUrl'].value = 'https://example.com/p.gif';
    await fire(p.el['exercise-form'], 'submit');
    const post = p.fetches[1];
    check('sale POST /training/exercises/create', post?.method === 'POST' && post.url === '/api/training/exercises/create');
    check('  con los campos tal cual, bilateral sin marcar y sin id', JSON.stringify(post?.body) === JSON.stringify({ name: ' Press ', notes: 'Bajar lento', videoUrl: 'https://example.com/p.gif', unilateral: false }), JSON.stringify(post?.body));
    check('  después vuelve a pedir la lista y la pinta', p.fetches[2]?.method === 'GET' && cards(p).length === 1);
    check('  aviso de éxito y formulario vacío', p.toasts().some(t => t.classes.includes('toast--success')) && p.el['name'].value === '');
    check('  el botón vuelve a estar activo', p.el['save-btn'].disabled === false);
    check('  con el primer ejercicio ya creado, el formulario se cierra y vuelve el botón flotante', hidden(p, 'exercise-form') && !hidden(p, 'new-btn') && !hidden(p, 'cancel-btn'));
}
{
    const REMO = { id: 'id-remo', name: 'Remo', notes: null, videoUrl: null, unilateral: false };
    const p = await open([list([CURL]), { status: 201, json: { data: { exercise: REMO } } }, list([CURL, REMO])]);
    await fire(p.el['new-btn'], 'click');
    check('el botón flotante abre el formulario de alta vacío y se oculta', !hidden(p, 'exercise-form') && hidden(p, 'new-btn') && p.el['form-title'].textContent === 'Nuevo ejercicio' && p.el['name'].focused === true);
    await search(p, 'curl');
    p.el['name'].value = 'Remo';
    await fire(p.el['exercise-form'], 'submit');
    check('tras un alta se limpia la búsqueda y se ve el nuevo', p.el['search'].value === '' && names(p).includes('Remo'), JSON.stringify(names(p)));
}
{
    const p = await open([list([CURL])]);
    await fire(p.el['new-btn'], 'click');
    p.el['name'].value = 'a medias';
    await fire(p.el['cancel-btn'], 'click');
    check('Cancelar el alta: cierra, vacía y devuelve el foco al botón flotante', hidden(p, 'exercise-form') && p.el['name'].value === '' && !hidden(p, 'new-btn') && p.el['new-btn'].focused === true);
}
{
    const p = await open([list([]), { status: 201, json: { code: null, msg: 'Ejercicio creado.', data: { exercise: CURL } } }, list([CURL])]);
    p.el['name'].value = 'Curl a una mano'; p.el['unilateral'].checked = true;
    await fire(p.el['exercise-form'], 'submit');
    check('con "Unilateral" marcada, el alta manda unilateral: true', p.fetches[1]?.body?.unilateral === true, JSON.stringify(p.fetches[1]?.body));
    check('  y al terminar la casilla queda sin marcar', p.el['unilateral'].checked === false);
}
{
    const p = await open([list([])]);
    p.el['name'].value = '   ';
    await fire(p.el['exercise-form'], 'submit');
    check('nombre en blanco: no sale ninguna petición', p.fetches.length === 1);
    check('  aviso en el campo, anunciado (role=alert) y enlazado (aria-describedby)', fieldError(p)?.attrs.role === 'alert' && p.el['name'].attrs['aria-describedby'] === 'field-error' && p.el['name'].classList.contains('error'));
    p.el['name'].value = 'Press'; p.el['videoUrl'].value = 'http://example.com/v';
    await fire(p.el['exercise-form'], 'submit');
    check('enlace http: tampoco sale petición y el aviso pasa al enlace (uno solo)', p.fetches.length === 1 && p.el['videoUrl'].classList.contains('error') && !p.el['name'].classList.contains('error') && all.filter(e => e.id === 'field-error' && !e.removed).length === 1);
}
{
    const p = await open([list([]), { status: 409, json: { code: 'UNIQUE_EXCEPTION', msg: 'Ya tienes un ejercicio con ese nombre.' } }]);
    p.el['name'].value = 'Press';
    await fire(p.el['exercise-form'], 'submit');
    check('409: el mensaje del servidor va bajo el nombre y no se recarga la lista', fieldError(p)?.textContent === 'Ya tienes un ejercicio con ese nombre.' && p.fetches.length === 2);
    check('  el formulario conserva lo escrito', p.el['name'].value === 'Press');
}
{
    const p = await open([list([]), { network: true }]);
    p.el['name'].value = 'Press';
    await fire(p.el['exercise-form'], 'submit');
    check('sin servidor: aviso de conexión y se conserva lo escrito', p.toasts().some(t => /conectar/.test(t.text)) && p.el['name'].value === 'Press');
}

console.log('== Editar ==');
{
    const p = await open([list([PRESS]), { status: 200, json: { code: null, data: { exercise: PRESS } } }, list([PRESS])]);
    await fire(buttons(cards(p)[0])[0], 'click');
    check('Editar rellena el formulario con el ejercicio', p.el['name'].value === PRESS.name && p.el['notes'].value === PRESS.notes && p.el['videoUrl'].value === PRESS.videoUrl && p.el['unilateral'].checked === false);
    check('  abre el formulario con el título de edición y oculta el botón flotante', p.el['form-title'].textContent === 'Editar ejercicio' && !hidden(p, 'exercise-form') && !hidden(p, 'cancel-btn') && hidden(p, 'new-btn'));
    p.el['notes'].value = '';
    await fire(p.el['exercise-form'], 'submit');
    check('al guardar sale POST /training/exercises/update con el id', p.fetches[1]?.url === '/api/training/exercises/update' && p.fetches[1].body.id === 'id-press' && p.fetches[1].body.notes === '');
    check('  después vuelve al alta y se cierra', p.el['form-title'].textContent === 'Nuevo ejercicio' && hidden(p, 'exercise-form') && !hidden(p, 'new-btn'));
    p.el['name'].value = 'Otro';
    await quiet(async () => {}); // el siguiente envío ya es un alta
}
{
    const p = await open([list([PRESS]), { status: 404, json: { code: 'NOT_FOUND', msg: 'El ejercicio no existe.' } }, list([])]);
    await fire(buttons(cards(p)[0])[0], 'click');
    await fire(p.el['exercise-form'], 'submit');
    check('404 al editar (lo borró otra pestaña): aviso, vuelve al alta y recarga', p.toasts().some(t => t.classes.includes('toast--warning')) && p.el['form-title'].textContent === 'Nuevo ejercicio' && p.fetches[2]?.method === 'GET' && cards(p).length === 0);
}
{
    const p = await open([list([PRESS]), list([PRESS])]);
    await fire(buttons(cards(p)[0])[0], 'click');
    await fire(p.el['cancel-btn'], 'click');
    p.el['name'].value = 'Nuevo';
    const pending = [{ status: 201, json: { data: { exercise: PRESS } } }];
    globalThis.fetch = (orig => async (url, config) => { p.fetches.push({ url, body: JSON.parse(config.body ?? 'null') }); const r = pending.shift() ?? list([]); return { ok: true, status: r.status, json: async () => r.json }; })();
    await fire(p.el['exercise-form'], 'submit');
    check('Cancelar edición: el siguiente envío es un alta sin id', p.fetches.at(-2)?.url.endsWith('/create') && !('id' in (p.fetches.at(-2)?.body ?? {})), JSON.stringify(p.fetches.at(-2)));
}

{
    const p = await open([list([CURL]), { status: 200, json: { code: null, data: { exercise: { ...CURL, unilateral: false } } } }, list([])]);
    await fire(buttons(cards(p)[0])[0], 'click');
    check('Editar un unilateral marca la casilla', p.el['unilateral'].checked === true);
    p.el['unilateral'].checked = false;
    await fire(p.el['exercise-form'], 'submit');
    check('  desmarcarla y guardar manda unilateral: false', p.fetches[1]?.url.endsWith('/update') && p.fetches[1].body.unilateral === false, JSON.stringify(p.fetches[1]?.body));
}
{
    const p = await open([list([CURL])]);
    await fire(buttons(cards(p)[0])[0], 'click');
    await fire(p.el['cancel-btn'], 'click');
    check('Cancelar edición deja la casilla sin marcar', p.el['unilateral'].checked === false);
}
{
    const p = await open([list([CURL, PRESS]), { status: 200, json: { data: { exercise: CURL } } }, list([CURL, PRESS])]);
    await search(p, 'curl');
    await fire(buttons(cards(p)[0])[0], 'click');
    await fire(p.el['exercise-form'], 'submit');
    check('al editar se conserva la búsqueda', p.el['search'].value === 'curl' && JSON.stringify(names(p)) === JSON.stringify(['Curl a una mano']), JSON.stringify(names(p)));
}
{
    const p = await open([list([CURL, PRESS]), { status: 200, json: { code: null } }, list([PRESS])]);
    await fire(buttons(cards(p)[0])[0], 'click');
    await fire(buttons(cards(p)[0])[1], 'click');
    check('borrar el ejercicio que se está editando cierra el formulario', hidden(p, 'exercise-form') && p.el['form-title'].textContent === 'Nuevo ejercicio');
}
{
    const p = await open([list([CURL]), { status: 200, json: { code: null } }, list([])]);
    await fire(buttons(cards(p)[0])[1], 'click');
    check('borrar el último ejercicio abre el formulario de alta, sin "Cancelar"', !hidden(p, 'exercise-form') && hidden(p, 'cancel-btn') && hidden(p, 'search-box'));
}

console.log('== Borrar ==');
{
    const p = await open([list([PRESS])], { confirmAnswer: false });
    await fire(buttons(cards(p)[0])[1], 'click');
    check('si no se confirma, no sale ninguna petición', p.fetches.length === 1 && p.confirms.length === 1);
    check('  la pregunta nombra el ejercicio', p.confirms[0]?.includes(PRESS.name));
}
{
    const p = await open([list([PRESS]), { status: 200, json: { code: null, msg: 'Ejercicio eliminado.' } }, list([])]);
    await fire(buttons(cards(p)[0])[1], 'click');
    check('confirmado: POST /training/exercises/delete con el id y nada más', p.fetches[1]?.url === '/api/training/exercises/delete' && JSON.stringify(p.fetches[1].body) === JSON.stringify({ id: 'id-press' }));
    check('  recarga la lista', p.fetches[2]?.method === 'GET' && cards(p).length === 0);
}
{
    const p = await open([list([PRESS]), { status: 500, json: { code: 'SERVER_ERROR', msg: 'Ha ocurrido un error en el servidor.' } }]);
    await fire(buttons(cards(p)[0])[1], 'click');
    check('si el borrado falla: aviso y no recarga', p.toasts().some(t => t.classes.includes('toast--error')) && p.fetches.length === 2);
}
{
    const inUse = { status: 409, json: { code: 'EXERCISE_IN_USE', msg: 'El ejercicio está en alguna de tus rutinas.', data: { routines: ['Torso', 'Día <b>1</b>'] } } };
    const p = await open([list([PRESS]), inUse]);
    await fire(buttons(cards(p)[0])[1], 'click');
    const warning = p.toasts().find(t => t.classes.includes('toast--warning'));
    check('409 EXERCISE_IN_USE: aviso que nombra las rutinas, como texto', warning?.text?.includes('"Torso"') && warning.text.includes('"Día <b>1</b>"'), JSON.stringify(p.toasts()));
    check('  no recarga la lista y el ejercicio sigue', p.fetches.length === 2 && cards(p).length === 1);
    check('  nada escribe innerHTML', innerHtmlWrites === 0);
}
{
    const p = await open([list([PRESS]), { status: 409, json: { code: 'EXERCISE_IN_USE', msg: 'x', data: { routines: [] } } }]);
    await fire(buttons(cards(p)[0])[1], 'click');
    check('EXERCISE_IN_USE sin nombres (lo detectó la base): aviso genérico', p.toasts().some(t => t.classes.includes('toast--warning') && /alguna de tus rutinas/.test(t.text)), JSON.stringify(p.toasts()));
}

console.log('== Navegación ==');
{
    const { PATHS_NAVIGATION } = await import(pathToFileURL(path.join(root, 'frontend/shared/jk-navigation/jk-navigation.js')).href + '?nav');
    check('jk-navigation enlaza "Mis ejercicios"', PATHS_NAVIGATION.some(l => l.title === 'Mis ejercicios' && l.path === '/Training/Exercises/exercises.html'));
    check('jk-navigation enlaza "Mis rutinas"', PATHS_NAVIGATION.some(l => l.title === 'Mis rutinas' && l.path === '/Training/Routines/routines.html'));
}

console.log(failures === 0 ? '\nTodo bien' : `\n${failures} fallo(s)`);
process.exit(failures === 0 ? 0 : 1);
