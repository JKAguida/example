import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { fetchAPI, me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { browserTimeZone, FALLBACK_ZONE } from "../../shared/time-zone.js";
import { activityBlock, compareActivities } from "../shared/activities.js";
import { openActivityForm } from "../shared/activity-form.js";

const form = window.document.getElementById('template-form');
const formTitle = window.document.getElementById('form-title');
const nameInput = window.document.getElementById('name');
const activitiesList = window.document.getElementById('activities');
const noActivitiesMsg = window.document.getElementById('no-activities-msg');
const addActivityBtn = window.document.getElementById('add-activity-btn');
const saveBtn = window.document.getElementById('save-btn');
const cancelBtn = window.document.getElementById('cancel-btn');
const list = window.document.getElementById('template-list');
const emptyMsg = window.document.getElementById('empty-msg');

/** El mismo límite que el servidor, para avisar antes; quien decide es el servidor. */
const MAX_ACTIVITIES = 50;
/** El aviso de la zona es más largo que los demás: se deja más tiempo para leerlo. */
const ZONE_NOTICE_MS = 8000;

/** Las plantillas tal como las dio el servidor la última vez. */
let templates = [];
/**
 * Las actividades del formulario: { id, title, notes, start, end, color }. El id es null en las nuevas; las que ya
 * estaban lo conservan, porque con él reconoce el servidor las que ya están en un día.
 */
let activities = [];
/** El id de la plantilla que se está editando, o null si el formulario es de alta. */
let editingId = null;

form.addEventListener('submit', onSubmit);
cancelBtn.addEventListener('click', resetForm);
addActivityBtn.addEventListener('click', addActivity);

init();

async function init() {
    const session = await me();
    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo comprobar tu sesión. Intenta de nuevo más tarde.');
        return;
    }
    if (session.state === 'ok') await loadTemplates();
}

/** @returns {Promise<boolean>} si se pudieron cargar */
async function loadTemplates() {
    const response = await fetchAPI('/planning/templates', null, 'GET');
    if (response.status !== 200) {
        toast(null, 'error', 'No se pudieron cargar tus plantillas. Intenta de nuevo más tarde.');
        return false;
    }
    templates = Array.isArray(response.data?.data?.templates) ? response.data.data.templates : [];
    list.replaceChildren(...templates.map(templateCard));
    emptyMsg.classList.toggle('hidden', templates.length > 0);
    return true;
}

/**
 * Editar y borrar mandan la zona del navegador: de ella sale qué día es "hoy", desde el que cambian los días ya
 * planificados. El servidor puede no conocerla (Chrome todavía llama "Asia/Calcutta" a la India) y contesta
 * INVALID_INPUT, el mismo code que con cualquier otro dato que no vale. Se repite una vez en UTC: si ahora pasa, era la
 * zona. Repetir no duplica nada, porque un INVALID_INPUT sale antes de guardar.
 *
 * @returns {Promise<{ response: object, rejectedZone: ?string }>}
 */
async function postWithTimeZone(path, data) {
    const zone = browserTimeZone();
    const response = await fetchAPI(path, { ...data, timeZone: zone }, 'POST');
    if (response.data?.code !== 'INVALID_INPUT' || zone === FALLBACK_ZONE) return { response, rejectedZone: null };
    return { response: await fetchAPI(path, { ...data, timeZone: FALLBACK_ZONE }, 'POST'), rejectedZone: zone };
}

/** El aviso de que salió bien y, si hubo que usar UTC, que "hoy" puede no ser el de la persona. */
function notifyDone(msg, rejectedZone) {
    if (rejectedZone === null) return toast(null, 'success', msg);
    toast(ZONE_NOTICE_MS, 'warning', `${msg} El servidor no reconoce tu zona horaria (${rejectedZone}): "hoy" se ha contado en UTC.`);
}

// ---- Tarjetas de la lista ----

