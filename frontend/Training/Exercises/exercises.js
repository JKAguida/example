import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { fetchAPI, me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";

const form = window.document.getElementById('exercise-form');
const formTitle = window.document.getElementById('form-title');
const nameInput = window.document.getElementById('name');
const notesInput = window.document.getElementById('notes');
const videoUrlInput = window.document.getElementById('videoUrl');
const unilateralInput = window.document.getElementById('unilateral');
const saveBtn = window.document.getElementById('save-btn');
const cancelBtn = window.document.getElementById('cancel-btn');
const newBtn = window.document.getElementById('new-btn');
const searchBox = window.document.getElementById('search-box');
const searchInput = window.document.getElementById('search');
const searchCount = window.document.getElementById('search-count');
const list = window.document.getElementById('exercise-list');
const emptyMsg = window.document.getElementById('empty-msg');
const noMatchMsg = window.document.getElementById('no-match-msg');

/** El id del ejercicio que se está editando, o null si el formulario es de alta. */
let editingId = null;
/** La última lista que mandó el servidor (ya ordenada por nombre); el buscador filtra sobre ella sin pedir nada. */
let exercises = [];
/** Si ya llegó una lista del servidor: con la carga fallida, `exercises` vacío no significa "no tienes ejercicios". */
let loaded = false;

form.addEventListener('submit', onSubmit);
cancelBtn.addEventListener('click', closeForm);
newBtn.addEventListener('click', openNewForm);
searchInput.addEventListener('input', renderList);

init();

async function init() {
    const session = await me();
    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo comprobar tu sesión. Intenta de nuevo más tarde.');
        return;
    }
    if (session.state === 'ok') await loadExercises();
}

async function loadExercises() {
    const response = await fetchAPI('/training/exercises', null, 'GET');
    if (response.status !== 200) {
        toast(null, 'error', 'No se pudieron cargar tus ejercicios. Intenta de nuevo más tarde.');
        return;
    }
    exercises = Array.isArray(response.data?.data?.exercises) ? response.data.data.exercises : [];
    loaded = true;
    // Sin ejercicios no hay nada que buscar: el formulario de alta sale abierto y sin "Cancelar".
    if (exercises.length === 0 && form.classList.contains('hidden')) openNewForm();
    cancelBtn.classList.toggle('hidden', exercises.length === 0);
    renderList();
}

/** Pinta los ejercicios cuyo nombre contiene lo buscado, sin distinguir mayúsculas ni acentos. */
function renderList() {
    const query = searchInput.value.trim();
    const wanted = comparable(query);
    const shown = wanted === '' ? exercises : exercises.filter(e => comparable(String(e.name ?? '')).includes(wanted));

    list.replaceChildren(...shown.map(exerciseCard));
    emptyMsg.classList.toggle('hidden', exercises.length > 0);
    searchBox.classList.toggle('hidden', exercises.length === 0);
    searchCount.textContent = wanted === ''
        ? (exercises.length === 1 ? '1 ejercicio' : `${exercises.length} ejercicios`)
        : `${shown.length} de ${exercises.length}`;
    noMatchMsg.textContent = `Ningún ejercicio coincide con «${query}».`;
    noMatchMsg.classList.toggle('hidden', exercises.length === 0 || shown.length > 0);
}

/** "Curl de BÍCEPS" → "curl de biceps": quita los acentos (NFD separa la letra de su tilde) y pasa a minúsculas. */
function comparable(text) {
    return text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLocaleLowerCase('es');
}

/**
 * Una fila por ejercicio: un <details> cuyo resumen es el nombre (y la etiqueta "Unilateral") y que al desplegarse
 * enseña las notas y el enlace. Los botones van fuera del <summary>: dentro, los lectores de pantalla no los anuncian bien.
 */
