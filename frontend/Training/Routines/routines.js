import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { fetchAPI, me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { searchByName } from "../../shared/name-search.js";

const form = window.document.getElementById('routine-form');
const formTitle = window.document.getElementById('form-title');
const nameInput = window.document.getElementById('name');
const entriesList = window.document.getElementById('entries');
const addEntryBtn = window.document.getElementById('add-entry-btn');
const saveBtn = window.document.getElementById('save-btn');
const cancelBtn = window.document.getElementById('cancel-btn');
const list = window.document.getElementById('routine-list');
const emptyMsg = window.document.getElementById('empty-msg');
const noExercisesMsg = window.document.getElementById('no-exercises-msg');
const inProgressMsg = window.document.getElementById('in-progress-msg');
const newBtn = window.document.getElementById('new-btn');
const searchBox = window.document.getElementById('search-box');
const searchInput = window.document.getElementById('search');
const searchCount = window.document.getElementById('search-count');
const noMatchMsg = window.document.getElementById('no-match-msg');

/** Los mismos límites que el servidor, para avisar antes; quien decide es el servidor. */
const MAX_ENTRIES = 30;
const SETS = { min: 1, max: 20 };
const REPS = { min: 1, max: 100 };
const MAX_KG = 1000;

/** Los ejercicios del usuario, para los selectores de cada entrada. */
let exercises = [];
/** Las entradas del formulario, en orden. Cada una: { exerciseId, sets, repsMin, repsMax, weightKg } como texto. */
let entries = [];
/** El id de la rutina que se está editando, o null si el formulario es de alta. */
let editingId = null;
/** La última lista de rutinas que mandó el servidor (ya ordenada por nombre); el buscador filtra sobre ella. */
let routines = [];
/** La rutina de la sesión en curso, o null: su fila dice "Continuar" aunque se vuelva a pintar al buscar. */
let inProgressRoutine = null;
/** Si ya llegó una lista de rutinas: con la carga fallida, `routines` vacío no significa "no tienes rutinas". */
let loaded = false;

form.addEventListener('submit', onSubmit);
cancelBtn.addEventListener('click', closeForm);
newBtn.addEventListener('click', openNewForm);
searchInput.addEventListener('input', renderList);
addEntryBtn.addEventListener('click', () => {
    if (entries.length >= MAX_ENTRIES) return toast(null, 'warning', `Una rutina lleva ${MAX_ENTRIES} ejercicios como mucho.`);
    entries.push(newEntry());
    renderEntries();
});

init();

async function init() {
    const session = await me();
    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo comprobar tu sesión. Intenta de nuevo más tarde.');
        return;
    }
    if (session.state !== 'ok') return;
    if (await loadExercises()) await loadRoutines();
}

/** @returns {Promise<boolean>} si se pudieron cargar */
async function loadExercises() {
    const response = await fetchAPI('/training/exercises', null, 'GET');
    if (response.status !== 200) {
        toast(null, 'error', 'No se pudieron cargar tus ejercicios. Intenta de nuevo más tarde.');
        return false;
    }
    exercises = Array.isArray(response.data?.data?.exercises) ? response.data.data.exercises : [];
    const none = exercises.length === 0;
    noExercisesMsg.classList.toggle('hidden', !none);
    // Sin ejercicios no se puede armar una rutina: ni formulario ni botón flotante.
    if (none) {
        form.classList.add('hidden');
        newBtn.classList.add('hidden');
    } else if (form.classList.contains('hidden')) {
        newBtn.classList.remove('hidden');
    }
    if (!none && entries.length === 0) resetForm();
    return true;
}

async function loadRoutines() {
    const response = await fetchAPI('/training/routines', null, 'GET');
    if (response.status !== 200) {
        toast(null, 'error', 'No se pudieron cargar tus rutinas. Intenta de nuevo más tarde.');
        return;
    }
    routines = Array.isArray(response.data?.data?.routines) ? response.data.data.routines : [];
    loaded = true;
    const inProgress = await routineInProgress(routines);
    inProgressRoutine = inProgress?.routine ?? null;
    // Sin rutinas (y con ejercicios) el formulario de alta sale abierto y sin "Cancelar".
    if (routines.length === 0 && exercises.length > 0 && form.classList.contains('hidden')) openNewForm();
    cancelBtn.classList.toggle('hidden', routines.length === 0);
    renderList();
    renderInProgress(inProgress);
}

