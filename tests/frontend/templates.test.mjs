// Recorre la página "Mis plantillas" y el formulario de actividad con un navegador de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/templates.test.mjs`.
// Sirve para ver qué peticiones salen, qué se pinta y cómo reacciona a cada `code`; no prueba el CSS ni el <dialog> real.
import { check, finish, importFresh, quiet } from './support/harness.mjs';

let innerHtmlWrites = 0;
let all = [];
let focused = null;
class FakeElement {
    constructor(tag) {
        this.tagName = tag; this.id = ''; this.value = ''; this.textContent = ''; this.innerText = '';
        this.children = []; this.listeners = {}; this.removed = false; this.attrs = {}; this.disabled = false;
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
    after(el) { this.error = el; }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    removeAttribute(k) { delete this.attrs[k]; }
    focus() { focused = this; }
    scrollIntoView() {}
    showModal() { this.open = true; }
    close() { this.open = false; for (const fn of this.listeners.close ?? []) fn(); }
    /** Todo lo que cuelga de este elemento, en el orden en que se lee. */
    tree() { return this.children.flatMap(c => [c, ...c.tree()]); }
    querySelector(tag) { return this.tree().find(e => e.tagName === tag) ?? null; }
    querySelectorAll() { return this.tree().filter(e => 'aria-invalid' in e.attrs); }
}

const PAGE_IDS = ['template-form', 'form-title', 'name', 'activities', 'no-activities-msg', 'add-activity-btn', 'save-btn', 'cancel-btn', 'template-list', 'empty-msg',
    'new-btn', 'search-box', 'search', 'search-count', 'no-match-msg'];
const realIntl = globalThis.Intl;

/** Abre la página con una sesión ya guardada y esas respuestas del servidor, en orden. `zone` es la del navegador. */
async function open(responses, { confirmAnswer = true, zone = 'America/Mexico_City' } = {}) {
    all = []; innerHtmlWrites = 0; focused = null;
    const byId = {};
    for (const id of PAGE_IDS) { const el = new FakeElement('x'); el.id = id; byId[id] = el; }
    // Como en el HTML: formulario, buscador y avisos empiezan ocultos.
    for (const id of ['template-form', 'empty-msg', 'search-box', 'no-match-msg']) byId[id].classList.add('hidden');
    byId['template-form'].reset = () => { byId['name'].value = ''; };
    const body = new FakeElement('body');
    const fetches = [];
    const confirms = [];
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    const win = {
        location: { replace(url) { this.replaced = url; } },
        document: {
            body,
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
    globalThis.Intl = { ...realIntl, DateTimeFormat: () => ({ resolvedOptions: () => ({ timeZone: zone }) }) };
    globalThis.fetch = async (url, config) => {
        fetches.push({ path: url.replace('/api', ''), method: config.method, body: config.body ? JSON.parse(config.body) : null, auth: config.headers.Authorization });
        const r = responses.shift() ?? { status: 500, json: { code: 'SERVER_ERROR', msg: 'sin respuesta preparada' } };
        if (r.network) throw new Error('Failed to fetch');
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    await importFresh('frontend/Planning/Templates/templates.js');
    await quiet(settle);
    const toasts = () => body.children.filter(c => c.classList.contains('toast') && !c.removed)
        .map(t => ({ kind: ['error', 'success', 'warning'].find(k => t.classList.contains(`toast--${k}`)), text: t.children[0]?.innerText }));
    const dialog = () => body.children.find(c => c.tagName === 'dialog' && !c.removed) ?? null;
    return { el: byId, fetches, confirms, toasts, dialog };
}

async function settle() { for (let i = 0; i < 10; i++) await new Promise(r => setImmediate(r)); }
async function fire(target, type, ev = { preventDefault() {} }) { await quiet(async () => { for (const fn of target.listeners[type] ?? []) await fn(ev); }); await quiet(settle); }
const click = target => fire(target, 'click');

const templatesOk = items => ({ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { templates: items } } });
const saved = (status = 200) => ({ status, json: { status: 'success', code: null, msg: 'ok', data: { template: OFFICE } } });
const fails = (status, code, msg = 'x') => ({ status, json: { status: 'error', code, msg, data: null } });

const cards = p => p.el['template-list'].children;
const rows = p => p.el['activities'].children;
const button = (element, text) => element.tree().find(e => e.tagName === 'button' && e.textContent === text);
/** Una actividad pintada: "horario | título | notas". */
const read = element => element.tree().filter(e => ['activity__time', 'activity__title', 'activity__notes'].some(c => e.classList.contains(c))).map(e => e.textContent).join(' | ');
const fieldError = () => all.find(e => e.id === 'field-error' && !e.removed);
/** El primer descendiente con esa clase. */
const part = (element, cls) => element.tree().find(e => e.classList.contains(cls));
/** Las actividades pintadas en la fila de una plantilla, dentro del desplegable. */
const cardLines = card => part(card, 'templates__activities').children;
const hidden = (p, id) => p.el[id].classList.contains('hidden');
const names = p => cards(p).map(c => part(c, 'exercise__name').textContent);
async function search(p, text) { p.el['search'].value = text; await fire(p.el['search'], 'input'); }
const save = p => fire(p.el['template-form'], 'submit');

/** Los controles del formulario de actividad abierto. */
function controls(p) {
    const tree = p.dialog().tree();
    const inputs = tree.filter(e => e.tagName === 'input');
    return {
        form: tree.find(e => e.tagName === 'form'), heading: tree.find(e => e.tagName === 'h2').textContent,
        title: inputs.find(i => i.type === 'text'), notes: tree.find(e => e.tagName === 'textarea'),
        start: inputs.filter(i => i.type === 'time')[0], end: inputs.filter(i => i.type === 'time')[1],
        radios: inputs.filter(i => i.type === 'radio'), help: tree.find(e => e.classList.contains('activity-dialog__help')),
        clear: button(p.dialog(), 'Quitar hora'), cancel: button(p.dialog(), 'Cancelar'),
        error: () => all.find(e => e.id === 'activity-error' && !e.removed),
    };
}
async function fill(p, { title, start, end, notes, color }) {
    const c = controls(p);
    if (title !== undefined) c.title.value = title;
    if (notes !== undefined) c.notes.value = notes;
    if (start !== undefined) { c.start.value = start; await fire(c.start, 'input'); }
    if (end !== undefined) { c.end.value = end; await fire(c.end, 'input'); }
    if (color !== undefined) for (const r of c.radios) r.checked = r.value === color;
}
async function addActivity(p, data) {
    await click(p.el['add-activity-btn']);
    await fill(p, data);
    await fire(controls(p).form, 'submit');
}

const OFFICE = {
    id: 'id-oficina', name: 'Oficina <img src=x onerror=alert(1)>',
    activities: [
        { id: 'a-pan', title: 'Comprar pan', notes: null, start: null, end: null, color: 'gray' },
        { id: 'a-trabajar', title: 'Trabajar', notes: 'Primero\nel correo', start: '09:00', end: '14:00', color: 'green' },
        { id: 'a-dormir', title: 'Dormir', notes: null, start: '23:00', end: '07:00', color: 'blue' },
    ],
};

console.log('== Cargar ==');
{
    const p = await open([templatesOk([OFFICE])]);
    check('sale GET /planning/templates con el access token', JSON.stringify(p.fetches) === JSON.stringify([{ path: '/planning/templates', method: 'GET', body: null, auth: 'Bearer token-de-prueba' }]), JSON.stringify(p.fetches));
    const card = cards(p)[0];
    check('una fila por plantilla, con el nombre como texto en el resumen de un <details>', cards(p).length === 1 && card.classList.contains('exercise--row') && part(card, 'exercise__details')?.tagName === 'details'
        && part(part(card, 'exercise__summary'), 'exercise__name')?.textContent === OFFICE.name);
    check('  las actividades van en el desplegable; Editar y Borrar, en la fila y fuera de él', part(part(card, 'exercise__body'), 'templates__activities') !== undefined
        && part(card, 'exercise__actions').children.map(b => b.textContent).join() === 'Editar,Borrar' && part(part(card, 'exercise__details'), 'exercise__actions') === undefined);
    check('con plantillas, el formulario empieza oculto y el botón flotante visible', hidden(p, 'template-form') && !hidden(p, 'new-btn'));
    check('  el buscador se ve, con el total', !hidden(p, 'search-box') && p.el['search-count'].textContent === '1 plantilla');
    const lines = cardLines(card);
    check('  cada actividad con su horario, su título y sus notas', lines.map(read).join(' / ') === 'Sin hora | Comprar pan / 09:00–14:00 | Trabajar | Primero\nel correo / 23:00–07:00 (día siguiente) | Dormir', lines.map(read).join(' / '));
    check('  y con la clase de su color', lines[1].children[0].classList.contains('activity--green'));
    check('el aviso de lista vacía sigue oculto', p.el['empty-msg'].classList.contains('hidden'));
    check('nada escribe innerHTML', innerHtmlWrites === 0);
}
{
    const p = await open([templatesOk([])]);
    check('sin plantillas: el aviso de lista vacía', !p.el['empty-msg'].classList.contains('hidden'));
    check('  el formulario de alta sale abierto, sin "Cancelar", sin botón flotante y sin buscador', !hidden(p, 'template-form') && hidden(p, 'cancel-btn') && hidden(p, 'new-btn') && hidden(p, 'search-box'));
    await click(p.el['cancel-btn']);
    check('  y no se cierra', !hidden(p, 'template-form'));
}
{
    const p = await open([fails(500, 'SERVER_ERROR')]);
    check('si no cargan: aviso de error, y no dice que no tienes ninguna', p.toasts()[0]?.kind === 'error' && p.el['empty-msg'].classList.contains('hidden'));
    check('  el formulario no se abre solo', hidden(p, 'template-form') && !hidden(p, 'new-btn'));
    await click(p.el['new-btn']);
    await click(p.el['cancel-btn']);
    check('  abierto a mano, "Cancelar" lo cierra', hidden(p, 'template-form') && !hidden(p, 'new-btn'));
}

console.log('== Buscar ==');
{
    const GYM = { id: 'id-gym', name: 'Día de gimnasio', activities: [] };
    const HOME = { id: 'id-home', name: 'Oficina en casa', activities: [] };
    const p = await open([templatesOk([GYM, OFFICE, HOME])]);
    await search(p, 'OFICINA');
    check('filtra por el nombre sin pedir nada al servidor', JSON.stringify(names(p)) === JSON.stringify([OFFICE.name, 'Oficina en casa']) && p.fetches.length === 1, JSON.stringify(names(p)));
    check('  contador "2 de 3"', p.el['search-count'].textContent === '2 de 3');
    await search(p, 'dia');
    check('sin acentos encuentra con acentos', JSON.stringify(names(p)) === '["Día de gimnasio"]');
    await search(p, 'trabajar');
    check('solo por el nombre, no por las actividades: sin coincidencias y aviso', cards(p).length === 0 && !hidden(p, 'no-match-msg') && p.el['no-match-msg'].textContent === 'Ninguna plantilla coincide con «trabajar».');
    check('  no es el aviso de "todavía no tienes plantillas"', hidden(p, 'empty-msg'));
}
{
    const p = await open([templatesOk([OFFICE])]);
    await click(p.el['new-btn']);
    check('el botón flotante abre el formulario de alta vacío y se oculta', !hidden(p, 'template-form') && hidden(p, 'new-btn') && p.el['form-title'].textContent === 'Nueva plantilla' && focused === p.el['name']);
    p.el['name'].value = 'a medias';
    await click(p.el['cancel-btn']);
    check('Cancelar el alta: cierra, vacía y devuelve el foco al botón flotante', hidden(p, 'template-form') && p.el['name'].value === '' && !hidden(p, 'new-btn') && focused === p.el['new-btn']);
}
{
    const odd = { id: 'x', name: 'Rara', activities: [{ id: 'a', title: 'Cena', notes: null, start: '22:00', end: '00:00', color: 'red evil' }] };
    const p = await open([templatesOk([odd])]);
    const block = cardLines(cards(p)[0])[0].children[0];
    check('un fin 00:00 no dice "día siguiente"', read(cards(p)[0]) === '22:00–00:00 | Cena', read(cards(p)[0]));
    check('un color que no es de la paleta no llega a ser una clase', block.classList.contains('activity') && !block.classList.contains('activity--red evil'));
}

console.log('== Formulario de actividad ==');
{
    const p = await open([templatesOk([])]);
    await click(p.el['add-activity-btn']);
    const c = controls(p);
    check('"Añadir actividad" abre un diálogo con título accesible', p.dialog().open === true && c.heading === 'Nueva actividad' && p.dialog().attrs['aria-labelledby'] === p.dialog().querySelector('h2').id);
    check('  ofrece los ocho colores del servidor, uno marcado', c.radios.map(r => r.value).join() === 'gray,red,orange,yellow,green,teal,blue,purple' && c.radios.filter(r => r.checked).length === 1);
    check('  cada color lleva su nombre escrito', p.dialog().tree().filter(e => e.classList.contains('color-option')).every(o => o.children[2].textContent.length > 2));
    check('  con las horas vacías explica que queda sin hora', /^Sin hora/.test(c.help.textContent) && c.help.attrs['aria-live'] === 'polite');

    const rejected = [
        ['sin título', { title: '  ' }, /título/, 'title'],
        ['solo inicio', { title: 'Comer', start: '14:00', end: '' }, /fin/, 'end'],
        ['solo fin', { start: '', end: '15:00' }, /inicio/, 'start'],
        ['inicio y fin iguales', { start: '15:00', end: '15:00' }, /misma hora/, 'end'],
    ];
    for (const [name, data, msg, where] of rejected) {
        await fill(p, data);
        await fire(c.form, 'submit');
        check(`${name}: sigue abierto, con un solo aviso y el foco en el campo`, p.dialog() !== null && rows(p).length === 0 && msg.test(c.error()?.textContent ?? '') && c.error().attrs.role === 'alert'
            && focused === c[where] && c[where].attrs['aria-describedby'] === 'activity-error'
            && [c.title, c.start, c.end].filter(i => 'aria-invalid' in i.attrs).length === 1, c.error()?.textContent);
    }
    // El navegador da value '' tanto si está vacía como si está a medias; solo badInput las distingue.
    await fill(p, { start: '', end: '' });
    c.start.validity = { badInput: true };
    await fire(c.form, 'submit');
    check('una hora a medio escribir no se guarda como "sin hora"', p.dialog() !== null && /Completa/.test(c.error()?.textContent ?? ''));
    c.start.validity = { badInput: false };

    await fill(p, { start: '23:00', end: '07:00' });
    check('23:00–07:00: avisa de que termina al día siguiente', c.help.textContent === 'Termina al día siguiente.');
    await fill(p, { end: '00:00' });
    check('  23:00–00:00, no', c.help.textContent === '');
    await click(c.clear);
    check('"Quitar hora" vacía las dos', c.start.value === '' && c.end.value === '' && /^Sin hora/.test(c.help.textContent));
    await click(c.cancel);
    check('Cancelar cierra sin añadir nada', p.dialog() === null && rows(p).length === 0);
    await click(p.el['add-activity-btn']);
    check('  y al volver a abrir no queda nada de lo anterior', controls(p).title.value === '' && controls(p) !== c);
}

console.log('== Crear ==');
{
    const p = await open([templatesOk([]), saved(201), templatesOk([OFFICE])]);
    await addActivity(p, { title: 'Trabajar', start: '09:00', end: '14:00', color: 'green', notes: 'Correo' });
    await addActivity(p, { title: 'Comprar pan', notes: '  ' });
    check('las actividades se ven en el orden del día: primero sin hora', rows(p).map(read).join(' / ') === 'Sin hora | Comprar pan / 09:00–14:00 | Trabajar | Correo', rows(p).map(read).join(' / '));
    check('  y todavía no ha salido nada al servidor', p.fetches.length === 1 && p.el['no-activities-msg'].classList.contains('hidden'));
    p.el['name'].value = 'Oficina';
    await save(p);
    check('sale POST /planning/templates/create con el nombre y las actividades, sin ids ni zona', p.fetches[1]?.path === '/planning/templates/create' && JSON.stringify(p.fetches[1].body) === JSON.stringify({
        name: 'Oficina',
        activities: [
            { title: 'Comprar pan', notes: null, start: null, end: null, color: 'gray' },
            { title: 'Trabajar', notes: 'Correo', start: '09:00', end: '14:00', color: 'green' },
        ],
    }), JSON.stringify(p.fetches[1]?.body));
    check('  después avisa, recarga la lista y deja el formulario limpio', p.toasts()[0]?.kind === 'success' && cards(p).length === 1 && rows(p).length === 0 && p.el['name'].value === '' && !p.el['no-activities-msg'].classList.contains('hidden'));
    check('  con la primera plantilla ya creada, el formulario se cierra y vuelve el botón flotante', hidden(p, 'template-form') && !hidden(p, 'new-btn') && !hidden(p, 'cancel-btn'));
}
{
    const GYM = { id: 'id-gym', name: 'Gimnasio', activities: [] };
    const p = await open([templatesOk([GYM]), saved(201), templatesOk([GYM, OFFICE])]);
    await search(p, 'gim');
    await click(p.el['new-btn']);
    await addActivity(p, { title: 'Trabajar' });
    p.el['name'].value = 'Oficina';
    await save(p);
    check('tras un alta se limpia la búsqueda y se ve la nueva', p.el['search'].value === '' && names(p).includes(OFFICE.name), JSON.stringify(names(p)));
}
{
    const GYM = { id: 'id-gym', name: 'Gimnasio', activities: [] };
    const p = await open([templatesOk([GYM, OFFICE]), saved(), templatesOk([GYM, OFFICE])]);
    await search(p, 'ofi');
    await click(button(cards(p)[0], 'Editar'));
    await save(p);
    check('al editar se conserva la búsqueda y el formulario se cierra', p.el['search'].value === 'ofi' && JSON.stringify(names(p)) === JSON.stringify([OFFICE.name]) && hidden(p, 'template-form'), JSON.stringify(names(p)));
}
{
    const p = await open([templatesOk([])]);
    p.el['name'].value = ' ';
    await save(p);
    check('sin nombre: no sale petición y avisa bajo el nombre', p.fetches.length === 1 && p.el['name'].error === fieldError() && fieldError().attrs.role === 'alert' && focused === p.el['name']);
    p.el['name'].value = 'Oficina';
    await save(p);
    check('sin actividades: no sale petición y el foco va a "Añadir actividad"', p.fetches.length === 1 && p.el['activities'].error === fieldError() && focused === p.el['add-activity-btn'] && all.filter(e => e.id === 'field-error' && !e.removed).length === 1);
    for (let i = 0; i < 50; i++) await addActivity(p, { title: `Actividad ${i}` });
    check('añadir una quita el aviso', fieldError() === undefined);
    await click(p.el['add-activity-btn']);
    check('la número 51 no se puede añadir y avisa', rows(p).length === 50 && p.dialog() === null && p.toasts()[0]?.kind === 'warning');
}
for (const [name, response, expected] of [
    ['409', fails(409, 'UNIQUE_EXCEPTION', 'Ya tienes una plantilla con ese nombre.'), p => p.el['name'].error?.textContent === 'Ya tienes una plantilla con ese nombre.'],
    ['400', fails(400, 'INVALID_INPUT'), p => /no es válido/.test(p.el['activities'].error?.textContent ?? '') && p.fetches.length === 2],
    ['500', fails(500, 'SERVER_ERROR', 'Ha ocurrido un error.'), p => p.toasts()[0]?.kind === 'error'],
    ['sin servidor', { network: true }, p => /conectar/.test(p.toasts()[0]?.text ?? '')],
]) {
    const p = await open([templatesOk([]), response]);
    p.el['name'].value = 'Oficina';
    await addActivity(p, { title: 'Comer' });
    await save(p);
    check(`${name} al crear: lo dice, conserva lo escrito y el botón vuelve a estar activo`, expected(p) && p.el['name'].value === 'Oficina' && rows(p).length === 1 && p.el['save-btn'].disabled === false, JSON.stringify(p.toasts()));
}

console.log('== Editar ==');
{
    const p = await open([templatesOk([OFFICE]), saved(), templatesOk([OFFICE])]);
    await click(button(cards(p)[0], 'Editar'));
    check('rellena el nombre y las actividades, y cambia el título y el botón', p.el['name'].value === OFFICE.name && rows(p).length === 3 && p.el['form-title'].textContent === 'Editar plantilla' && !hidden(p, 'cancel-btn') && !hidden(p, 'template-form') && hidden(p, 'new-btn'));
    await click(button(rows(p)[1], 'Editar'));
    const c = controls(p);
    check('editar una actividad abre el formulario con sus datos', c.heading === 'Editar actividad' && c.title.value === 'Trabajar' && c.start.value === '09:00' && c.end.value === '14:00' && c.notes.value === 'Primero\nel correo' && c.radios.find(r => r.checked).value === 'green');
    await fill(p, { title: 'Trabajar tarde', start: '23:30', end: '02:00' });
    await fire(c.form, 'submit');
    check('  al aceptar cambia de sitio y el foco va a su botón nuevo', read(rows(p)[2]) === '23:30–02:00 (día siguiente) | Trabajar tarde | Primero\nel correo' && focused === button(rows(p)[2], 'Editar'), rows(p).map(read).join(' / '));
    check('  la tarjeta de la lista no cambia hasta guardar', read(cards(p)[0]).includes('09:00–14:00'));
    await click(button(rows(p)[0], 'Quitar'));
    check('quitar una la saca y el foco no se pierde', rows(p).length === 2 && focused === p.el['add-activity-btn']);
    await addActivity(p, { title: 'Nadar' });
    await save(p);
    check('sale POST /planning/templates/update con la zona del navegador', p.fetches[1]?.path === '/planning/templates/update' && p.fetches[1].body.templateId === 'id-oficina' && p.fetches[1].body.timeZone === 'America/Mexico_City');
    check('  las que ya estaban llevan su id y la nueva, null', JSON.stringify(p.fetches[1].body.activities.map(a => [a.id, a.title])) === JSON.stringify([[null, 'Nadar'], ['a-dormir', 'Dormir'], ['a-trabajar', 'Trabajar tarde']]), JSON.stringify(p.fetches[1].body.activities));
    check('  después vuelve al alta', p.fetches.length === 3 && p.el['form-title'].textContent === 'Nueva plantilla' && rows(p).length === 0 && p.toasts()[0]?.kind === 'success');
}
{
    const p = await open([templatesOk([OFFICE])]);
    await click(button(cards(p)[0], 'Editar'));
    await click(p.el['cancel-btn']);
    check('Cancelar edición vuelve al alta sin pedir nada y cierra el formulario', p.fetches.length === 1 && rows(p).length === 0 && p.el['name'].value === '' && hidden(p, 'template-form') && !hidden(p, 'new-btn'));
}
{
    const p = await open([templatesOk([OFFICE]), fails(404, 'NOT_FOUND'), templatesOk([])]);
    await click(button(cards(p)[0], 'Editar'));
    await save(p);
    check('404 (la borró otra pestaña): avisa, vuelve al alta y recarga', p.toasts()[0]?.kind === 'warning' && p.el['form-title'].textContent === 'Nueva plantilla' && cards(p).length === 0);
}

console.log('== Zona que el servidor no reconoce ==');
{
    const p = await open([templatesOk([OFFICE]), fails(400, 'INVALID_INPUT'), saved(), templatesOk([OFFICE])], { zone: 'Asia/Calcutta' });
    await click(button(cards(p)[0], 'Editar'));
    await save(p);
    check('editar: repite una vez lo mismo con UTC', p.fetches.slice(1, 3).map(f => f.body.timeZone).join() === 'Asia/Calcutta,UTC' && p.fetches[2].path === '/planning/templates/update' && JSON.stringify({ ...p.fetches[1].body, timeZone: 0 }) === JSON.stringify({ ...p.fetches[2].body, timeZone: 0 }));
    check('  guarda y avisa de que "hoy" se cuenta en UTC', p.toasts()[0]?.kind === 'warning' && /^Plantilla actualizada\..*Asia\/Calcutta.*UTC/.test(p.toasts()[0].text) && p.el['form-title'].textContent === 'Nueva plantilla', p.toasts()[0]?.text);
}
{
    const p = await open([templatesOk([OFFICE]), fails(400, 'INVALID_INPUT'), saved(), templatesOk([])], { zone: 'Asia/Calcutta' });
    await click(button(cards(p)[0], 'Borrar'));
    check('borrar: lo mismo', p.fetches.slice(1, 3).map(f => `${f.path} ${f.body.timeZone}`).join() === '/planning/templates/delete Asia/Calcutta,/planning/templates/delete UTC' && /Asia\/Calcutta/.test(p.toasts()[0]?.text ?? '') && cards(p).length === 0);
}
{
    const p = await open([templatesOk([OFFICE]), fails(400, 'INVALID_INPUT'), fails(400, 'INVALID_INPUT'), templatesOk([OFFICE])]);
    await click(button(cards(p)[0], 'Editar'));
    await save(p);
    check('si con UTC tampoco vale, no era la zona: avisa bajo las actividades y no insiste', p.fetches.length === 4 && /no es válido/.test(fieldError()?.textContent ?? '') && rows(p).length === 3);
}
{
    const p = await open([templatesOk([OFFICE]), fails(400, 'INVALID_INPUT'), templatesOk([OFFICE])], { zone: 'UTC' });
    await click(button(cards(p)[0], 'Editar'));
    await save(p);
    check('con el navegador ya en UTC no se repite', p.fetches.filter(f => f.method === 'POST').length === 1);
}

console.log('== Otra pestaña quitó una actividad ==');
{
    const now = { ...OFFICE, activities: OFFICE.activities.filter(a => a.id !== 'a-pan') };
    const p = await open([templatesOk([OFFICE]), fails(400, 'INVALID_INPUT'), fails(400, 'INVALID_INPUT'), templatesOk([now]), saved(), templatesOk([OFFICE])]);
    await click(button(cards(p)[0], 'Editar'));
    await save(p);
    check('lo explica y conserva lo escrito', /otra pestaña/.test(fieldError()?.textContent ?? '') && rows(p).length === 3);
    await save(p);
    check('  al guardar otra vez, la que faltaba va como nueva y las demás con su id', JSON.stringify(p.fetches[4]?.body.activities.map(a => a.id)) === JSON.stringify([null, 'a-trabajar', 'a-dormir']) && p.toasts()[0]?.kind === 'success', JSON.stringify(p.fetches[4]?.body));
}

console.log('== Borrar ==');
{
    const p = await open([templatesOk([OFFICE])], { confirmAnswer: false });
    await click(button(cards(p)[0], 'Borrar'));
    check('si no se confirma no sale nada; la pregunta nombra la plantilla y dice qué pasa con los días', p.fetches.length === 1 && p.confirms[0]?.includes(OFFICE.name) && /De hoy en adelante/.test(p.confirms[0]) && /días pasados/.test(p.confirms[0]));
}
{
    const p = await open([templatesOk([OFFICE]), saved(), templatesOk([])]);
    await click(button(cards(p)[0], 'Editar'));
    await click(button(cards(p)[0], 'Borrar'));
    check('confirmado: POST /planning/templates/delete con el id y la zona, y nada más', JSON.stringify(p.fetches[1]?.body) === JSON.stringify({ templateId: 'id-oficina', timeZone: 'America/Mexico_City' }));
    check('  recarga, y si era la que se editaba el formulario vuelve al alta', cards(p).length === 0 && p.el['form-title'].textContent === 'Nueva plantilla' && p.toasts()[0]?.kind === 'success');
    check('  era la última: el formulario de alta se queda abierto y sin "Cancelar"', !hidden(p, 'template-form') && hidden(p, 'cancel-btn') && hidden(p, 'search-box'));
}
{
    const GYM = { id: 'id-gym', name: 'Gimnasio', activities: [] };
    const p = await open([templatesOk([GYM, OFFICE]), saved(), templatesOk([GYM])]);
    await click(button(cards(p)[1], 'Editar'));
    await click(button(cards(p)[1], 'Borrar'));
    check('borrar la que se está editando (quedan otras) cierra el formulario', hidden(p, 'template-form') && !hidden(p, 'new-btn') && p.el['form-title'].textContent === 'Nueva plantilla');
}
{
    const p = await open([templatesOk([OFFICE]), fails(500, 'SERVER_ERROR', 'Ha ocurrido un error.')]);
    await click(button(cards(p)[0], 'Borrar'));
    check('si falla: avisa, no recarga y el botón vuelve a estar activo', p.toasts()[0]?.kind === 'error' && p.fetches.length === 2 && button(cards(p)[0], 'Borrar').disabled === false);
}

console.log('== Navegación ==');
{
    const { PATHS_NAVIGATION } = await importFresh('frontend/shared/jk-navigation/jk-navigation.js');
    check('jk-navigation enlaza "Mis plantillas"', PATHS_NAVIGATION.some(l => l.title === 'Mis plantillas' && l.path === '/Planning/Templates/templates.html'));
}

finish();
