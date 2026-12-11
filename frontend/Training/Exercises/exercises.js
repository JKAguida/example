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
const list = window.document.getElementById('exercise-list');
const emptyMsg = window.document.getElementById('empty-msg');

/** El id del ejercicio que se está editando, o null si el formulario es de alta. */
let editingId = null;

form.addEventListener('submit', onSubmit);
cancelBtn.addEventListener('click', resetForm);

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
    const exercises = Array.isArray(response.data?.data?.exercises) ? response.data.data.exercises : [];
    renderList(exercises);
}

function renderList(exercises) {
    list.replaceChildren(...exercises.map(exerciseCard));
    emptyMsg.classList.toggle('hidden', exercises.length > 0);
}

function exerciseCard(exercise) {
    const item = window.document.createElement('li');
    const title = window.document.createElement('h2');
    const actions = window.document.createElement('div');
    const editBtn = window.document.createElement('button');
    const deleteBtn = window.document.createElement('button');

    item.classList.add('exercise');
    title.classList.add('exercise__name');
    title.textContent = exercise.name;
    item.append(title);

    if (exercise.unilateral === true) {
        const tag = window.document.createElement('span');
        tag.classList.add('exercise__tag');
        tag.textContent = 'Unilateral';
        item.append(tag);
    }

    if (typeof exercise.notes === 'string' && exercise.notes !== '') {
        const notes = window.document.createElement('p');
        notes.classList.add('exercise__notes');
        notes.textContent = exercise.notes;
        item.append(notes);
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
        item.append(link);
    }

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

function startEditing(exercise) {
    editingId = exercise.id;
    nameInput.value = exercise.name;
    notesInput.value = exercise.notes ?? '';
    videoUrlInput.value = exercise.videoUrl ?? '';
    unilateralInput.checked = exercise.unilateral === true;
    formTitle.textContent = 'Editar ejercicio';
    saveBtn.textContent = 'Guardar cambios';
    cancelBtn.classList.remove('hidden');
    clearFieldError();
    form.scrollIntoView({ behavior: 'smooth' });
    nameInput.focus();
}

function resetForm() {
    editingId = null;
    form.reset();
    formTitle.textContent = 'Nuevo ejercicio';
    saveBtn.textContent = 'Guardar ejercicio';
    cancelBtn.classList.add('hidden');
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
        resetForm();
        await loadExercises();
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
        resetForm();
        await loadExercises();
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
    if (editingId === exercise.id) resetForm();
    await loadExercises();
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