function templateCard(template) {
    const item = window.document.createElement('li');
    const title = window.document.createElement('h2');
    const lines = window.document.createElement('ul');
    const actions = window.document.createElement('div');

    item.classList.add('exercise');
    title.classList.add('exercise__name');
    title.textContent = template.name;
    lines.classList.add('templates__activities');
    lines.append(...activitiesOf(template).map(activity => {
        const line = window.document.createElement('li');
        line.append(activityBlock(activity));
        return line;
    }));

    actions.classList.add('exercise__actions');
    const editBtn = smallButton('Editar', `Editar la plantilla ${template.name}`, () => startEditing(template));
    const deleteBtn = smallButton('Borrar', `Borrar la plantilla ${template.name}`, () => deleteTemplate(template, deleteBtn));
    deleteBtn.classList.add('exercise__btn--danger');
    actions.append(editBtn, deleteBtn);

    item.append(title, lines, actions);
    return item;
}

function activitiesOf(template) {
    return Array.isArray(template.activities) ? template.activities : [];
}

function smallButton(text, accessibleName, onClick) {
    const button = window.document.createElement('button');
    button.type = 'button';
    button.classList.add('btn', 'exercise__btn');
    button.textContent = text;
    button.setAttribute('aria-label', accessibleName);
    button.addEventListener('click', onClick);
    return button;
}

// ---- Actividades del formulario ----

function renderActivities() {
    activities.sort(compareActivities);
    activitiesList.replaceChildren(...activities.map(activityRow));
    noActivitiesMsg.classList.toggle('hidden', activities.length > 0);
}

function activityRow(activity) {
    const row = window.document.createElement('li');
    const buttons = window.document.createElement('div');
    row.classList.add('templates__row');
    buttons.classList.add('templates__row-buttons');
    buttons.append(
        smallButton('Editar', `Editar la actividad ${activity.title}`, () => editActivity(activity)),
        smallButton('Quitar', `Quitar la actividad ${activity.title}`, () => {
            activities = activities.filter(a => a !== activity);
            renderActivities();
            // El botón pulsado ya no existe: sin esto, quien va con el teclado volvería al principio de la página.
            addActivityBtn.focus();
        }),
    );
    row.append(activityBlock(activity), buttons);
    return row;
}

function addActivity() {
    if (activities.length >= MAX_ACTIVITIES) {
        return toast(null, 'warning', `Una plantilla lleva ${MAX_ACTIVITIES} actividades como mucho.`);
    }
    openActivityForm({
        title: 'Nueva actividad',
        submitText: 'Añadir',
        activity: null,
        onSave: data => {
            activities.push({ id: null, ...data });
            clearFieldError();
            renderActivities();
        },
    });
}

function editActivity(activity) {
    openActivityForm({
        title: 'Editar actividad',
        submitText: 'Aceptar',
        activity,
        onSave: data => {
            Object.assign(activity, data);
            renderActivities();
            // La fila se ha vuelto a pintar, quizá en otro sitio: el foco va a su botón nuevo.
            const row = activitiesList.children[activities.indexOf(activity)];
            row?.querySelector('button')?.focus();
        },
    });
}

// ---- Alta y edición ----

function startEditing(template) {
    editingId = template.id;
    nameInput.value = template.name;
    // Copias: cancelar la edición no debe dejar cambiada la tarjeta.
    activities = activitiesOf(template).map(({ id, title, notes, start, end, color }) => ({ id, title, notes, start, end, color }));
    renderActivities();
    formTitle.textContent = 'Editar plantilla';
    saveBtn.textContent = 'Guardar cambios';
    cancelBtn.classList.remove('hidden');
    clearFieldError();
    form.scrollIntoView({ behavior: 'smooth' });
    nameInput.focus({ preventScroll: true });
}

function resetForm() {
    editingId = null;
    form.reset();
    activities = [];
    renderActivities();
    formTitle.textContent = 'Nueva plantilla';
    saveBtn.textContent = 'Guardar plantilla';
    cancelBtn.classList.add('hidden');
    clearFieldError();
}

async function onSubmit(event) {
    event.preventDefault();
    clearFieldError();
    if (nameInput.value.trim() === '') return showFieldError(nameInput, 'Escribe un nombre.');
    if (activities.length === 0) return showFieldError(activitiesList, 'Añade al menos una actividad.');

    saveBtn.disabled = true;
    try {
        await (editingId === null ? createTemplate() : updateTemplate(editingId));
    } finally {
        saveBtn.disabled = false;
    }
}