function exerciseCard(exercise) {
    const item = window.document.createElement('li');
    const details = window.document.createElement('details');
    const summary = window.document.createElement('summary');
    const name = window.document.createElement('span');
    const body = window.document.createElement('div');
    const actions = window.document.createElement('div');
    const editBtn = window.document.createElement('button');
    const deleteBtn = window.document.createElement('button');

    item.classList.add('exercise');
    details.classList.add('exercise__details');
    summary.classList.add('exercise__summary');
    name.classList.add('exercise__name');
    name.textContent = exercise.name;
    summary.append(name);

    if (exercise.unilateral === true) {
        const tag = window.document.createElement('span');
        tag.classList.add('exercise__tag');
        tag.textContent = 'Unilateral';
        summary.append(tag);
    }

    body.classList.add('exercise__body');
    if (typeof exercise.notes === 'string' && exercise.notes !== '') {
        const notes = window.document.createElement('p');
        notes.classList.add('exercise__notes');
        notes.textContent = exercise.notes;
        body.append(notes);
    }

    // El servidor solo guarda enlaces https, pero el href se vuelve a comprobar aquí: un "javascript:" en un
    // enlace ejecutaría código al pulsarlo. Se abre en otra pestaña sin darle acceso a esta (noopener).
    if (typeof exercise.videoUrl === 'string' && exercise.videoUrl.startsWith('https://')) {
        const link = window.document.createElement('a');
        link.classList.add('exercise__link');
        link.href = exercise.videoUrl;
        link.target = '_blank';
        link.rel = 'noopener noreferrer';
        link.textContent = 'Ver ejecución';
        body.append(link);
    }
    if (body.children.length === 0) {
        const none = window.document.createElement('p');
        none.classList.add('exercise__none');
        none.textContent = 'Sin notas ni enlace.';
        body.append(none);
    }
    details.append(summary, body);
    item.append(details);

    actions.classList.add('exercise__actions');
    editBtn.type = 'button';
    editBtn.classList.add('btn', 'exercise__btn');
    editBtn.textContent = 'Editar';
    editBtn.addEventListener('click', () => startEditing(exercise));
    deleteBtn.type = 'button';
    deleteBtn.classList.add('btn', 'exercise__btn', 'exercise__btn--danger');
    deleteBtn.textContent = 'Borrar';
    deleteBtn.addEventListener('click', () => deleteExercise(exercise, deleteBtn));
    actions.append(editBtn, deleteBtn);
    item.append(actions);

    return item;
}

/** Abre el formulario vacío, de alta. */
function openNewForm() {
    resetForm();
    showForm();
}

function startEditing(exercise) {
    resetForm();
    editingId = exercise.id;
    nameInput.value = exercise.name;
    notesInput.value = exercise.notes ?? '';
    videoUrlInput.value = exercise.videoUrl ?? '';
    unilateralInput.checked = exercise.unilateral === true;
    formTitle.textContent = 'Editar ejercicio';
    saveBtn.textContent = 'Guardar cambios';
    showForm();
}

/** Muestra el formulario, lleva la vista hasta él y pone el foco en el nombre. El botón flotante se oculta mientras tanto. */
function showForm() {
    form.classList.remove('hidden');
    newBtn.classList.add('hidden');
    form.scrollIntoView({ behavior: 'smooth' });
    nameInput.focus();
}

/** Vacía y oculta el formulario. Sin ejercicios se queda abierto: es lo único que se puede hacer en la página. */
function closeForm() {
    resetForm();
    if (loaded && exercises.length === 0) return;
    form.classList.add('hidden');
    newBtn.classList.remove('hidden');
    newBtn.focus();
}

/** Deja el formulario como alta vacía, sin tocar si se ve o no. */
function resetForm() {
    editingId = null;
    form.reset();
    formTitle.textContent = 'Nuevo ejercicio';
    saveBtn.textContent = 'Guardar ejercicio';
    clearFieldError();
}