/** Pinta las rutinas cuyo nombre contiene lo buscado (ver shared/name-search.js), con el contador y el aviso. */
function renderList() {
    const { shown, count, noMatch } = searchByName(routines, searchInput.value, { one: 'rutina', many: 'rutinas', none: 'Ninguna rutina' });
    list.replaceChildren(...shown.map(routine => routineCard(routine, routine === inProgressRoutine)));
    emptyMsg.classList.toggle('hidden', routines.length > 0);
    searchBox.classList.toggle('hidden', routines.length === 0);
    searchCount.textContent = count;
    noMatchMsg.textContent = noMatch;
    noMatchMsg.classList.toggle('hidden', routines.length === 0 || shown.length > 0);
}

/**
 * La sesión en curso de la cuenta (la que se puede seguir en cualquier dispositivo) y su rutina de la lista, o null si no
 * hay, si es de una rutina que no está o si no se pudo pedir: es un extra y no merece un aviso de error.
 */
async function routineInProgress(routines) {
    const response = await fetchAPI('/training/workouts/in-progress', null, 'GET');
    // Con un error no llega; lo que no trae un routineId de texto no es una sesión en curso.
    const saved = response.data?.data?.inProgress;
    if (typeof saved?.routineId !== 'string') return null;
    const routine = routines.find(r => r?.id === saved.routineId);
    return routine === undefined ? null : { routine, startedAt: new Date(saved.startedAt) };
}

/** "Tienes una sesión en curso de «Torso», empezada el 7 dic, 16:50. Continuarla", con el nombre de ahora de la rutina. */
function renderInProgress(inProgress) {
    inProgressMsg.classList.toggle('hidden', inProgress === null);
    if (inProgress === null) {
        inProgressMsg.replaceChildren();
        return;
    }
    const { routine, startedAt } = inProgress;
    const when = Number.isNaN(startedAt.getTime())
        ? ''
        : `, empezada el ${new Intl.DateTimeFormat('es', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(startedAt)}`;
    const text = window.document.createElement('span');
    text.textContent = `Tienes una sesión en curso de «${routine.name}»${when}. `;
    const link = window.document.createElement('a');
    link.classList.add('routines__link');
    link.href = workoutUrl(routine);
    link.textContent = 'Continuarla';
    inProgressMsg.replaceChildren(text, link);
}

function workoutUrl(routine) {
    return `../Workout/workout.html#${encodeURIComponent(routine.id)}`;
}

// ---- Tarjetas de la lista ----

/**
 * Una fila por rutina, como en "Mis ejercicios": un <details> cuyo resumen es el nombre y que al desplegarse enseña las
 * entradas y, debajo, Editar y Borrar. En la fila solo queda "Entrenar" (o "Continuar"), que es lo de todos los días:
 * así en el móvil la fila cabe en una línea.
 *
 * @param {boolean} inProgress si es la rutina de la sesión en curso: su enlace dice "Continuar"
 */
function routineCard(routine, inProgress) {
    const item = window.document.createElement('li');
    const details = window.document.createElement('details');
    const summary = window.document.createElement('summary');
    const name = window.document.createElement('span');
    const body = window.document.createElement('div');
    const steps = window.document.createElement('ol');
    const manage = window.document.createElement('div');
    const actions = window.document.createElement('div');
    const editBtn = window.document.createElement('button');
    const deleteBtn = window.document.createElement('button');

    item.classList.add('exercise', 'exercise--row');
    details.classList.add('exercise__details');
    summary.classList.add('exercise__summary');
    name.classList.add('exercise__name');
    name.textContent = routine.name;
    summary.append(name);
    body.classList.add('exercise__body');
    steps.classList.add('routine__entries');
    steps.append(...(Array.isArray(routine.entries) ? routine.entries : []).map(entryLine));

    actions.classList.add('exercise__actions');
    // Un enlace, no un botón: lleva a otra página. El id va tras "#" (no llega al servidor del front).
    const trainLink = window.document.createElement('a');
    trainLink.classList.add('btn', 'exercise__btn', 'routine__train');
    if (inProgress) trainLink.classList.add('routine__train--continue');
    trainLink.href = workoutUrl(routine);
    trainLink.textContent = inProgress ? 'Continuar' : 'Entrenar';
    editBtn.type = 'button';
    editBtn.classList.add('btn', 'exercise__btn');
    editBtn.textContent = 'Editar';
    editBtn.addEventListener('click', () => startEditing(routine));
    deleteBtn.type = 'button';
    deleteBtn.classList.add('btn', 'exercise__btn', 'exercise__btn--danger');
    deleteBtn.textContent = 'Borrar';
    deleteBtn.addEventListener('click', () => deleteRoutine(routine, deleteBtn));
    manage.classList.add('routine__manage');
    manage.append(editBtn, deleteBtn);
    actions.append(trainLink);

    body.append(steps, manage);
    details.append(summary, body);
    item.append(details, actions);
    return item;
}

