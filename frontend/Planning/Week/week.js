import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { fetchAPI, me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { ACTIVITY_COLORS, timeLabel } from "../shared/activities.js";
import { openActivityForm } from "../shared/activity-form.js";
import { openActivityDetail } from "../shared/activity-detail.js";
import {
    WEEKDAYS, WEEKDAYS_SHORT, dayLabel, dayNumber, isPlannable, minutesNow, monthGrid, monthHasPlannableDays,
    monthLabel, monthOf, moveWithinLimits, shiftMonth, todayLocal, weekLabel, weekOf, weekdayOf,
} from "./week-dates.js";
import {
    CONTINUATION_NOTICE, addedActivityId, dateOfBlock, dayIn, layoutOfDay, overlapNotice, slotAt, withDay,
} from "./week-model.js";

const byId = id => window.document.getElementById(id);
const prevWeekBtn = byId('prev-week');
const nextWeekBtn = byId('next-week');
const weekLabelEl = byId('week-label');
const strip = byId('week-strip');
const todayBtn = byId('today-btn');
const monthToggle = byId('month-toggle');
const monthPanel = byId('month-panel');
const prevMonthBtn = byId('prev-month');
const nextMonthBtn = byId('next-month');
const monthLabelEl = byId('month-label');
const calendarHead = byId('calendar-head');
const calendarBody = byId('calendar-body');
const dayTitle = byId('day-title');
const addBtn = byId('add-btn');
const untimedList = byId('untimed');
const scroller = byId('timeline-scroll');
const timeline = byId('timeline');
const lanes = byId('lanes');
const appliedList = byId('applied');
const applyForm = byId('apply-form');
const templateSelect = byId('template-select');
const applyBtn = byId('apply-btn');
const noTemplatesMsg = byId('no-templates');

const DAY_MINUTES = 24 * 60;
/** Los bloques de menos de 45 minutos van compactos: con el alto mínimo (4.4rem), título y hora justo caben en dos líneas. */
const SHORT_BLOCK_MINUTES = 45;
/** Al abrir otro día que no es hoy, la línea de tiempo empieza a esta hora. */
const DEFAULT_SCROLL_MINUTES = 7 * 60;

/** La semana tal como la dio el servidor la última vez: { start, carriedOver, days }. */
let week = null;
let selected = todayLocal();
/** El mes que enseña el calendario: empieza en el del día elegido, pero se puede mover sin elegir día. */
let shownMonth = monthOf(selected);
/** Cada carga de semana lleva un número: si llega una respuesta vieja después de una nueva, se descarta. */
let lastLoad = 0;
/** Los botones de la tira por fecha, y los de cada tarjeta por "id:parte", para devolverles el foco tras repintar. */
let stripButtons = new Map();
let cardControls = new Map();
/** Las plantillas de la persona ({ id, name }), para el desplegable de aplicar; null si no se pudieron cargar. */
let templates = null;
/** Los botones de cada plantilla aplicada al día, por id, para devolverles el foco. */
let appliedControls = new Map();

prevWeekBtn.addEventListener('click', () => moveWeek(-7));
nextWeekBtn.addEventListener('click', () => moveWeek(7));
todayBtn.addEventListener('click', async () => {
    if (await select(todayLocal())) scrollToStart();
});
monthToggle.addEventListener('click', () => (monthPanel.hidden ? openMonth() : closeMonth()));
prevMonthBtn.addEventListener('click', () => moveMonth(-1));
nextMonthBtn.addEventListener('click', () => moveMonth(1));
monthPanel.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    event.preventDefault();
    closeMonth();
    monthToggle.focus();
});
addBtn.addEventListener('click', () => askNewActivity(null));
applyForm.addEventListener('submit', event => {
    event.preventDefault();
    if (templateSelect.value !== '') applyTemplate(templateSelect.value, applyBtn);
});
lanes.addEventListener('click', onEmptySlot);

init();

async function init() {
    paintHours();
    calendarHead.replaceChildren(...WEEKDAYS_SHORT.map((short, i) => {
        const cell = element('th', '', short);
        cell.scope = 'col';
        cell.setAttribute('abbr', WEEKDAYS[i]);
        return cell;
    }));
    const session = await me();
    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo comprobar tu sesión. Intenta de nuevo más tarde.');
        return;
    }
    if (session.state !== 'ok') return;
    if (await select(selected)) scrollToStart();
    await loadTemplates();
    // La línea de "ahora" avanza sola; con otro día elegido no se pinta.
    window.setInterval(paintNow, 60 * 1000);
}