async function onSubmit(event) {
    event.preventDefault();
    clearFieldError();

    const payload = {
        name: nameInput.value,
        notes: notesInput.value,
        videoUrl: videoUrlInput.value,
        unilateral: unilateralInput.checked,
    };
    // Las mismas reglas que el servidor, para avisar antes; quien decide es el servidor.
    if (payload.name.trim() === '') return showFieldError(nameInput, 'Escribe un nombre.');
    if (payload.videoUrl.trim() !== '' && !payload.videoUrl.trim().startsWith('https://')) {
        return showFieldError(videoUrlInput, 'El enlace tiene que empezar por https://');
    }

    const editing = editingId !== null;
    const path = editing ? '/training/exercises/update' : '/training/exercises/create';
    if (editing) payload.id = editingId;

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
        toast(null, 'success', editing ? 'Ejercicio actualizado.' : 'Ejercicio creado.');
        // Tras un alta se limpia la búsqueda para que el nuevo se vea aunque no coincida con ella; al editar se conserva.
        if (!editing) searchInput.value = '';
        await loadExercises();
        closeForm();
        return;
    }
    if (response.status === null) {
        toast(null, 'error', 'No se pudo conectar con el servidor. Intenta de nuevo.');
        return;
    }

    const code = response.data?.code;
    const msg = response.data?.msg;
    if (code === 'UNIQUE_EXCEPTION') return showFieldError(nameInput, msg ?? 'Ya tienes un ejercicio con ese nombre.');
    if (code === 'INCOMPLETE_PAYLOAD') return showFieldError(nameInput, 'Escribe un nombre.');
    if (code === 'NOT_FOUND') {
        // Lo borró otra pestaña mientras se editaba: se vuelve al alta con la lista al día.
        toast(null, 'warning', 'Ese ejercicio ya no existe.');
        await loadExercises();
        closeForm();
        return;
    }
    toast(null, 'error', msg ?? 'No se pudo guardar el ejercicio.');
}

async function deleteExercise(exercise, button) {
    if (!window.confirm(`¿Borrar el ejercicio "${exercise.name}"?`)) return;

    button.disabled = true;
    const response = await fetchAPI('/training/exercises/delete', { id: exercise.id }, 'POST');
    button.disabled = false;

    if (response.status === 200) {
        toast(null, 'success', 'Ejercicio borrado.');
    } else if (response.data?.code === 'NOT_FOUND') {
        toast(null, 'warning', 'Ese ejercicio ya no existía.');
    } else if (response.data?.code === 'EXERCISE_IN_USE') {
        // El servidor manda los nombres de las rutinas que lo usan (vacío si lo detectó la base sin nombrarlas).
        const names = Array.isArray(response.data?.data?.routines) ? response.data.data.routines.filter(n => typeof n === 'string') : [];
        toast(null, 'warning', names.length > 0
            ? `No se puede borrar: está en tus rutinas ${names.map(n => `"${n}"`).join(', ')}. Quítalo de ellas primero.`
            : 'No se puede borrar: está en alguna de tus rutinas. Quítalo de ellas primero.');
        return;
    } else {
        toast(null, 'error', response.data?.msg ?? 'No se pudo borrar el ejercicio.');
        return;
    }
    await loadExercises();
    if (editingId === exercise.id) closeForm();
}

/** Un solo aviso de campo a la vez, debajo del campo y anunciado a los lectores de pantalla. */
function showFieldError(input, msg) {
    const error = window.document.createElement('span');
    error.classList.add('form__campo--error');
    error.id = 'field-error';
    error.setAttribute('role', 'alert');
    error.textContent = msg;
    input.classList.add('error');
    input.setAttribute('aria-describedby', 'field-error');
    input.after(error);
    input.focus();
}

function clearFieldError() {
    window.document.getElementById('field-error')?.remove();
    for (const input of [nameInput, notesInput, videoUrlInput]) {
        input.classList.remove('error');
        input.removeAttribute('aria-describedby');
    }
}