/**
 * "Press de banca — 4 × 8-12 · 22,5 kg", con el enlace al vídeo si lo hay. En un ejercicio unilateral las series
 * son por lado: "Curl a una mano — 4 × 8-12 por lado · 10 kg".
 */
function entryLine(entry) {
    const line = window.document.createElement('li');
    line.classList.add('routine__entry');
    const reps = entry.repsMin === entry.repsMax ? `${entry.repsMin}` : `${entry.repsMin}-${entry.repsMax}`;
    const sides = entry.exercise?.unilateral === true ? ' por lado' : '';
    const weight = typeof entry.weightKg === 'number' ? `${String(entry.weightKg).replace('.', ',')} kg` : 'peso corporal';
    line.textContent = `${entry.exercise?.name ?? '—'} — ${entry.sets} × ${reps}${sides} · ${weight}`;

    // Como en "Mis ejercicios": solo https, en otra pestaña y sin darle acceso a esta.
    const url = entry.exercise?.videoUrl;
    if (typeof url === 'string' && url.startsWith('https://')) {
        const link = window.document.createElement('a');
        link.classList.add('exercise__link');
        link.href = url;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.textContent = 'Ver ejecución';
        line.append(link);
    }
    return line;
}

// ---- Filas de entradas del formulario ----

function newEntry() {
    return { exerciseId: exercises[0]?.id ?? '', sets: '3', repsMin: '8', repsMax: '12', weightKg: '' };
}

function renderEntries() {
    entriesList.replaceChildren(...entries.map(entryRow));
}

function entryRow(entry, index) {
    const row = window.document.createElement('li');
    row.classList.add('entry-row');
    const position = `de la entrada ${index + 1}`;

    const select = window.document.createElement('select');
    for (const exercise of exercises) {
        const option = window.document.createElement('option');
        option.value = exercise.id;
        option.textContent = exercise.name;
        select.append(option);
    }
    select.value = entry.exerciseId;

    // En un ejercicio unilateral las series se escriben por lado; el aviso dice cuántas se harán en total.
    const sides = window.document.createElement('span');
    sides.classList.add('entry-row__sides');
    sides.setAttribute('aria-live', 'polite');
    const showSides = () => {
        const unilateral = exercises.find(e => e.id === entry.exerciseId)?.unilateral === true;
        const sets = wholeNumber(entry.sets);
        const shown = unilateral && sets !== null;
        sides.textContent = shown ? `× 2 lados = ${sets * 2}` : '';
        sides.classList.toggle('hidden', !shown);
    };
    select.addEventListener('change', () => { entry.exerciseId = select.value; showSides(); });
    const setsInput = numberInput(entry, 'sets', 1);
    setsInput.addEventListener('input', showSides);
    const setsField = field('Series', `Series ${position}`, setsInput, 'entry-row__field--number');
    setsField.append(sides);
    showSides();

    row.append(
        field('Ejercicio', `Ejercicio ${position}`, select, 'entry-row__field--exercise'),
        setsField,
        field('Reps mín.', `Repeticiones mínimas ${position}`, numberInput(entry, 'repsMin', 1), 'entry-row__field--number'),
        field('Reps máx.', `Repeticiones máximas ${position}`, numberInput(entry, 'repsMax', 1), 'entry-row__field--number'),
        field('Peso (kg)', `Peso en kilos ${position}, vacío si es peso corporal`, numberInput(entry, 'weightKg', 0.01), 'entry-row__field--number'),
        rowButtons(index),
    );
    return row;
}

function field(text, accessibleName, control, modifier) {
    const label = window.document.createElement('label');
    label.classList.add('entry-row__field', modifier);
    const caption = window.document.createElement('span');
    caption.textContent = text;
    control.setAttribute('aria-label', accessibleName);
    label.append(caption, control);
    return label;
}

function numberInput(entry, key, step) {
    const input = window.document.createElement('input');
    input.type = 'number';
    input.setAttribute('step', String(step));
    input.setAttribute('min', key === 'weightKg' ? '0.01' : '1');
    input.value = entry[key];
    input.addEventListener('input', () => { entry[key] = input.value; });
    return input;
}

