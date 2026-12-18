// El detalle de una actividad (frontend/Planning/shared/activity-detail.js) con un navegador de mentira.
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/activity-detail.test.mjs`.
// Comprueba qué muestra, a dónde va el foco y qué recibe cada callback; no prueba el CSS ni el <dialog> real.
import { check, finish, importFresh } from './support/harness.mjs';

let innerHtmlWrites = 0;
let focused = null;
class FakeElement {
    constructor(tag) {
        this.tagName = tag; this.textContent = ''; this.children = []; this.listeners = {}; this.attrs = {};
        this.removed = false; this.open = false; this.disabled = false; this.id = '';
        const classes = new Set();
        this.classList = { add: (...c) => c.forEach(x => classes.add(x)), contains: c => classes.has(c) };
    }
    set innerHTML(v) { innerHtmlWrites++; }
    append(...els) { this.children.push(...els); }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    getAttribute(k) { return this.attrs[k] ?? null; }
    removeAttribute(k) { delete this.attrs[k]; }
    addEventListener(type, fn) { (this.listeners[type] ??= []).push(fn); }
    remove() { this.removed = true; }
    focus() { focused = this; }
    showModal() { this.open = true; }
    close() { this.open = false; for (const fn of this.listeners.close ?? []) fn(); }
    tree() { return this.children.flatMap(c => [c, ...c.tree()]); }
    /** La hoja del móvil: abajo, a todo el ancho de 375px. */
    getBoundingClientRect() { return { left: 0, right: 375, top: 400, bottom: 812 }; }
}
const body = new FakeElement('body');
let desktop = false;
globalThis.window = { document: { body, createElement: tag => new FakeElement(tag), createElementNS: (ns, tag) => new FakeElement(tag) }, matchMedia: query => ({ matches: desktop && query === '(min-width: 768px)' }) };

const { openActivityDetail } = await importFresh('frontend/Planning/shared/activity-detail.js');

const act = (extra = {}) => ({ id: 'a1', title: 'Llamar al banco por la tarjeta que llegó dañada', notes: 'Tener a mano\nel número de cliente',
    start: '23:00', end: '07:00', color: 'orange', done: false, templateId: null, ...extra });
const buttons = dialog => dialog.tree().filter(e => e.tagName === 'button');
/** Un botón por su nombre: su texto o, si es un icono, su aria-label. */
const buttonOf = (dialog, text) => buttons(dialog).find(b => (b.textContent || b.attrs['aria-label']) === text);
/** Las parejas dt/dd: { Horario: '…', Estado: '…', … }; el color, con el texto de sus partes. */
function facts(dialog) {
    const list = dialog.tree().find(e => e.tagName === 'dl').children;
    const out = {};
    for (let i = 0; i < list.length; i += 2) out[list[i].textContent] = list[i + 1].textContent || list[i + 1].children.map(c => c.textContent).join('');
    return out;
}
async function click(target, event = {}) { for (const fn of target.listeners.click ?? []) await fn({ target, ...event }); }

function open(options = {}) {
    const calls = [];
    const handle = openActivityDetail({
        activity: act(), notices: ['Viene del día anterior', 'Se cruza con Correr'], templateName: null,
        onEdit: a => calls.push(['edit', a]), onToggle: async a => { calls.push(['toggle', a]); return { ...a, done: !a.done }; },
        onDelete: a => calls.push(['delete', a]), onClose: () => calls.push(['close']),
        ...options,
    });
    const dialog = body.children.at(-1);
    return { dialog, calls, handle };
}

console.log('== Lo que muestra ==');
{
    const { dialog } = open();
    check('es un diálogo modal abierto, nombrado por su título', dialog.tagName === 'dialog' && dialog.open && dialog.classList.contains('activity-detail')
        && dialog.attrs['aria-labelledby'] === 'activity-detail-title');
    const heading = dialog.tree().find(e => e.tagName === 'h2');
    check('el título completo, sobre el color de la actividad', heading.textContent === 'Llamar al banco por la tarjeta que llegó dañada' && heading.id === 'activity-detail-title'
        && dialog.children[0].classList.contains('activity--orange'));
    const f = facts(dialog);
    check('el horario dice que termina al día siguiente', f.Horario === '23:00–07:00 (día siguiente)', f.Horario);
    check('el estado, la plantilla (o que es suelta) y el color por su nombre', f.Estado === 'Pendiente' && f.Plantilla === 'Ninguna: es suelta' && f.Color === 'Naranja', JSON.stringify(f));
    check('las notas completas, con sus saltos de línea', f.Notas === 'Tener a mano\nel número de cliente');
    const notices = dialog.tree().find(e => e.tagName === 'ul');
    check('los avisos de la tarjeta, en una lista', notices.children.map(li => li.textContent).join(' / ') === 'Viene del día anterior / Se cruza con Correr');
    check('cuatro botones, en este orden para el teclado: Editar, Marcar como hecha, Borrar y Cerrar',
        buttons(dialog).map(b => b.textContent || b.attrs['aria-label']).join() === 'Editar,Marcar como hecha,Borrar,Cerrar' && buttons(dialog).every(b => b.type === 'button'));
    const close = buttonOf(dialog, 'Cerrar');
    check('"Cerrar" es un icono, fuera de las acciones: sin texto, con nombre y la pista al pasar el ratón', close.textContent === '' && close.title === 'Cerrar'
        && close.classList.contains('activity-detail__close') && dialog.children.at(-1) === close && close.children[0].attrs['aria-hidden'] === 'true');
    check('el foco va al primer botón', focused === buttonOf(dialog, 'Editar'));
    check('el estado se anuncia al cambiar', dialog.tree().find(e => e.tagName === 'dd' && e.textContent === 'Pendiente').attrs['aria-live'] === 'polite');
}
{
    const { dialog } = open({ activity: act({ start: null, end: null, notes: null, done: true, color: 'violeta-raro' }), notices: [], templateName: 'Oficina' });
    const f = facts(dialog);
    check('sin hora lo dice; sin notas no hay fila de notas', f.Horario === 'Sin hora' && !('Notas' in f), JSON.stringify(f));
    check('hecha, con su plantilla', f.Estado === 'Hecha' && f.Plantilla === 'Oficina' && buttonOf(dialog, 'Marcar como pendiente') !== undefined);
    check('un color que no es de la paleta se queda en el gris base, sin clase', f.Color === 'Gris' && !dialog.children[0].classList.contains('activity--violeta-raro'));
    check('sin avisos no hay lista', dialog.tree().every(e => e.tagName !== 'ul'));
}

console.log('== Botones ==');
{
    const { dialog, calls } = open();
    await click(buttonOf(dialog, 'Marcar como hecha'));
    check('marcar llama a onToggle con la actividad', calls[0][0] === 'toggle' && calls[0][1].id === 'a1' && calls[0][1].done === false);
    const f = facts(dialog);
    check('el detalle sigue abierto y muestra el estado nuevo', dialog.open && f.Estado === 'Hecha' && buttonOf(dialog, 'Marcar como pendiente') !== undefined, JSON.stringify(f));
    await click(buttonOf(dialog, 'Marcar como pendiente'));
    check('la segunda vez sale de lo que se ve ahora: done true', calls[1][1].done === true && facts(dialog).Estado === 'Pendiente');
    await click(buttonOf(dialog, 'Editar'));
    await click(buttonOf(dialog, 'Borrar'));
    check('editar y borrar reciben la actividad como está ahora', calls[2][0] === 'edit' && calls[2][1].done === false && calls[3][0] === 'delete' && calls[3][1].id === 'a1');
    check('ninguno de los dos cierra el detalle por su cuenta: lo decide la página', dialog.open && !calls.some(c => c[0] === 'close'));
}
{
    const { dialog, calls } = open({ onToggle: async () => null });
    await click(buttonOf(dialog, 'Marcar como hecha'));
    check('si marcar falla (null), nada cambia y el botón vuelve a estar disponible', facts(dialog).Estado === 'Pendiente' && !('aria-disabled' in buttonOf(dialog, 'Marcar como hecha').attrs) && calls.length === 0);
}
{
    let release; let toggles = 0;
    const { dialog } = open({ onToggle: () => { toggles++; return new Promise(resolve => { release = resolve; }); } });
    const toggle = buttonOf(dialog, 'Marcar como hecha');
    focused = toggle;
    const pending = click(toggle);
    check('mientras se marca, el botón está ocupado (aria-disabled), no desactivado: no pierde el foco', toggle.attrs['aria-disabled'] === 'true' && !toggle.disabled && focused === toggle);
    await click(toggle);
    check('  y otra pulsación mientras tanto no vuelve a marcar', toggles === 1);
    release(null); await pending;
}

console.log('== Cerrar ==');
{
    const { dialog, calls } = open();
    await click(buttonOf(dialog, 'Cerrar'));
    check('"Cerrar" lo cierra, lo quita de la página y avisa a la página', !dialog.open && dialog.removed && calls.map(c => c[0]).join() === 'close');
}
{
    const { dialog, calls, handle } = open();
    // Escape cierra el <dialog> real, que dispara 'close' como aquí close()
    dialog.close();
    check('Escape (el cierre del navegador) hace lo mismo', dialog.removed && calls.map(c => c[0]).join() === 'close');
    handle.close();
    check('cerrarlo otra vez desde la página no vuelve a avisar', calls.length === 1);
}
{
    const { dialog, calls, handle } = open();
    handle.close();
    check('la página puede cerrarlo', !dialog.open && dialog.removed && calls.map(c => c[0]).join() === 'close');
}

console.log('== Tocar fuera ==');
{
    const { dialog, calls } = open();
    await click(dialog, { clientX: 20, clientY: 450 });
    check('en el móvil, un toque dentro de la hoja que no es un botón (su margen) no la cierra', dialog.open && calls.length === 0);
    await click(dialog, { target: buttons(dialog)[0], clientX: 100, clientY: 100 });
    check('un clic que viene de dentro (de un botón) tampoco', dialog.open);
    await click(dialog, { clientX: 100, clientY: 100 });
    check('tocar fuera de la hoja (el velo) la cierra y avisa a la página', !dialog.open && dialog.removed && calls.map(c => c[0]).join() === 'close');
}
{
    desktop = true;
    const { dialog, calls } = open();
    await click(dialog, { clientX: 100, clientY: 100 });
    check('desde 768px, pulsar fuera no lo cierra', dialog.open && calls.length === 0);
    desktop = false;
}

check('nunca se escribe innerHTML', innerHtmlWrites === 0);

finish();