// ---- Elegir el día ----

/**
 * Muestra ese día. Si es de otra semana, la pide antes; si no llega, se queda el día que había y se avisa.
 *
 * @returns {Promise<boolean>} si se pudo mostrar
 */
async function select(date) {
    if (date === null || !isPlannable(date)) return false;
    const load = ++lastLoad;
    if (dayIn(week, date) === null) {
        const response = await fetchAPI(`/planning/week?date=${date}`, null, 'GET');
        if (load !== lastLoad) return false;
        const loaded = response.data?.data?.week;
        // Una semana que no contiene el día pedido tampoco vale: se pintaría vacío un día que puede tener actividades.
        if (response.status !== 200 || !isWeek(loaded) || dayIn(loaded, date) === null) {
            if (response.status !== 401) toast(null, 'error', 'No se pudo cargar la semana. Intenta de nuevo.');
            return false;
        }
        week = loaded;
    }
    selected = date;
    render();
    return true;
}

async function moveWeek(days) {
    await select(moveWithinLimits(selected, days));
}

/** Vuelve a pedir la semana del día elegido: otra pestaña cambió algo que esta no sabía. */
async function reloadWeek() {
    week = null;
    if (!await select(selected)) render();
}

function isWeek(value) {
    return typeof value?.start === 'string' && Array.isArray(value.carriedOver)
        && Array.isArray(value.days) && value.days.length === 7 && value.days.every(isDay);
}

function isDay(value) {
    return typeof value?.date === 'string' && Array.isArray(value.activities);
}

function render() {
    paintPicker();
    if (!monthPanel.hidden) paintMonth();
    paintDay();
}

function paintPicker() {
    const today = todayLocal();
    weekLabelEl.textContent = capitalized(weekLabel(selected));
    prevWeekBtn.disabled = moveWithinLimits(selected, -7) === null;
    nextWeekBtn.disabled = moveWithinLimits(selected, 7) === null;

    stripButtons = new Map();
    strip.replaceChildren(...weekOf(selected).map(date => {
        const button = dayButton(date, today, 'week__strip-day');
        button.append(element('span', 'week__strip-weekday', WEEKDAYS_SHORT[weekdayOf(date)]),
            element('span', 'week__strip-number', String(dayNumber(date))));
        button.addEventListener('click', async () => {
            await select(date);
            stripButtons.get(selected)?.focus();
        });
        stripButtons.set(date, button);
        return button;
    }));
}

/** Un botón de día, para la tira o el calendario: marca el elegido (aria-pressed) y hoy (aria-current). */
function dayButton(date, today, className) {
    const button = element('button', className);
    button.type = 'button';
    button.setAttribute('aria-label', capitalized(dayLabel(date)) + (date === today ? ', hoy' : ''));
    button.setAttribute('aria-pressed', String(date === selected));
    if (date === today) button.setAttribute('aria-current', 'date');
    button.disabled = !isPlannable(date);
    return button;
}

// ---- Calendario del mes ----

function openMonth() {
    shownMonth = monthOf(selected);
    paintMonth();
    monthPanel.hidden = false;
    monthToggle.setAttribute('aria-expanded', 'true');
    monthToggle.textContent = 'Ocultar mes';
}

function closeMonth() {
    monthPanel.hidden = true;
    monthToggle.setAttribute('aria-expanded', 'false');
    monthToggle.textContent = 'Ver mes';
}

function moveMonth(months) {
    shownMonth = shiftMonth(shownMonth, months);
    paintMonth();
}

function paintMonth() {
    const today = todayLocal();
    monthLabelEl.textContent = capitalized(monthLabel(shownMonth));
    prevMonthBtn.disabled = !monthHasPlannableDays(shiftMonth(shownMonth, -1));
    nextMonthBtn.disabled = !monthHasPlannableDays(shiftMonth(shownMonth, 1));
    const selectedWeek = new Set(weekOf(selected));

    calendarBody.replaceChildren(...monthGrid(shownMonth).map(days => {
        const row = element('tr', days.some(d => selectedWeek.has(d.date)) ? 'week__calendar-week--selected' : '');
        row.append(...days.map(({ date, inMonth }) => {
            const cell = element('td');
            const button = dayButton(date, today, inMonth ? 'week__calendar-day' : 'week__calendar-day week__calendar-day--outside');
            button.textContent = String(dayNumber(date));
            button.addEventListener('click', async () => {
                closeMonth();
                await select(date);
                stripButtons.get(selected)?.focus();
            });
            cell.append(button);
            return cell;
        }));
        return row;
    }));
}

