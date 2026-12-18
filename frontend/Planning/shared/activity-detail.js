// El detalle de una actividad, en un <dialog>: todo lo que en la tarjeta puede quedar cortado o tapado, y los mismos
// cambios que la tarjeta (editar, marcar y borrar). Qué hace cada cambio lo decide la página.
import { ACTIVITY_COLORS, timeLabel } from "./activities.js";

/** Desde aquí el detalle es un diálogo centrado (activities.css): tocar fuera ya no lo cierra. */
const DESKTOP = '(min-width: 768px)';

/**
 * Abre el detalle con el foco en su primer botón. Escape o "Cerrar" lo cierran, y en el móvil también tocar fuera.
 *
 * Cada callback recibe la actividad tal como el detalle la muestra en ese momento (tras marcarla, ya con su estado nuevo).
 * La fecha y la parte no le hacen falta: el horario lo dice la actividad, "Viene del día anterior" llega en los avisos, y
 * la fecha a la que se mandan los cambios la ponen los callbacks de la página.
 *
 * @param {object} options
 * @param {object} options.activity { id, title, notes, start, end, color, done, templateId }
 * @param {string[]} options.notices los avisos de la tarjeta: "Viene del día anterior", "Se cruza con …"
 * @param {?string} options.templateName el nombre de su plantilla, o null si es suelta o la plantilla ya no existe
 * @param {(activity: object) => void} options.onEdit
 * @param {(activity: object) => Promise<?object>} options.onToggle devuelve la actividad con su estado nuevo, o null si no cambió
 * @param {(activity: object) => void} options.onDelete
 * @param {() => void} options.onClose al cerrarse, por la razón que sea: la página devuelve el foco a la tarjeta
 * @returns {{ close: () => void }}
 */
export function openActivityDetail({ activity, notices, templateName, onEdit, onToggle, onDelete, onClose }) {
    let current = activity;
    const dialog = element('dialog', 'activity-detail');
    const heading = element('h2', 'activity-detail__title', activity.title);
    heading.id = 'activity-detail-title';
    dialog.setAttribute('aria-labelledby', heading.id);

    // El título va sobre el color de la actividad, como en la tarjeta
    const head = element('div', 'activity activity-detail__head');
    if (ACTIVITY_COLORS.some(c => c.value === activity.color)) head.classList.add(`activity--${activity.color}`);
    head.append(heading);

    const state = element('dd', '', stateText(current));
    // Al marcar desde aquí, el cambio se anuncia sin mover el foco
    state.setAttribute('aria-live', 'polite');

    const facts = element('dl', 'activity-detail__facts');
    facts.append(
        ...fact('Horario', element('dd', '', timeLabel(activity))),
        ...fact('Estado', state),
        ...fact('Plantilla', element('dd', '', templateName ?? 'Ninguna: es suelta')),
        ...fact('Color', colorValue(activity.color)),
    );
    if (activity.notes) facts.append(...fact('Notas', element('dd', 'activity__notes', activity.notes)));

    const body = element('div', 'activity-detail__body');
    body.append(facts);
    if (notices.length > 0) {
        const list = element('ul', 'activity-detail__notices');
        list.setAttribute('aria-label', 'Avisos');
        list.append(...notices.map(notice => element('li', '', notice)));
        body.append(list);
    }

    const editBtn = button('Editar', 'btn btn--accent', () => onEdit(current));
    // Mientras espera al servidor no se desactiva (disabled): el botón perdería el foco y quien va con el teclado se
    // quedaría fuera. Se marca como ocupado y se ignoran las pulsaciones.
    const toggleBtn = button(toggleText(current), 'btn activity-detail__btn', async () => {
        if (toggleBtn.getAttribute('aria-disabled') === 'true') return;
        toggleBtn.setAttribute('aria-disabled', 'true');
        const updated = await onToggle(current);
        toggleBtn.removeAttribute('aria-disabled');
        if (updated === null) return;
        current = updated;
        state.textContent = stateText(current);
        toggleBtn.textContent = toggleText(current);
    });
    const deleteBtn = button('Borrar', 'btn activity-detail__btn activity-detail__btn--danger', () => onDelete(current));
    // Un icono en la esquina de arriba; con el teclado va el último, tras las acciones, y se llama "Cerrar"
    const closeBtn = button('', 'activity-detail__close', () => dialog.close());
    closeBtn.setAttribute('aria-label', 'Cerrar');
    closeBtn.title = 'Cerrar';
    closeBtn.append(closeIcon());
    const actions = element('div', 'activity-detail__actions');
    actions.append(editBtn, toggleBtn, deleteBtn);

    body.append(actions);
    dialog.append(head, body, closeBtn);

    // En el móvil, tocar fuera de la hoja (el velo) la cierra, como Escape. El toque en el velo le llega al propio <dialog>:
    // se mira que caiga fuera de su caja, porque dentro también hay huecos que son el <dialog> (sus márgenes).
    dialog.addEventListener('click', event => {
        if (event.target !== dialog || window.matchMedia?.(DESKTOP).matches) return;
        const box = dialog.getBoundingClientRect();
        const outside = event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom;
        if (outside) dialog.close();
    });

    // También llega aquí con Escape. Cada apertura crea su detalle: no queda nada del anterior.
    dialog.addEventListener('close', () => {
        dialog.remove();
        onClose();
    });

    window.document.body.append(dialog);
    dialog.showModal();
    editBtn.focus();
    return { close: () => { if (dialog.open) dialog.close(); } };
}

function stateText(activity) {
    return activity.done ? 'Hecha' : 'Pendiente';
}

function toggleText(activity) {
    return activity.done ? 'Marcar como pendiente' : 'Marcar como hecha';
}

/** El color por su nombre, con la muestra al lado: la muestra sola no diría nada a quien no la distingue. */
function colorValue(color) {
    const known = ACTIVITY_COLORS.find(c => c.value === color);
    const value = element('dd', 'activity-detail__color');
    value.append(element('span', `color-option__swatch${known ? ` activity--${known.value}` : ''}`), element('span', '', known?.name ?? 'Gris'));
    value.children[0].setAttribute('aria-hidden', 'true');
    return value;
}

/** Una X dibujada con dos trazos; la pinta activities.css con el color del texto. */
function closeIcon() {
    const SVG = 'http://www.w3.org/2000/svg';
    const svg = window.document.createElementNS(SVG, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('focusable', 'false');
    svg.classList.add('activity-detail__close-icon');
    const path = window.document.createElementNS(SVG, 'path');
    path.setAttribute('d', 'M6 6l12 12M18 6L6 18');
    svg.append(path);
    return svg;
}

function fact(label, value) {
    return [element('dt', '', label), value];
}

function button(text, classes, onClick) {
    const created = element('button', classes, text);
    created.type = 'button';
    created.addEventListener('click', onClick);
    return created;
}

function element(tag, classes = '', text = null) {
    const created = window.document.createElement(tag);
    if (classes !== '') created.classList.add(...classes.split(' '));
    if (text !== null) created.textContent = text;
    return created;
}
