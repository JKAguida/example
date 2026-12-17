// El formulario de una actividad, en un <dialog>. Lo abren "Mis plantillas" y "Mi semana": aquí solo se leen y se
// comprueban los datos; qué se hace con ellos lo decide la página.
import { ACTIVITY_COLORS, endsNextDay } from "./activities.js";

/** Los mismos límites que el servidor, para avisar antes; quien decide es el servidor. */
const MAX_TITLE = 100;
const MAX_NOTES = 500;

const NO_TIME_HELP = 'Sin hora: deja las dos vacías.';

/**
 * Abre el formulario. El navegador lleva el foco dentro, cierra con Escape y, al cerrar, devuelve el foco a donde estaba.
 *
 * @param {object} options
 * @param {string} options.title encabezado del formulario
 * @param {string} options.submitText texto del botón de guardar
 * @param {?object} options.activity la que se edita ({ title, notes, start, end, color }), o null si es nueva
 * @param {(data: object) => void} options.onSave recibe { title, notes, start, end, color } cuando el formulario ya se
 *        ha cerrado; sin hora, start y end son null
 */
export function openActivityForm({ title, submitText, activity, onSave }) {
    const dialog = element('dialog', 'activity-dialog');
    const form = element('form', 'form');
    const heading = element('h2', 'activity-dialog__title', title);
    heading.id = 'activity-dialog-title';
    dialog.setAttribute('aria-labelledby', heading.id);
    form.noValidate = true;

    const titleInput = element('input');
    titleInput.type = 'text';
    titleInput.maxLength = MAX_TITLE;
    titleInput.autocomplete = 'off';
    titleInput.value = activity?.title ?? '';

    const notesInput = element('textarea');
    notesInput.rows = 3;
    notesInput.maxLength = MAX_NOTES;
    notesInput.value = activity?.notes ?? '';

    const times = timeFields(activity);
    const colors = colorFields(activity?.color ?? ACTIVITY_COLORS[0].value);

    const saveBtn = element('button', 'btn form__btn--primary', submitText);
    saveBtn.type = 'submit';
    const cancelBtn = element('button', 'btn activity-dialog__btn', 'Cancelar');
    cancelBtn.type = 'button';
    cancelBtn.addEventListener('click', () => dialog.close());
    const actions = element('div', 'activity-dialog__actions');
    actions.append(saveBtn, cancelBtn);

    form.append(heading, field('Título', titleInput), times.box, colors.box, field('Notas (opcional)', notesInput), actions);
    dialog.append(form);

    form.addEventListener('submit', event => {
        event.preventDefault();
        clearError(dialog);
        if (titleInput.value.trim() === '') return showError(titleInput, 'Escribe un título.');
        const read = times.read();
        if (read.error) return showError(read.input, read.error, times.row);

        const data = {
            title: titleInput.value,
            notes: notesInput.value.trim() === '' ? null : notesInput.value,
            start: read.start,
            end: read.end,
            color: colors.read(),
        };
        // Primero se cierra: así, si la página mueve el foco al guardar, no se lo quita la vuelta al elemento anterior.
        dialog.close();
        onSave(data);
    });
    // También llega aquí al cerrar con Escape. Cada apertura crea su formulario: no queda nada de la anterior.
    dialog.addEventListener('close', () => dialog.remove());

    window.document.body.append(dialog);
    dialog.showModal();
}

/** Inicio y fin, con un botón para vaciarlos y un aviso cuando la actividad termina al día siguiente. */
function timeFields(activity) {
    const box = element('div', 'form__campo');
    const row = element('div', 'activity-dialog__times');
    const help = element('p', 'activity-dialog__help');
    help.setAttribute('aria-live', 'polite');
    const start = timeInput(activity?.start);
    const end = timeInput(activity?.end);

    const showHelp = () => {
        if (start.value === '' && end.value === '') help.textContent = NO_TIME_HELP;
        else if (start.value !== '' && end.value !== '' && endsNextDay(start.value, end.value)) help.textContent = 'Termina al día siguiente.';
        else help.textContent = '';
    };
    start.addEventListener('input', showHelp);
    end.addEventListener('input', showHelp);

    const clearBtn = element('button', 'btn activity-dialog__btn activity-dialog__btn--small', 'Quitar hora');
    clearBtn.type = 'button';
    clearBtn.addEventListener('click', () => {
        start.value = '';
        end.value = '';
        showHelp();
    });

    row.append(timeLabelled('Inicio', start), timeLabelled('Fin', end), clearBtn);
    box.append(row, help);
    showHelp();
    return { box, row, read: () => readTimes(start, end) };
}

/** @returns {{ start: ?string, end: ?string } | { error: string, input: object }} */
function readTimes(start, end) {
    // Una hora a medio escribir ("09:--") también da value '': sin mirar badInput se guardaría "sin hora" en silencio.
    for (const input of [start, end]) {
        if (input.validity?.badInput) return { error: 'Completa la hora, o quítala.', input };
    }
    if (start.value === '' && end.value === '') return { start: null, end: null };
    if (start.value === '') return { error: 'Falta la hora de inicio.', input: start };
    if (end.value === '') return { error: 'Falta la hora de fin.', input: end };
    if (start.value === end.value) return { error: 'El inicio y el fin no pueden ser la misma hora.', input: end };
    return { start: start.value, end: end.value };
}

function timeInput(value) {
    const input = element('input');
    input.type = 'time';
    input.value = value ?? '';
    return input;
}

function timeLabelled(text, input) {
    const label = element('label');
    label.append(element('span', '', text), input);
    return label;
}

/** Un botón de radio por color, con su nombre al lado: la muestra de color sola no diría nada a quien no la distingue. */
function colorFields(selected) {
    const box = element('fieldset', 'activity-dialog__colors');
    const palette = element('div', 'activity-dialog__palette');
    const radios = ACTIVITY_COLORS.map(({ value, name }) => {
        const radio = element('input');
        radio.type = 'radio';
        radio.name = 'activity-color';
        radio.value = value;
        radio.checked = value === selected;
        const option = element('label', 'color-option');
        option.append(radio, element('span', `color-option__swatch activity--${value}`), element('span', '', name));
        palette.append(option);
        return radio;
    });
    box.append(element('legend', '', 'Color'), palette);
    return { box, read: () => (radios.find(r => r.checked) ?? radios[0]).value };
}

function field(text, control) {
    const label = element('label', 'form__campo');
    label.append(element('span', 'form__campo--label', text), control);
    return label;
}

/** Un solo aviso a la vez, debajo del campo (o de `below`), y el foco en el campo que hay que corregir. */
function showError(input, msg, below = input) {
    const error = element('span', 'form__campo--error', msg);
    error.id = 'activity-error';
    error.setAttribute('role', 'alert');
    input.setAttribute('aria-describedby', error.id);
    input.setAttribute('aria-invalid', 'true');
    below.after(error);
    input.focus();
}

function clearError(dialog) {
    window.document.getElementById('activity-error')?.remove();
    for (const input of dialog.querySelectorAll('[aria-invalid]')) {
        input.removeAttribute('aria-invalid');
        input.removeAttribute('aria-describedby');
    }
}

function element(tag, classes = '', text = null) {
    const created = window.document.createElement(tag);
    if (classes !== '') created.classList.add(...classes.split(' '));
    if (text !== null) created.textContent = text;
    return created;
}
