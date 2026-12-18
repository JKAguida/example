// Recorre la página "Mi semana" con un navegador de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/week.test.mjs`.
// Sirve para ver qué peticiones salen, qué se pinta, a dónde va el foco y cómo reacciona a cada `code`; no prueba el
// CSS, las posiciones en pantalla ni el <dialog> real (eso, el recorrido en el navegador).
// El reloj es fijo y la zona la de México: las 23:30 del 16 de diciembre allí son ya el 17 en UTC.
process.env.TZ = 'America/Mexico_City';
import { check, finish, importFresh, quiet } from './support/harness.mjs';

const RealDate = Date;
const NOW = RealDate.UTC(2026, 11, 17, 5, 30);
globalThis.Date = class extends RealDate {
    constructor(...args) { if (args.length === 0) super(NOW); else super(...args); }
    static now() { return NOW; }
};

let innerHtmlWrites = 0;
let all = [];
let focused = null;
class FakeElement {
    constructor(tag) {
        this.tagName = tag; this.id = ''; this.value = ''; this.textContent = ''; this.innerText = ''; this.title = '';
        this.children = []; this.listeners = {}; this.removed = false; this.attrs = {}; this.disabled = false; this.hidden = false;
        this.style = { setProperty(name, value) { this[name] = value; } }; this.scrollTop = 0; this.scrollHeight = 1536;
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
    getAttribute(k) { return this.attrs[k] ?? null; }
    focus() { focused = this; }
    showModal() { this.open = true; }
    close() { this.open = false; for (const fn of this.listeners.close ?? []) fn(); }
    getBoundingClientRect() { return { top: 100, height: 1440 }; }
    tree() { return this.children.flatMap(c => [c, ...c.tree()]); }
    querySelector(tag) { return this.tree().find(e => e.tagName === tag) ?? null; }
    querySelectorAll() { return this.tree().filter(e => 'aria-invalid' in e.attrs); }
}

const PAGE_IDS = ['prev-week', 'next-week', 'week-label', 'week-strip', 'today-btn', 'month-toggle', 'month-panel', 'prev-month', 'next-month',
    'month-label', 'calendar-head', 'calendar-body', 'day-title', 'add-btn', 'untimed', 'timeline-scroll', 'timeline', 'lanes',
    'applied', 'apply-form', 'template-select', 'apply-btn', 'no-templates'];

/**
 * Abre la página con una sesión ya guardada y esas respuestas del servidor, en orden. La segunda petición al cargar es
 * siempre la lista de plantillas: se responde con `templates` (o con `templatesResponse`). Con `deferred`, cada
 * petición espera a que el test la suelte (para ver qué pasa si llegan desordenadas).
 */
async function open(responses, { confirmAnswer = true, deferred = false, templates = [], templatesResponse = null } = {}) {
    all = []; innerHtmlWrites = 0; focused = null;
    responses.splice(1, 0, templatesResponse ?? { status: 200, json: { status: 'success', code: null, msg: 'ok', data: { templates } } });
    const byId = {};
    for (const id of PAGE_IDS) { const el = new FakeElement('x'); el.id = id; byId[id] = el; }
    byId['month-panel'].hidden = true;
    byId['apply-form'].hidden = true;
    byId['no-templates'].hidden = true;
    const body = new FakeElement('body');
    const fetches = [];
    const pending = [];
    const confirms = [];
    const store = () => { const m = new Map(); return { getItem: k => m.get(k) ?? null, setItem: (k, v) => m.set(k, String(v)), removeItem: k => m.delete(k) }; };
    const win = {
        location: { replace(url) { this.replaced = url; } },
        document: {
            body,
            getElementById: id => all.find(e => e.id === id && !e.removed) ?? null,
            getElementsByTagName: tag => tag === 'body' ? [body] : [],
            createElement: tag => new FakeElement(tag),
            createElementNS: (ns, tag) => new FakeElement(tag),
        },
        customElements: { define() {} },
        confirm: msg => { confirms.push(msg); return confirmAnswer; },
        setInterval: () => 0,
        sessionStorage: store(), localStorage: store(),
    };
    win.sessionStorage.setItem('accessTokenJkApp', 'token-de-prueba');
    win.localStorage.setItem('profileJKApp', JSON.stringify({ saved_at: Date.now(), profile: { userName: 'Ana' } }));
    globalThis.window = win; globalThis.document = win.document;
    globalThis.sessionStorage = win.sessionStorage; globalThis.localStorage = win.localStorage;
    globalThis.HTMLElement ??= class {};
    globalThis.setTimeout = () => 0; globalThis.clearTimeout = () => {};
    globalThis.fetch = async (url, config) => {
        fetches.push({ path: url.replace('http://localhost:8000', ''), method: config.method, body: config.body ? JSON.parse(config.body) : null, auth: config.headers.Authorization });
        const r = responses.shift() ?? { status: 500, json: { code: 'SERVER_ERROR', msg: 'sin respuesta preparada' } };
        if (deferred) await new Promise(resolve => pending.push(resolve));
        if (r.network) throw new Error('Failed to fetch');
        return { ok: r.status >= 200 && r.status < 300, status: r.status, json: async () => r.json };
    };
    await importFresh('frontend/Planning/Week/week.js');
    await quiet(settle);
    const toasts = () => body.children.filter(c => c.classList.contains('toast') && !c.removed)
        .map(t => ({ kind: ['error', 'success', 'warning'].find(k => t.classList.contains(`toast--${k}`)), text: t.children[0]?.innerText }));
    const dialog = () => body.children.find(c => c.tagName === 'dialog' && !c.removed) ?? null;
    return { el: byId, fetches, pending, confirms, toasts, dialog };
}

async function settle() { for (let i = 0; i < 10; i++) await new Promise(r => setImmediate(r)); }
async function fire(target, type, ev = { preventDefault() {} }) { await quiet(async () => { for (const fn of target.listeners[type] ?? []) await fn(ev); }); await quiet(settle); }
const click = target => fire(target, 'click');

const act = (id, title, start = null, end = null, extra = {}) => ({ id, title, notes: null, start, end, color: 'blue', done: false, templateId: null, ...extra });
const DATES = start => [0, 1, 2, 3, 4, 5, 6].map(i => { const x = new RealDate(start + 'T00:00:00Z'); x.setUTCDate(x.getUTCDate() + i); return x.toISOString().slice(0, 10); });
function weekOf(start, activitiesByDate = {}, carriedOver = []) {
    return { start, carriedOver, days: DATES(start).map(date => ({ date, templates: [], activities: activitiesByDate[date] ?? [] })) };
}
const weekOk = week => ({ status: 200, json: { status: 'success', code: null, msg: 'ok', data: { week } } });
const dayOk = (day, msg = 'ok', status = 200) => ({ status, json: { status: 'success', code: null, msg, data: { day } } });
const fails = (status, code, msg = 'x') => ({ status, json: { status: 'error', code, msg, data: null } });

/** La semana del 13 al 19: el miércoles 16 tiene dos que se cruzan, una sin hora y lo que sigue del martes. */
const SAMPLE = weekOf('2026-12-13', {
    '2026-12-15': [act('dormir', 'Dormir', '23:00', '07:00')],
    '2026-12-16': [act('correr', 'Correr', '06:30', '07:30'), act('desayuno', 'Desayunar', '07:00', '07:30'), act('pan', 'Comprar pan')],
}, [act('fiesta', 'Fiesta', '22:00', '02:00')]);

const strip = p => p.el['week-strip'].children;
const cards = p => p.el['lanes'].children.filter(c => c.classList.contains('week__card'));
const untimedCards = p => p.el['untimed'].children.map(li => li.children[0]);
/** Una tarjeta: "título | horario | avisos". */
const read = card => card.children[1].children.map(s => s.textContent).join(' | ');
const cardOf = (p, title) => [...cards(p), ...untimedCards(p)].find(c => c.children[1].children[0].textContent === title);
const [toggleOf, mainOf, removeOf] = [card => card.children[0], card => card.children[1], card => card.children[2]];

/** Un botón del detalle abierto, por su texto. */
const detailBtn = (p, text) => p.dialog()?.tree().find(e => e.tagName === 'button' && (e.textContent || e.attrs['aria-label']) === text);
/** Lo que dice el detalle abierto: { Horario, Estado, Plantilla, Color, Notas? }. */
function facts(p) {
    const list = p.dialog().tree().find(e => e.tagName === 'dl').children;
    const out = {};
    for (let i = 0; i < list.length; i += 2) out[list[i].textContent] = list[i + 1].textContent || list[i + 1].children.map(c => c.textContent).join('');
    return out;
}
const isDetail = p => p.dialog()?.classList.contains('activity-detail') === true;

function controls(p) {
    const tree = p.dialog().tree();
    const inputs = tree.filter(e => e.tagName === 'input');
    return {
        form: tree.find(e => e.tagName === 'form'), heading: tree.find(e => e.tagName === 'h2').textContent,
        title: inputs.find(i => i.type === 'text'), start: inputs.filter(i => i.type === 'time')[0], end: inputs.filter(i => i.type === 'time')[1],
    };
}

console.log('== Cargar ==');
{
    const p = await open([weekOk(SAMPLE)]);
    check('pide la semana de hoy con la fecha local (las 23:30 del 16 en México), no la de UTC, y después tus plantillas',
        JSON.stringify(p.fetches) === JSON.stringify([{ path: '/planning/week?date=2026-12-16', method: 'GET', body: null, auth: 'Bearer token-de-prueba' },
            { path: '/planning/templates', method: 'GET', body: null, auth: 'Bearer token-de-prueba' }]), JSON.stringify(p.fetches));
    check('el título es el día de hoy', p.el['day-title'].textContent === 'Miércoles 16 de diciembre', p.el['day-title'].textContent);
    check('la semana se lee arriba', p.el['week-label'].textContent === '13–19 de diciembre de 2026');
    check('la tira tiene los siete días, de domingo a sábado', strip(p).length === 7 && strip(p)[0].attrs['aria-label'] === 'Domingo 13 de diciembre' && strip(p)[6].attrs['aria-label'] === 'Sábado 19 de diciembre');
    check('hoy está elegido y marcado como hoy', strip(p)[3].attrs['aria-pressed'] === 'true' && strip(p)[3].attrs['aria-current'] === 'date' && strip(p)[3].attrs['aria-label'].endsWith(', hoy'));
    check('los demás, no', strip(p).filter(b => b.attrs['aria-pressed'] === 'true').length === 1 && strip(p).filter(b => 'aria-current' in b.attrs).length === 1);
    check('la que viene del día anterior lo dice', read(cardOf(p, 'Dormir')).includes('Viene del día anterior') && cardOf(p, 'Dormir').classList.contains('week__card--continued'));
    check('las que se cruzan lo dicen las dos, con el nombre de la otra',
        read(cardOf(p, 'Correr')) === 'Correr | 06:30–07:30 | Se cruza con Dormir y Desayunar' && read(cardOf(p, 'Desayunar')) === 'Desayunar | 07:00–07:30 | Se cruza con Correr',
        `${read(cardOf(p, 'Correr'))} / ${read(cardOf(p, 'Desayunar'))}`);
    // Dormir (00:00-07:00) va a la izquierda y Correr a la derecha; Desayunar empieza cuando acaba Dormir y ocupa su sitio.
    // La columna, cuántas hay y el apilado van como propiedades CSS: week.css elige entre columnas y cascada
    const place = title => ['--column', '--columns', '--cascade', '--stack'].map(n => cardOf(p, title).style[n]).join();
    check('cada bloque lleva su columna, cuántas hay en su grupo, su cascada y su apilado', place('Dormir') === '0,2,0,1' && place('Correr') === '1,2,1,2' && place('Desayunar') === '0,2,0,3',
        [place('Dormir'), place('Correr'), place('Desayunar')].join(' / '));
    check('ya no escribe top, height, left ni width: van como propiedades', ['Dormir', 'Correr', 'Desayunar'].every(t => ['top', 'height', 'left', 'width'].every(n => !(n in cardOf(p, t).style))));
    check('el alto es la duración: 30 minutos de 1440', cardOf(p, 'Desayunar').style['--height'] === `${30 / 1440 * 100}%` && cardOf(p, 'Desayunar').classList.contains('week__block--short'));
    check('sin nada que la empuje, en el móvil va en su hora', cardOf(p, 'Desayunar').style['--pushed-top'] === cardOf(p, 'Desayunar').style['--top'] && cardOf(p, 'Desayunar').style['--top'] === `${7 * 60 / 1440 * 100}%`);
    check('la que no tiene hora va arriba, no en la línea de tiempo', untimedCards(p).length === 1 && read(untimedCards(p)[0]) === 'Comprar pan | Sin hora' && !p.el['untimed'].classList.contains('hidden'));
    check('los iconos se nombran con la actividad', toggleOf(cardOf(p, 'Correr')).attrs['aria-label'] === 'Hecha: Correr' && toggleOf(cardOf(p, 'Correr')).attrs['aria-pressed'] === 'false'
        && removeOf(cardOf(p, 'Correr')).attrs['aria-label'] === 'Borrar Correr');
    check('hoy pinta la línea de la hora actual a las 23:30', p.el['lanes'].children.some(c => c.id === 'now-line' && c.style.top === `${(23 * 60 + 30) / 1440 * 100}%`));
    check('la línea de la hora va encima de todos los bloques', p.el['lanes'].style['--blocks'] === '3', String(p.el['lanes'].style['--blocks']));
    check('la línea de tiempo empieza una hora antes de ahora', p.el['timeline-scroll'].scrollTop === (22 * 60 + 30) / 1440 * 1536, String(p.el['timeline-scroll'].scrollTop));
    check('nunca se escribe innerHTML', innerHtmlWrites === 0);
}
{
    const p = await open([fails(500, 'SERVER_ERROR')]);
    check('si la semana no llega, avisa', JSON.stringify(p.toasts()) === JSON.stringify([{ kind: 'error', text: 'No se pudo cargar la semana. Intenta de nuevo.' }]), JSON.stringify(p.toasts()));
}
{
    const broken = weekOf('2026-12-13'); broken.days.pop();
    const p = await open([weekOk(broken)]);
    check('una semana sin sus siete días no se pinta', p.toasts()[0]?.kind === 'error' && cards(p).length === 0);
}

console.log('== Cambiar de día y de semana ==');
{
    const p = await open([weekOk(SAMPLE), weekOk(weekOf('2026-12-20')), weekOk(SAMPLE), weekOk(weekOf('2026-12-06'))]);
    await click(strip(p)[2]);
    check('un día de la misma semana no pide nada', p.fetches.length === 2 && p.el['day-title'].textContent === 'Martes 15 de diciembre');
    check('y el foco se queda en ese día de la tira', focused === strip(p)[2] && strip(p)[2].attrs['aria-pressed'] === 'true');
    check('el día que no es hoy no tiene línea de la hora', !p.el['lanes'].children.some(c => c.id === 'now-line'));
    await click(p.el['next-week']);
    check('"›" pide la semana siguiente y elige el mismo día de la semana', p.fetches[2]?.path === '/planning/week?date=2026-12-22' && p.el['day-title'].textContent === 'Martes 22 de diciembre', p.fetches[2]?.path);
    await click(p.el['today-btn']);
    check('"Hoy" vuelve a hoy', p.fetches[3]?.path === '/planning/week?date=2026-12-16' && p.el['day-title'].textContent === 'Miércoles 16 de diciembre');
    await click(p.el['prev-week']);
    check('"‹" pide la semana anterior', p.fetches[4]?.path === '/planning/week?date=2026-12-09');
}
{
    const p = await open([weekOk(SAMPLE), fails(500, 'SERVER_ERROR')]);
    await click(p.el['next-week']);
    check('si la otra semana no llega, se queda el día que había', p.el['day-title'].textContent === 'Miércoles 16 de diciembre' && p.toasts()[0]?.kind === 'error');
}
{
    const p = await open([weekOk(SAMPLE), weekOk(weekOf('2026-12-20')), weekOk(weekOf('2026-12-27'))], { deferred: true });
    p.pending.shift()(); await quiet(settle);
    p.pending.shift()(); await quiet(settle);
    const first = fire(p.el['next-week'], 'click');
    await quiet(settle);
    const second = fire(p.el['today-btn'], 'click');
    await quiet(settle);
    // Una semana lejana (otra respuesta preparada) no hace falta: "Hoy" está en la semana cargada y no pide nada.
    p.pending.shift()(); await first; await second;
    check('si una carga llega después de otra elección, se descarta', p.el['day-title'].textContent === 'Miércoles 16 de diciembre', p.el['day-title'].textContent);
}
{
    const p = await open([weekOk(SAMPLE), weekOk(weekOf('2026-12-27'))]);
    await click(p.el['next-week']);
    check('una semana que no es la pedida no se pinta', p.el['day-title'].textContent === 'Miércoles 16 de diciembre' && p.toasts()[0]?.kind === 'error');
}
{
    const p = await open([weekOk(SAMPLE), weekOk(weekOf('2000-01-02'))]);
    await click(p.el['month-toggle']);
    for (let i = 0; i < 323; i++) await fire(p.el['prev-month'], 'click');
    check('en enero de 2000, el mes anterior está apagado', p.el['month-label'].textContent === 'Enero de 2000' && p.el['prev-month'].disabled === true);
    const days = p.el['calendar-body'].tree().filter(e => e.tagName === 'button');
    check('y los días antes del 2 de enero, también', days[0].disabled === true && days.find(b => b.attrs['aria-label'] === 'Domingo 2 de enero').disabled === false);
    await click(days.find(b => b.attrs['aria-label'] === 'Domingo 2 de enero'));
    check('en la primera semana, "‹" está apagado y "›" no', p.el['day-title'].textContent === 'Domingo 2 de enero' && p.el['prev-week'].disabled === true && p.el['next-week'].disabled === false);
}

console.log('== Calendario del mes ==');
{
    const p = await open([weekOk(SAMPLE), weekOk(weekOf('2027-01-10'))]);
    await click(p.el['month-toggle']);
    check('"Ver mes" lo abre y lo anuncia', p.el['month-panel'].hidden === false && p.el['month-toggle'].attrs['aria-expanded'] === 'true' && p.el['month-toggle'].textContent === 'Ocultar mes');
    const rows = p.el['calendar-body'].children;
    check('diciembre de 2026: cinco semanas, la del día elegido resaltada',
        p.el['month-label'].textContent === 'Diciembre de 2026' && rows.length === 5 && rows[2].classList.contains('week__calendar-week--selected') && rows.filter(r => r.classList.contains('week__calendar-week--selected')).length === 1);
    check('los encabezados son los siete días, empezando en domingo', p.el['calendar-head'].children.map(c => c.textContent).join(' ') === 'Dom Lun Mar Mié Jue Vie Sáb');
    await fire(p.el['month-panel'], 'keydown', { key: 'Escape', preventDefault() {} });
    check('Escape lo cierra y devuelve el foco a "Ver mes"', p.el['month-panel'].hidden === true && p.el['month-toggle'].attrs['aria-expanded'] === 'false' && focused === p.el['month-toggle']);
    await click(p.el['month-toggle']);
    await click(p.el['next-month']);
    check('"›" cambia de mes sin elegir día', p.el['month-label'].textContent === 'Enero de 2027' && p.fetches.length === 2);
    const fifteen = p.el['calendar-body'].tree().find(e => e.tagName === 'button' && e.textContent === '15');
    await click(fifteen);
    check('elegir un día lo muestra, cierra el mes y deja el foco en la tira',
        p.fetches[2]?.path === '/planning/week?date=2027-01-15' && p.el['day-title'].textContent === 'Viernes 15 de enero' && p.el['month-panel'].hidden === true && focused?.attrs['aria-pressed'] === 'true',
        p.fetches[2]?.path);
}

console.log('== Añadir ==');
{
    const added = { date: '2026-12-16', templates: [], activities: [...SAMPLE.days[3].activities, act('leer', 'Leer', '09:30', '10:30')] };
    const p = await open([weekOk(SAMPLE), dayOk(added, 'Actividad añadida.', 201)]);
    await fire(p.el['lanes'], 'click', { target: cards(p)[0], clientY: 100 + 9 * 60 + 50 });
    check('un clic sobre una tarjeta no abre el alta', p.dialog() === null);
    await fire(p.el['lanes'], 'click', { target: p.el['lanes'], clientY: 100 + 9 * 60 + 50 });
    const c = controls(p);
    check('un clic en un hueco de las 09:50 propone 09:30–10:30', c.heading === 'Nueva actividad' && c.start.value === '09:30' && c.end.value === '10:30', `${c.start.value}–${c.end.value}`);
    c.title.value = 'Leer';
    await fire(c.form, 'submit');
    check('sale POST /planning/activities/create con la fecha y los datos',
        JSON.stringify(p.fetches[2]) === JSON.stringify({ path: '/planning/activities/create', method: 'POST', body: { date: '2026-12-16', title: 'Leer', notes: null, start: '09:30', end: '10:30', color: 'gray' }, auth: 'Bearer token-de-prueba' }),
        JSON.stringify(p.fetches[2]));
    check('se repinta con el día que devuelve, avisa y el foco va a la nueva', cardOf(p, 'Leer') !== undefined && focused === mainOf(cardOf(p, 'Leer'))
        && JSON.stringify(p.toasts()) === JSON.stringify([{ kind: 'success', text: 'Actividad añadida.' }]));
}
{
    const p = await open([weekOk(SAMPLE), { network: true }]);
    await click(p.el['add-btn']);
    check('"Añadir" abre el formulario vacío', controls(p).heading === 'Nueva actividad' && controls(p).start.value === '' && controls(p).title.value === '');
    controls(p).title.value = 'Llamar';
    await fire(controls(p).form, 'submit');
    check('sin servidor, avisa y no cambia nada', p.toasts()[0]?.text === 'No se pudo conectar con el servidor. Intenta de nuevo.' && cardOf(p, 'Llamar') === undefined);
}
{
    const p = await open([weekOk(SAMPLE), fails(400, 'INVALID_INPUT', 'Un día admite 100 actividades como mucho.')]);
    await click(p.el['add-btn']);
    controls(p).title.value = 'Una más';
    await fire(controls(p).form, 'submit');
    check('un 400 enseña el mensaje del servidor', JSON.stringify(p.toasts()) === JSON.stringify([{ kind: 'error', text: 'Un día admite 100 actividades como mucho.' }]), JSON.stringify(p.toasts()));
}

console.log('== Editar ==');
{
    const edited = { date: '2026-12-15', templates: [], activities: [act('dormir', 'Dormir bien', '23:00', '07:00')] };
    const p = await open([weekOk(SAMPLE), dayOk(edited, 'Actividad actualizada.')]);
    await click(mainOf(cardOf(p, 'Dormir')));
    check('un clic en la tarjeta abre su detalle, no el formulario', isDetail(p));
    await click(detailBtn(p, 'Editar'));
    check('"Editar" cierra el detalle y abre su formulario', controls(p).heading === 'Editar actividad' && controls(p).title.value === 'Dormir' && controls(p).start.value === '23:00'
        && !isDetail(p));
    controls(p).title.value = 'Dormir bien';
    await fire(controls(p).form, 'submit');
    check('la parte que viene de ayer se guarda en el día de ayer', p.fetches[2]?.path === '/planning/activities/update'
        && p.fetches[2].body.date === '2026-12-15' && p.fetches[2].body.activityId === 'dormir' && p.fetches[2].body.title === 'Dormir bien', JSON.stringify(p.fetches[2]?.body));
    check('se repinta en hoy y el foco vuelve a ella', read(cardOf(p, 'Dormir bien')).startsWith('Dormir bien | 23:00–07:00') && focused === mainOf(cardOf(p, 'Dormir bien')));
}
{
    const p = await open([weekOk(SAMPLE), fails(404, 'NOT_FOUND', 'La actividad no está en ese día.'), weekOk(weekOf('2026-12-13'))]);
    await click(mainOf(cardOf(p, 'Correr')));
    await click(detailBtn(p, 'Editar'));
    await fire(controls(p).form, 'submit');
    check('si otra pestaña la borró, avisa y vuelve a pedir la semana',
        p.toasts()[0]?.kind === 'warning' && p.toasts()[0]?.text === 'La actividad no está en ese día.' && p.fetches[3]?.path === '/planning/week?date=2026-12-16' && cards(p).length === 0,
        JSON.stringify(p.fetches.map(f => f.path)));
}

console.log('== Detalle ==');
{
    const p = await open([weekOk(SAMPLE)]);
    await click(mainOf(cardOf(p, 'Correr')));
    const heading = p.dialog().tree().find(e => e.tagName === 'h2');
    check('con hora: su título, horario, estado, que es suelta y su color', heading.textContent === 'Correr'
        && JSON.stringify(facts(p)) === JSON.stringify({ Horario: '06:30–07:30', Estado: 'Pendiente', Plantilla: 'Ninguna: es suelta', Color: 'Azul' }), JSON.stringify(facts(p)));
    check('  con los avisos de su tarjeta', p.dialog().tree().find(e => e.tagName === 'ul').children.map(li => li.textContent).join() === 'Se cruza con Dormir y Desayunar');
    check('  y el foco en "Editar"', focused === detailBtn(p, 'Editar'));
    await click(detailBtn(p, 'Cerrar'));
    check('"Cerrar" lo cierra y el foco vuelve a la tarjeta', p.dialog() === null && focused === mainOf(cardOf(p, 'Correr')));
    await click(mainOf(untimedCards(p)[0]));
    check('sin hora también se abre, y lo dice', isDetail(p) && facts(p).Horario === 'Sin hora');
    p.dialog().close();
    check('Escape (el cierre del navegador) devuelve el foco a su tarjeta', p.dialog() === null && focused === mainOf(untimedCards(p)[0]));
}
{
    const marked = { date: '2026-12-15', templates: [], activities: [act('dormir', 'Dormir', '23:00', '07:00', { done: true })] };
    const p = await open([weekOk(SAMPLE), dayOk(marked, 'Actividad hecha.')]);
    await click(mainOf(cardOf(p, 'Dormir')));
    check('la continuación de ayer abre su detalle, con "Viene del día anterior"', isDetail(p)
        && p.dialog().tree().find(e => e.tagName === 'ul').children[0].textContent === 'Viene del día anterior');
    await click(detailBtn(p, 'Marcar como hecha'));
    check('marcar desde ahí manda la fecha de ayer', JSON.stringify(p.fetches[2]?.body) === JSON.stringify({ date: '2026-12-15', activityId: 'dormir', done: true }), JSON.stringify(p.fetches[2]?.body));
    check('el detalle sigue abierto con el estado nuevo, y la tarjeta de detrás ya está hecha', isDetail(p) && facts(p).Estado === 'Hecha'
        && detailBtn(p, 'Marcar como pendiente') !== undefined && toggleOf(cardOf(p, 'Dormir')).attrs['aria-pressed'] === 'true');
    check('con el mismo aviso que los iconos', p.toasts()[0]?.kind === 'success' && p.toasts()[0]?.text === 'Actividad hecha.');
    await click(detailBtn(p, 'Cerrar'));
    check('al cerrar, el foco va a la tarjeta repintada, no a la vieja', focused === mainOf(cardOf(p, 'Dormir')));
}
{
    const marked = { date: '2026-12-15', templates: [], activities: [act('dormir', 'Dormir', '23:00', '07:00', { done: true })] };
    const p = await open([weekOk(SAMPLE), dayOk(marked, 'Actividad hecha.')]);
    await click(mainOf(cardOf(p, 'Dormir')));
    await click(detailBtn(p, 'Marcar como hecha'));
    const repainted = mainOf(cardOf(p, 'Dormir'));
    focused = null;
    await click(detailBtn(p, 'Editar'));
    check('tras marcar, "Editar" pone el foco en la tarjeta repintada antes de abrir el formulario (al cancelarlo, vuelve ahí)',
        controls(p).heading === 'Editar actividad' && focused === repainted);
}
{
    const p = await open([weekOk(SAMPLE), { network: true }]);
    await click(mainOf(cardOf(p, 'Correr')));
    await click(detailBtn(p, 'Marcar como hecha'));
    check('si marcar falla sin conexión: el mismo toast, y el detalle sigue abierto sin cambiar', p.toasts()[0]?.kind === 'error' && isDetail(p) && facts(p).Estado === 'Pendiente');
}
{
    const p = await open([weekOk(SAMPLE), fails(404, 'NOT_FOUND', 'La actividad no está en ese día.'), weekOk(weekOf('2026-12-13'))]);
    await click(mainOf(cardOf(p, 'Correr')));
    await click(detailBtn(p, 'Marcar como hecha'));
    check('si otra pestaña la borró: avisa, vuelve a pedir la semana y cierra el detalle', p.toasts()[0]?.kind === 'warning' && p.fetches[3]?.path === '/planning/week?date=2026-12-16'
        && p.dialog() === null && focused === p.el['add-btn'], JSON.stringify(p.fetches.map(f => f.path)));
}
{
    const p = await open([weekOk(SAMPLE)], { confirmAnswer: false });
    await click(mainOf(cardOf(p, 'Correr')));
    await click(detailBtn(p, 'Borrar'));
    check('borrar desde el detalle pide la misma confirmación; al cancelar no borra y sigue abierto', JSON.stringify(p.confirms) === JSON.stringify(['¿Borrar "Correr"?'])
        && p.fetches.length === 2 && isDetail(p));
}
{
    const gone = { date: '2026-12-15', templates: [], activities: [] };
    const p = await open([weekOk(SAMPLE), dayOk(gone, 'Actividad borrada.')]);
    await click(mainOf(cardOf(p, 'Dormir')));
    await click(detailBtn(p, 'Borrar'));
    check('al aceptar, la borra en el día de ayer, cierra el detalle y el foco va a "Añadir"', p.fetches[2]?.path === '/planning/activities/delete'
        && JSON.stringify(p.fetches[2].body) === JSON.stringify({ date: '2026-12-15', activityId: 'dormir' }) && p.dialog() === null && focused === p.el['add-btn']
        && cardOf(p, 'Dormir') === undefined, JSON.stringify(p.fetches[2]?.body));
}
{
    const withTemplate = weekOf('2026-12-13', { '2026-12-16': [act('trabajo', 'Trabajar', '09:00', '14:00', { templateId: 't1', notes: 'Revisar\nel correo' })] });
    withTemplate.days[3].templates = [{ id: 't1', name: 'Oficina', customized: false }];
    const p = await open([weekOk(withTemplate)]);
    await click(mainOf(cardOf(p, 'Trabajar')));
    check('de una plantilla aplicada, su nombre; y las notas completas', facts(p).Plantilla === 'Oficina' && facts(p).Notas === 'Revisar\nel correo', JSON.stringify(facts(p)));
}
{
    const fromList = weekOf('2026-12-13', { '2026-12-16': [act('leer', 'Leer', '21:00', '22:00', { templateId: 't2' })] });
    const p = await open([weekOk(fromList)], { templates: [{ id: 't2', name: 'Casa' }] });
    await click(mainOf(cardOf(p, 'Leer')));
    check('si el día ya no la tiene aplicada, el nombre sale de tus plantillas', facts(p).Plantilla === 'Casa', JSON.stringify(facts(p)));
}

console.log('== Marcar ==');
{
    const marked = { date: '2026-12-16', templates: [], activities: [act('correr', 'Correr', '06:30', '07:30', { done: true }), ...SAMPLE.days[3].activities.slice(1)] };
    const p = await open([weekOk(SAMPLE), dayOk(marked, 'Actividad hecha.')]);
    await click(toggleOf(cardOf(p, 'Correr')));
    check('sale POST /planning/activities/done con done: true', JSON.stringify(p.fetches[2]?.body) === JSON.stringify({ date: '2026-12-16', activityId: 'correr', done: true }), JSON.stringify(p.fetches[2]?.body));
    check('se pinta hecha, con el mensaje del servidor', toggleOf(cardOf(p, 'Correr')).attrs['aria-pressed'] === 'true' && cardOf(p, 'Correr').classList.contains('week__card--done')
        && p.toasts()[0]?.text === 'Actividad hecha.');
    check('el foco se queda en su botón, sin abrir el detalle', focused === toggleOf(cardOf(p, 'Correr')) && p.dialog() === null);
}
{
    const saturday = { date: '2026-12-12', templates: [], activities: [act('fiesta', 'Fiesta', '22:00', '02:00', { done: true })] };
    const p = await open([weekOk(SAMPLE), dayOk(saturday, 'Actividad hecha.')]);
    await click(strip(p)[0]);
    await click(toggleOf(cardOf(p, 'Fiesta')));
    check('el domingo, lo que sigue del sábado se marca en el sábado anterior', p.fetches[2]?.body.date === '2026-12-12' && p.fetches[2]?.body.activityId === 'fiesta');
    check('y se repinta hecha en el domingo', toggleOf(cardOf(p, 'Fiesta')).attrs['aria-pressed'] === 'true');
}

console.log('== Borrar ==');
{
    const p = await open([weekOk(SAMPLE)], { confirmAnswer: false });
    await click(removeOf(cardOf(p, 'Correr')));
    check('pide confirmación con el nombre, y al cancelar no borra', JSON.stringify(p.confirms) === JSON.stringify(['¿Borrar "Correr"?']) && p.fetches.length === 2);
}
{
    const remaining = { date: '2026-12-16', templates: [], activities: SAMPLE.days[3].activities.slice(1) };
    const p = await open([weekOk(SAMPLE), dayOk(remaining, 'Actividad eliminada.')]);
    await click(removeOf(cardOf(p, 'Correr')));
    check('al aceptar, sale POST /planning/activities/delete', JSON.stringify(p.fetches[2]?.body) === JSON.stringify({ date: '2026-12-16', activityId: 'correr' }));
    check('desaparece, ya no hay cruce y el foco va a "Añadir"', cardOf(p, 'Correr') === undefined && read(cardOf(p, 'Desayunar')) === 'Desayunar | 07:00–07:30' && focused === p.el['add-btn']);
}

console.log('== Plantillas del día ==');
const TEMPLATES = [{ id: 'oficina', name: 'Oficina', activities: [] }, { id: 'casa', name: 'Casa <img src=x onerror=alert(1)>', activities: [] }];
const options = p => p.el['template-select'].children.map(o => o.textContent);
const appliedRows = p => p.el['applied'].children;
const rowButton = (row, text) => row.tree().find(e => e.tagName === 'button' && e.textContent === text);
const withTemplates = (applied, activities = SAMPLE.days[3].activities) => ({ date: '2026-12-16', templates: applied, activities });
{
    const p = await open([weekOk(SAMPLE)], { templates: TEMPLATES });
    check('un día sin plantillas: el desplegable ofrece todas, sin lista de aplicadas', p.el['apply-form'].hidden === false
        && JSON.stringify(options(p)) === JSON.stringify(['Oficina', 'Casa <img src=x onerror=alert(1)>']) && p.el['applied'].classList.contains('hidden') && p.el['no-templates'].hidden === true);
}
{
    const p = await open([weekOk(SAMPLE)], { templates: [] });
    check('sin plantillas, se explica y se enlaza "Mis plantillas" en vez del desplegable', p.el['apply-form'].hidden === true && p.el['no-templates'].hidden === false);
}
{
    const p = await open([weekOk(SAMPLE)], { templatesResponse: fails(500, 'SERVER_ERROR') });
    check('si tus plantillas no llegan, avisa y no ofrece aplicar', p.el['apply-form'].hidden === true && p.el['no-templates'].hidden === true
        && p.toasts().some(t => t.kind === 'error' && t.text === 'No se pudieron cargar tus plantillas. Intenta de nuevo más tarde.'));
}
{
    const applied = withTemplates([{ id: 'oficina', name: 'Oficina', customized: false }], [...SAMPLE.days[3].activities, act('trabajar', 'Trabajar', '09:00', '14:00', { templateId: 'oficina' })]);
    const p = await open([weekOk(SAMPLE), dayOk(applied, 'Plantilla aplicada.')], { templates: TEMPLATES });
    p.el['template-select'].value = 'oficina';
    await fire(p.el['apply-form'], 'submit');
    check('aplicar manda la fecha del día elegido y la plantilla', JSON.stringify(p.fetches[2]) === JSON.stringify({ path: '/planning/days/templates/apply', method: 'POST', body: { date: '2026-12-16', templateId: 'oficina' }, auth: 'Bearer token-de-prueba' }), JSON.stringify(p.fetches[2]));
    check('se repinta: sus actividades en el día, ella en la lista y fuera del desplegable', cardOf(p, 'Trabajar') !== undefined && appliedRows(p).length === 1
        && appliedRows(p)[0].children[0].textContent === 'Oficina' && JSON.stringify(options(p)) === JSON.stringify(['Casa <img src=x onerror=alert(1)>']));
    check('sin retocar no hay "Volver a aplicar", y se puede quitar', rowButton(appliedRows(p)[0], 'Volver a aplicar') === undefined && rowButton(appliedRows(p)[0], 'Quitar').attrs['aria-label'] === 'Quitar la plantilla Oficina');
    check('avisa con el mensaje del servidor y el foco sigue en "Aplicar"', p.toasts()[0]?.text === 'Plantilla aplicada.' && focused === p.el['apply-btn']);
}
{
    const both = withTemplates([{ id: 'oficina', name: 'Oficina', customized: false }, { id: 'casa', name: 'Casa', customized: false }]);
    const p = await open([weekOk(SAMPLE), dayOk(both, 'Plantilla aplicada.')], { templates: TEMPLATES.slice(0, 1).concat([{ id: 'casa', name: 'Casa', activities: [] }]) });
    p.el['template-select'].value = 'casa';
    await fire(p.el['apply-form'], 'submit');
    check('con todas aplicadas, el desplegable se oculta y el foco va a su "Quitar"', p.el['apply-form'].hidden === true && focused === rowButton(appliedRows(p)[1], 'Quitar'));
}
{
    const customized = weekOf('2026-12-13', { '2026-12-16': [act('trabajar', 'Trabajar', '10:00', '14:00', { templateId: 'oficina' })] });
    customized.days[3].templates = [{ id: 'oficina', name: 'Oficina', customized: true }];
    const again = withTemplates([{ id: 'oficina', name: 'Oficina', customized: false }], [act('trabajar', 'Trabajar', '09:00', '14:00', { templateId: 'oficina' })]);
    const p = await open([weekOk(customized), dayOk(again, 'Plantilla aplicada.')], { templates: TEMPLATES });
    const row = appliedRows(p)[0];
    check('retocada este día: lo dice en texto y ofrece "Volver a aplicar"', row.tree().some(e => e.textContent === 'Modificada este día') && rowButton(row, 'Volver a aplicar') !== undefined);
    await click(rowButton(row, 'Volver a aplicar'));
    check('"Volver a aplicar" usa la misma ruta que aplicar', p.fetches[2]?.path === '/planning/days/templates/apply' && p.fetches[2].body.templateId === 'oficina' && p.fetches[2].body.date === '2026-12-16');
    check('después ya no está retocada, el día se repinta y el foco va a "Quitar"', !appliedRows(p)[0].tree().some(e => e.textContent === 'Modificada este día')
        && read(cardOf(p, 'Trabajar')).startsWith('Trabajar | 09:00–14:00') && focused === rowButton(appliedRows(p)[0], 'Quitar'));
}
{
    const withOffice = weekOf('2026-12-13', { '2026-12-16': [act('trabajar', 'Trabajar', '09:00', '14:00', { templateId: 'oficina' }), act('pan', 'Comprar pan')] });
    withOffice.days[3].templates = [{ id: 'oficina', name: 'Oficina', customized: false }];
    const removed = withTemplates([], [act('pan', 'Comprar pan')]);
    const cancelled = await open([weekOk(withOffice)], { templates: TEMPLATES, confirmAnswer: false });
    await click(rowButton(appliedRows(cancelled)[0], 'Quitar'));
    check('quitar pide confirmación explicando qué se borra, y al cancelar no quita', cancelled.confirms[0]?.startsWith('¿Quitar la plantilla "Oficina" de este día?')
        && cancelled.confirms[0].includes('Las que ya hiciste se quedan como sueltas.') && cancelled.fetches.length === 2);
    const p = await open([weekOk(withOffice), dayOk(removed, 'Plantilla quitada.')], { templates: TEMPLATES });
    await click(rowButton(appliedRows(p)[0], 'Quitar'));
    check('al aceptar, sale POST /planning/days/templates/remove', JSON.stringify(p.fetches[2]?.body) === JSON.stringify({ date: '2026-12-16', templateId: 'oficina' }) && p.fetches[2]?.path === '/planning/days/templates/remove');
    check('se repinta sin ella, vuelve al desplegable y el foco va ahí', cardOf(p, 'Trabajar') === undefined && appliedRows(p).length === 0
        && options(p).includes('Oficina') && focused === p.el['template-select'] && p.toasts()[0]?.text === 'Plantilla quitada.');
}
{
    const p = await open([weekOk(SAMPLE), fails(404, 'NOT_FOUND', 'La plantilla no existe.'), weekOk(SAMPLE), { status: 200, json: { status: 'success', code: null, msg: 'ok', data: { templates: [TEMPLATES[1]] } } }], { templates: TEMPLATES });
    p.el['template-select'].value = 'oficina';
    await fire(p.el['apply-form'], 'submit');
    check('si la borraron en otra pestaña, avisa y vuelve a pedir la semana y tus plantillas', p.toasts().some(t => t.kind === 'warning' && t.text === 'La plantilla no existe.')
        && p.fetches[3]?.path === '/planning/week?date=2026-12-16' && p.fetches[4]?.path === '/planning/templates' && JSON.stringify(options(p)) === JSON.stringify(['Casa <img src=x onerror=alert(1)>']),
        JSON.stringify(p.fetches.map(f => f.path)));
}
{
    const p = await open([weekOk(SAMPLE), fails(400, 'INVALID_INPUT', 'Un día admite 100 actividades como mucho.')], { templates: TEMPLATES });
    p.el['template-select'].value = 'oficina';
    await fire(p.el['apply-form'], 'submit');
    check('si el día se pasaría de 100, enseña el mensaje del servidor', p.toasts().some(t => t.kind === 'error' && t.text === 'Un día admite 100 actividades como mucho.'));
}
{
    const p = await open([weekOk(SAMPLE), dayOk(withTemplates([]))], { templates: TEMPLATES });
    await click(strip(p)[2]);
    p.el['template-select'].value = 'casa';
    await fire(p.el['apply-form'], 'submit');
    check('se aplica al día elegido en la tira', p.fetches[2]?.body.date === '2026-12-15');
    check('nunca se escribe innerHTML, tampoco con nombres de plantilla', innerHtmlWrites === 0);
}

console.log('== Navegación ==');
{
    const { PATHS_NAVIGATION } = await importFresh('frontend/shared/jk-navigation/jk-navigation.js');
    check('jk-navigation enlaza "Mi semana"', PATHS_NAVIGATION.some(l => l.title === 'Mi semana' && l.path === '/Planning/Week/week.html'));
}

finish();