async function createTemplate() {
    const data = { name: nameInput.value, activities: activities.map(({ id, ...activity }) => activity) };
    const response = await fetchAPI('/planning/templates/create', data, 'POST');
    if (response.status !== 201) return showSaveError(response);
    toast(null, 'success', 'Plantilla creada.');
    resetForm();
    await loadTemplates();
}

async function updateTemplate(templateId) {
    const { response, rejectedZone } = await postWithTimeZone('/planning/templates/update', { templateId, name: nameInput.value, activities });
    if (response.status !== 200) return showSaveError(response);
    notifyDone('Plantilla actualizada.', rejectedZone);
    resetForm();
    await loadTemplates();
}

/** Lo escrito se queda en el formulario, salvo si la plantilla ya no existe. */
async function showSaveError(response) {
    if (response.status === null) {
        toast(null, 'error', 'No se pudo conectar con el servidor. Intenta de nuevo.');
        return;
    }
    const code = response.data?.code;
    const msg = response.data?.msg;
    if (code === 'UNIQUE_EXCEPTION') return showFieldError(nameInput, msg ?? 'Ya tienes una plantilla con ese nombre.');
    if (code === 'NOT_FOUND') {
        // La borró otra pestaña mientras se editaba: se vuelve al alta con la lista al día.
        toast(null, 'warning', 'Esa plantilla ya no existe.');
        resetForm();
        await loadTemplates();
        return;
    }
    if (code === 'INVALID_INPUT') {
        const stale = editingId !== null && await forgetMissingIds();
        return showFieldError(activitiesList, stale
            ? 'Esta plantilla cambió en otra pestaña y alguna de estas actividades ya no estaba. Revísalas y guarda otra vez para dejarlas así.'
            : 'Revisa el nombre y las actividades: algún dato no es válido.');
    }
    toast(null, 'error', msg ?? 'No se pudo guardar la plantilla.');
}

/**
 * Si otra pestaña quitó una actividad, su id ya no es de la plantilla y el servidor rechaza todo el cambio, una y otra
 * vez. Se mira cómo está ahora y las que faltan pasan a ser nuevas, para que el siguiente intento salga bien.
 *
 * @returns {Promise<boolean>} si había alguna
 */
async function forgetMissingIds() {
    if (!await loadTemplates()) return false;
    const current = templates.find(t => t.id === editingId);
    if (current === undefined) return false;
    const known = new Set(activitiesOf(current).map(a => a.id));
    const missing = activities.filter(a => a.id !== null && !known.has(a.id));
    for (const activity of missing) activity.id = null;
    return missing.length > 0;
}

async function deleteTemplate(template, button) {
    const question = `¿Borrar la plantilla "${template.name}"?\n\n`
        + 'De hoy en adelante, sus actividades pendientes se quitan de los días que la usan. '
        + 'Se quedan las que ya hiciste, los días pasados y los días en los que la modificaste.';
    if (!window.confirm(question)) return;

    button.disabled = true;
    const { response, rejectedZone } = await postWithTimeZone('/planning/templates/delete', { templateId: template.id });
    button.disabled = false;

    if (response.status === 200) {
        notifyDone('Plantilla borrada.', rejectedZone);
    } else if (response.data?.code === 'NOT_FOUND') {
        toast(null, 'warning', 'Esa plantilla ya no existía.');
    } else {
        toast(null, 'error', response.data?.msg ?? 'No se pudo borrar la plantilla.');
        return;
    }
    if (editingId === template.id) resetForm();
    await loadTemplates();
}

/** Un solo aviso a la vez, debajo del campo (o de la lista de actividades) y anunciado a los lectores de pantalla. */
function showFieldError(element, msg) {
    const error = window.document.createElement('span');
    error.classList.add('form__campo--error');
    error.id = 'field-error';
    error.setAttribute('role', 'alert');
    error.textContent = msg;
    element.classList.add('error');
    element.setAttribute('aria-describedby', 'field-error');
    element.after(error);
    (element === nameInput ? nameInput : addActivityBtn).focus();
}

function clearFieldError() {
    window.document.getElementById('field-error')?.remove();
    for (const element of [nameInput, activitiesList]) {
        element.classList.remove('error');
        element.removeAttribute('aria-describedby');
    }
}