// ---- El día ----

function paintDay() {
    dayTitle.textContent = capitalized(dayLabel(selected));
    const { untimed, blocks } = layoutOfDay(week, selected);
    cardControls = new Map();

    untimedList.replaceChildren(...untimed.map(activity => {
        const item = element('li');
        item.append(card(activity, { date: selected, part: 'whole', notices: [] }));
        return item;
    }));
    untimedList.classList.toggle('hidden', untimed.length === 0);

    lanes.replaceChildren(...blocks.map(block => {
        const notices = [block.part === 'continuation' ? CONTINUATION_NOTICE : null, overlapNotice(block)].filter(Boolean);
        const placed = card(block.activity, { date: dateOfBlock(block, selected), part: block.part, notices });
        placed.classList.add('week__block');
        // En el móvil, una que baja empujada mide desde donde baja hasta su fin (o el alto mínimo)
        const pushedMinutes = Math.max(block.bottom - block.pushedTop, 0);
        if (Math.min(block.bottom - block.top, pushedMinutes) < SHORT_BLOCK_MINUTES) placed.classList.add('week__block--short');
        // week.css decide con ellas: columnas lado a lado desde 768px; cascada y empujadas hacia abajo por debajo
        placed.style.setProperty('--top', percent(block.top / DAY_MINUTES));
        placed.style.setProperty('--height', percent((block.bottom - block.top) / DAY_MINUTES));
        placed.style.setProperty('--pushed-top', percent(block.pushedTop / DAY_MINUTES));
        placed.style.setProperty('--pushed-height', percent(pushedMinutes / DAY_MINUTES));
        placed.style.setProperty('--column', String(block.column));
        placed.style.setProperty('--columns', String(block.columns));
        placed.style.setProperty('--cascade', String(block.cascade));
        placed.style.setProperty('--stack', String(block.stack));
        return placed;
    }));
    // La línea de la hora actual se apila por encima del último bloque
    lanes.style.setProperty('--blocks', String(blocks.length));
    paintNow();
    paintTemplates();
}

/** Una actividad con sus tres controles: marcar (icono), abrir su detalle (el texto) y borrar (icono). */
function card(activity, { date, part, notices }) {
    const box = element('div', 'activity week__card');
    if (ACTIVITY_COLORS.some(c => c.value === activity.color)) box.classList.add(`activity--${activity.color}`);
    if (activity.done) box.classList.add('week__card--done');
    if (part === 'continuation') box.classList.add('week__card--continued');

    const toggle = iconButton(activity.done ? 'Marcar como pendiente' : 'Marcar como hecha', 'check', 'week__toggle');
    toggle.setAttribute('aria-label', `Hecha: ${activity.title}`);
    toggle.setAttribute('aria-pressed', String(activity.done));
    toggle.addEventListener('click', () => markFromCard(date, activity, part, toggle));

    const open = element('button', 'week__card-main');
    open.type = 'button';
    open.append(element('span', 'activity__title', activity.title), element('span', 'activity__time', timeLabel(activity)),
        ...notices.map(notice => element('span', 'week__notice', notice)));
    // En un bloque corto, o partido por un cruce, el texto se corta: con el ratón encima se lee entero, y en el detalle.
    open.title = [activity.title, timeLabel(activity), ...notices].join('\n');
    open.addEventListener('click', () => showDetail(date, activity, part, notices));

    const remove = iconButton('Borrar', 'trash', 'week__remove');
    remove.setAttribute('aria-label', `Borrar ${activity.title}`);
    remove.addEventListener('click', () => deleteFromCard(date, activity, remove));

    cardControls.set(`${activity.id}:${part}`, { toggle, open });
    box.append(toggle, open, remove);
    return box;
}

function paintHours() {
    for (let hour = 0; hour < 24; hour++) {
        const label = element('span', 'week__hour', `${String(hour).padStart(2, '0')}:00`);
        label.setAttribute('aria-hidden', 'true');
        label.style.top = percent(hour / 24);
        timeline.append(label);
    }
}