function rowButtons(index) {
    const box = window.document.createElement('div');
    box.classList.add('entry-row__buttons');
    const up = smallButton('↑', `Subir la entrada ${index + 1}`, index === 0, () => move(index, -1));
    const down = smallButton('↓', `Bajar la entrada ${index + 1}`, index === entries.length - 1, () => move(index, 1));
    const remove = smallButton('Quitar', `Quitar la entrada ${index + 1}`, entries.length === 1, () => {
        entries.splice(index, 1);
        renderEntries();
    });
    box.append(up, down, remove);
    return box;
}

function smallButton(text, accessibleName, disabled, onClick) {
    const button = window.document.createElement('button');
    button.type = 'button';
    button.classList.add('btn', 'exercise__btn');
    button.textContent = text;
    button.setAttribute('aria-label', accessibleName);
    button.disabled = disabled;
    button.addEventListener('click', onClick);
    return button;
}

function move(index, delta) {
    const target = index + delta;
    if (target < 0 || target >= entries.length) return;
    [entries[index], entries[target]] = [entries[target], entries[index]];
    renderEntries();
}

// ---- Alta y edición ----

/** Abre el formulario vacío, de alta (con una entrada de partida). */
function openNewForm() {
    resetForm();
    showForm();
}

function startEditing(routine) {
    resetForm();
    editingId = routine.id;
    nameInput.value = routine.name;
    entries = (Array.isArray(routine.entries) ? routine.entries : []).map(e => ({
        exerciseId: e.exercise?.id ?? '',
        sets: String(e.sets),
        repsMin: String(e.repsMin),
        repsMax: String(e.repsMax),
        weightKg: typeof e.weightKg === 'number' ? String(e.weightKg) : '',
    }));
    renderEntries();
    formTitle.textContent = 'Editar rutina';
    saveBtn.textContent = 'Guardar cambios';
    showForm();
}

/** Muestra el formulario, lleva la vista hasta él y pone el foco en el nombre. El botón flotante se oculta mientras tanto. */
function showForm() {
    form.classList.remove('hidden');
    newBtn.classList.add('hidden');
    form.scrollIntoView({ behavior: 'smooth' });
    // Sin preventScroll, el foco saltaría de golpe al campo y cortaría el desplazamiento suave.
    nameInput.focus({ preventScroll: true });
}

/** Vacía y oculta el formulario. Sin rutinas se queda abierto: es lo único que se puede hacer en la página. */
function closeForm() {
    resetForm();
    if (loaded && routines.length === 0 && exercises.length > 0) return;
    form.classList.add('hidden');
    newBtn.classList.toggle('hidden', exercises.length === 0);
    newBtn.focus();
}

/** Deja el formulario como alta con una entrada de partida, sin tocar si se ve o no. */
function resetForm() {
    editingId = null;
    form.reset();
    entries = [newEntry()];
    renderEntries();
    formTitle.textContent = 'Nueva rutina';
    saveBtn.textContent = 'Guardar rutina';
    clearFieldError();
}

/**
 * Convierte las entradas del formulario a lo que espera el servidor (números JSON), con las mismas reglas.
 * @returns {{ entries: object[] } | { error: string }}
 */
function readEntries() {
    if (entries.length === 0) return { error: 'Añade al menos un ejercicio.' };
    const out = [];
    for (const [i, e] of entries.entries()) {
        const n = `En la entrada ${i + 1}`;
        if (e.exerciseId === '') return { error: `${n}, elige un ejercicio.` };
        const sets = wholeNumber(e.sets), repsMin = wholeNumber(e.repsMin), repsMax = wholeNumber(e.repsMax);
        if (sets === null || sets < SETS.min || sets > SETS.max) return { error: `${n}, las series van de ${SETS.min} a ${SETS.max}.` };
        if (repsMin === null || repsMax === null || repsMin < REPS.min || repsMax > REPS.max) {
            return { error: `${n}, las repeticiones van de ${REPS.min} a ${REPS.max}.` };
        }
        if (repsMin > repsMax) return { error: `${n}, el mínimo de repeticiones no puede ser mayor que el máximo.` };
        let weightKg = null;
        if (String(e.weightKg).trim() !== '') {
            weightKg = Number(String(e.weightKg).replace(',', '.'));
            const twoDecimals = /^\d+(\.\d{1,2})?$/.test(String(e.weightKg).trim().replace(',', '.'));
            if (!Number.isFinite(weightKg) || !twoDecimals || weightKg <= 0 || weightKg > MAX_KG) {
                return { error: `${n}, el peso tiene que ser mayor que 0 y de ${MAX_KG} kg como mucho, con 2 decimales como máximo (vacío si es peso corporal).` };
            }
        }
        out.push({ exerciseId: e.exerciseId, sets, repsMin, repsMax, weightKg });
    }
    return { entries: out };
}