/** La línea de la hora actual, solo en el día de hoy. Es decorativa: la hora de cada actividad ya va escrita. */
function paintNow() {
    window.document.getElementById('now-line')?.remove();
    if (selected !== todayLocal()) return;
    const line = element('div', 'week__now');
    line.id = 'now-line';
    line.setAttribute('aria-hidden', 'true');
    line.style.top = percent(minutesNow() / DAY_MINUTES);
    lanes.append(line);
}

/** Hoy empieza una hora antes de ahora; otro día, a las 07:00. */
function scrollToStart() {
    const minutes = selected === todayLocal() ? Math.max(minutesNow() - 60, 0) : DEFAULT_SCROLL_MINUTES;
    scroller.scrollTop = (minutes / DAY_MINUTES) * timeline.scrollHeight;
}

// ---- Cambios en las actividades ----

/** Un clic en un hueco de la línea de tiempo (no en una tarjeta) propone esa media hora. */
function onEmptySlot(event) {
    if (event.target !== lanes) return;
    const box = lanes.getBoundingClientRect();
    askNewActivity(slotAt((event.clientY - box.top) / box.height));
}

function askNewActivity(slot) {
    const date = selected;
    openActivityForm({
        title: 'Nueva actividad',
        submitText: 'Añadir',
        activity: slot,
        onSave: data => createActivity(date, data),
    });
}

function askEditActivity(date, activity, part) {
    openActivityForm({
        title: 'Editar actividad',
        submitText: 'Guardar',
        activity,
        onSave: data => updateActivity(date, activity, part, data),
    });
}

async function createActivity(date, data) {
    const before = dayIn(week, date)?.activities ?? [];
    const response = await fetchAPI('/planning/activities/create', { date, ...data }, 'POST');
    const day = changedDay(response, 201);
    if (day === null) return showChangeError(response, 'No se pudo añadir la actividad.');
    afterChange(day, response);
    const added = addedActivityId(before, day.activities);
    (cardControls.get(`${added}:whole`) ?? cardControls.get(`${added}:first`))?.open.focus();
}

async function updateActivity(date, activity, part, data) {
    const response = await fetchAPI('/planning/activities/update', { date, activityId: activity.id, ...data }, 'POST');
    const day = changedDay(response, 200);
    if (day === null) return showChangeError(response, 'No se pudo guardar la actividad.');
    afterChange(day, response);
    // Con otra hora puede haber cambiado de parte (de "whole" a "first"): se busca la que haya.
    const controls = cardControls.get(`${activity.id}:${part}`) ?? cardControls.get(`${activity.id}:whole`) ?? cardControls.get(`${activity.id}:first`);
    controls?.open.focus();
}

async function markFromCard(date, activity, part, button) {
    button.disabled = true;
    const { activity: marked } = await markActivity(date, activity);
    button.disabled = false;
    if (marked) cardControls.get(`${activity.id}:${part}`)?.toggle.focus();
}

async function deleteFromCard(date, activity, button) {
    button.disabled = true;
    const { deleted } = await deleteActivity(date, activity);
    button.disabled = false;
    // La tarjeta ya no existe: sin esto, quien va con el teclado volvería al principio de la página.
    if (deleted) addBtn.focus();
}

/**
 * Marca o desmarca. Lo usan la tarjeta y el detalle.
 *
 * @returns {Promise<{ activity?: object, gone?: boolean }>} la actividad como queda, o si ya no estaba en ese día
 */
async function markActivity(date, activity) {
    const response = await fetchAPI('/planning/activities/done', { date, activityId: activity.id, done: !activity.done }, 'POST');
    const day = changedDay(response, 200);
    if (day === null) return { gone: await showChangeError(response, 'No se pudo marcar la actividad.') };
    afterChange(day, response);
    return { activity: day.activities.find(a => a.id === activity.id) ?? { ...activity, done: !activity.done } };
}

/**
 * Borra, tras confirmarlo. Lo usan la tarjeta y el detalle.
 *
 * @returns {Promise<{ deleted?: boolean, gone?: boolean }>} si se borró, o si ya no estaba en ese día
 */
async function deleteActivity(date, activity) {
    if (!window.confirm(`¿Borrar "${activity.title}"?`)) return {};
    const response = await fetchAPI('/planning/activities/delete', { date, activityId: activity.id }, 'POST');
    const day = changedDay(response, 200);
    if (day === null) return { gone: await showChangeError(response, 'No se pudo borrar la actividad.') };
    afterChange(day, response);
    return { deleted: true };
}

// ---- El detalle de una actividad ----

/**
 * Abre el detalle de una tarjeta. Sus cambios van a `date`, que en la continuación es el día de ayer, como los iconos.
 * Al cerrarse, el foco vuelve a la tarjeta, buscada de nuevo: si se marcó, la página se repintó y es otra.
 */
function showDetail(date, activity, part, notices) {
    const key = `${activity.id}:${part}`;
    const opened = openActivityDetail({
        activity,
        notices,
        templateName: templateNameOf(date, activity.templateId),
        onEdit: current => {
            opened.close();
            // Antes de abrir el formulario, el foco en la tarjeta de ahora: el formulario lo devuelve ahí al cancelar.
            // Si se marcó desde el detalle, la tarjeta se repintó, y la que recuerda el navegador ya no existe.
            focusCard();
            askEditActivity(date, current, part);
        },
        onToggle: async current => {
            const { activity: marked, gone } = await markActivity(date, current);
            if (gone) opened.close();
            return marked ?? null;
        },
        onDelete: async current => {
            const { deleted, gone } = await deleteActivity(date, current);
            if (!deleted && !gone) return;
            opened.close();
            if (deleted) addBtn.focus();
        },
        onClose: () => focusCard(),
    });
    const focusCard = () => (cardControls.get(key)?.open ?? addBtn).focus();
}

/** El nombre de su plantilla: la del día si la tiene aplicada, o la de tus plantillas. null si es suelta. */
function templateNameOf(date, templateId) {
    if (!templateId) return null;
    const applied = dayIn(week, date)?.templates ?? [];
    return applied.find(t => t.id === templateId)?.name ?? templates?.find(t => t.id === templateId)?.name ?? null;
}

/** El día que devuelve el servidor tras un cambio, o null si la respuesta no es la esperada. */
function changedDay(response, okStatus) {
    const day = response.data?.data?.day;
    return response.status === okStatus && isDay(day) ? day : null;
}

/** Repinta con el día nuevo y avisa con el mensaje del servidor ("Actividad hecha."). */
function afterChange(day, response) {
    week = withDay(week, day);
    paintDay();
    toast(null, 'success', response.data?.msg ?? 'Hecho.');
}

/** Avisa del fallo. @returns {Promise<boolean>} si lo cambiado ya no existe (otra pestaña lo borró) */
async function showChangeError(response, fallback, { templatesToo = false } = {}) {
    if (response.status === null) {
        toast(null, 'error', 'No se pudo conectar con el servidor. Intenta de nuevo.');
        return false;
    }
    if (response.status === 401) return false; // fetchAPI ya está llevando al login
    if (response.data?.code === 'NOT_FOUND') {
        // La borró otra pestaña: se avisa y se pinta la semana como está ahora (y la lista de plantillas, si era una).
        toast(null, 'warning', response.data?.msg ?? 'Esa actividad ya no está en ese día.');
        await reloadWeek();
        if (templatesToo) await loadTemplates();
        return true;
    }
    toast(null, 'error', response.data?.msg ?? fallback);
    return false;
}

// ---- Plantillas del día ----

/** Las plantillas de la persona, para poder aplicarlas. Sin ellas, la loseta solo enseña las que ya tiene el día. */
async function loadTemplates() {
    const response = await fetchAPI('/planning/templates', null, 'GET');
    const loaded = response.data?.data?.templates;
    if (response.status !== 200 || !Array.isArray(loaded)) {
        if (response.status !== 401) toast(null, 'error', 'No se pudieron cargar tus plantillas. Intenta de nuevo más tarde.');
        templates = null;
    } else {
        templates = loaded.filter(t => typeof t?.id === 'string' && typeof t?.name === 'string').map(({ id, name }) => ({ id, name }));
    }
    paintTemplates();
}

/**
 * Las plantillas aplicadas al día elegido, cada una con "Quitar" y, si se retocó ese día, "Modificada este día" y
 * "Volver a aplicar". Debajo, el desplegable con las que todavía no tiene.
 */