/** Un entero escrito como "8"; cualquier otra cosa ("8.5", "", "ocho") es null. */
function wholeNumber(text) {
    const t = String(text).trim();
    return /^\d+$/.test(t) ? Number(t) : null;
}

async function onSubmit(event) {
    event.preventDefault();
    clearFieldError();

    if (nameInput.value.trim() === '') return showFieldError(nameInput, 'Escribe un nombre.');
    const read = readEntries();
    if (read.error) return showFieldError(entriesList, read.error);

    const payload = { name: nameInput.value, entries: read.entries };
    const editing = editingId !== null;
    if (editing) payload.id = editingId;
    const path = editing ? '/training/routines/update' : '/training/routines/create';

    saveBtn.disabled = true;
    try {
        const response = await fetchAPI(path, payload, 'POST');
        await handleSaveResponse(response, editing);
    } finally {
        saveBtn.disabled = false;
    }
}

async function handleSaveResponse(response, editing) {
    if (response.status === 200 || response.status === 201) {
        toast(null, 'success', editing ? 'Rutina actualizada.' : 'Rutina creada.');
        // Tras un alta se limpia la búsqueda para que la nueva se vea aunque no coincida con ella; al editar se conserva.
        if (!editing) searchInput.value = '';
        await loadRoutines();
        closeForm();
        return;
    }
    if (response.status === null) {
        toast(null, 'error', 'No se pudo conectar con el servidor. Intenta de nuevo.');
        return;
    }

    const code = response.data?.code;
    const msg = response.data?.msg;
    if (code === 'UNIQUE_EXCEPTION') return showFieldError(nameInput, msg ?? 'Ya tienes una rutina con ese nombre.');
    if (code === 'INVALID_INPUT') {
        // Lo más probable, si el formulario ya validó: otra pestaña borró un ejercicio. Se recargan los ejercicios
        // y se repintan las filas con los selectores al día; lo escrito se queda (loadExercises() no toca las
        // entradas si ya hay alguna).
        showFieldError(entriesList, 'Revisa los ejercicios: alguno ya no existe o un dato no es válido.');
        await loadExercises();
        renderEntries();
        return;
    }
    if (code === 'NOT_FOUND') {
        // La borró otra pestaña mientras se editaba: se vuelve al alta con la lista al día.
        toast(null, 'warning', 'Esa rutina ya no existe.');
        await loadRoutines();
        closeForm();
        return;
    }
    toast(null, 'error', msg ?? 'No se pudo guardar la rutina.');
}

async function deleteRoutine(routine, button) {
    if (!window.confirm(`¿Borrar la rutina "${routine.name}"? Tus ejercicios se quedan.`)) return;

    button.disabled = true;
    const response = await fetchAPI('/training/routines/delete', { id: routine.id }, 'POST');
    button.disabled = false;

    if (response.status === 200) {
        toast(null, 'success', 'Rutina borrada.');
    } else if (response.data?.code === 'NOT_FOUND') {
        toast(null, 'warning', 'Esa rutina ya no existía.');
    } else {
        toast(null, 'error', response.data?.msg ?? 'No se pudo borrar la rutina.');
        return;
    }
    await loadRoutines();
    if (editingId === routine.id) closeForm();
}

/** Un solo aviso a la vez, debajo del campo (o de la lista de entradas) y anunciado a los lectores de pantalla. */
function showFieldError(element, msg) {
    const error = window.document.createElement('span');
    error.classList.add('form__campo--error');
    error.id = 'field-error';
    error.setAttribute('role', 'alert');
    error.textContent = msg;
    element.classList.add('error');
    element.setAttribute('aria-describedby', 'field-error');
    element.after(error);
    if (element === nameInput) nameInput.focus();
}

function clearFieldError() {
    window.document.getElementById('field-error')?.remove();
    for (const element of [nameInput, entriesList]) {
        element.classList.remove('error');
        element.removeAttribute('aria-describedby');
    }
}