function paintTemplates() {
    const day = dayIn(week, selected);
    const applied = day === null || !Array.isArray(day.templates) ? [] : day.templates;
    appliedControls = new Map();

    appliedList.replaceChildren(...applied.map(template => {
        const item = element('li', 'week__applied-item');
        const name = element('span', 'week__applied-name', template.name);
        const buttons = element('div', 'week__applied-buttons');
        const remove = smallButton('Quitar', `Quitar la plantilla ${template.name}`, () => removeTemplate(template, remove));
        let reapply = null;
        item.append(name);
        if (template.customized) {
            item.append(element('span', 'week__applied-note', 'Modificada este día'));
            reapply = smallButton('Volver a aplicar', `Volver a aplicar la plantilla ${template.name}`, () => applyTemplate(template.id, reapply));
            buttons.append(reapply);
        }
        buttons.append(remove);
        item.append(buttons);
        appliedControls.set(template.id, { reapply, remove });
        return item;
    }));
    appliedList.classList.toggle('hidden', applied.length === 0);

    const available = (templates ?? []).filter(t => !applied.some(a => a.id === t.id));
    templateSelect.replaceChildren(...available.map(t => {
        const option = element('option', '', t.name);
        option.value = t.id;
        return option;
    }));
    applyForm.hidden = day === null || available.length === 0;
    noTemplatesMsg.hidden = !(day !== null && templates !== null && templates.length === 0);
}

/** Aplica una plantilla al día elegido; también sirve para volver a aplicarla. */
async function applyTemplate(templateId, button) {
    const date = selected;
    button.disabled = true;
    const response = await fetchAPI('/planning/days/templates/apply', { date, templateId }, 'POST');
    button.disabled = false;
    const day = changedDay(response, 200);
    if (day === null) return showChangeError(response, 'No se pudo aplicar la plantilla.', { templatesToo: true });
    afterChange(day, response);
    // Desde el desplegable, el foco sigue en "Aplicar" si quedan más; si no, o al volver a aplicar, va a su "Quitar".
    if (button === applyBtn && !applyForm.hidden) applyBtn.focus();
    else appliedControls.get(templateId)?.remove.focus();
}

async function removeTemplate(template, button) {
    const question = `¿Quitar la plantilla "${template.name}" de este día?\n\n`
        + 'Se borran sus actividades pendientes. Las que ya hiciste se quedan como sueltas.';
    if (!window.confirm(question)) return;
    const date = selected;
    button.disabled = true;
    const response = await fetchAPI('/planning/days/templates/remove', { date, templateId: template.id }, 'POST');
    button.disabled = false;
    const day = changedDay(response, 200);
    if (day === null) return showChangeError(response, 'No se pudo quitar la plantilla.', { templatesToo: true });
    afterChange(day, response);
    // Su fila ya no existe: el foco va al desplegable, donde vuelve a estar.
    (applyForm.hidden ? addBtn : templateSelect).focus();
}

function smallButton(text, accessibleName, onClick) {
    const button = element('button', 'btn week__small-btn', text);
    button.type = 'button';
    button.setAttribute('aria-label', accessibleName);
    button.addEventListener('click', onClick);
    return button;
}

// ---- Piezas ----

/** Un botón con solo un icono: el nombre lo pone quien lo llama (aria-label) y `hint` sale al pasar el ratón. */
function iconButton(hint, icon, className) {
    const button = element('button', className);
    button.type = 'button';
    button.title = hint;
    button.append(svgIcon(icon));
    return button;
}

const SVG = 'http://www.w3.org/2000/svg';
const ICONS = {
    // El círculo se rellena cuando el botón está pulsado (aria-pressed="true"): lo pinta week.css.
    check: [['circle', { class: 'week__icon-ring', cx: '12', cy: '12', r: '9' }], ['path', { class: 'week__icon-check', d: 'M8 12.5l2.5 2.5L16 9.5' }]],
    trash: [['path', { d: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6' }]],
};

function svgIcon(name) {
    const svg = window.document.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    svg.classList.add('week__icon');
    for (const [tag, attributes] of ICONS[name]) {
        const shape = window.document.createElementNS(SVG, tag);
        for (const [key, value] of Object.entries(attributes)) shape.setAttribute(key, value);
        svg.append(shape);
    }
    return svg;
}

function percent(fraction) {
    return `${fraction * 100}%`;
}

function capitalized(text) {
    return text.charAt(0).toUpperCase() + text.slice(1);
}

function element(tag, classes = '', text = null) {
    const created = window.document.createElement(tag);
    if (classes !== '') created.classList.add(...classes.split(' '));
    if (text !== null) created.textContent = text;
    return created;
}
