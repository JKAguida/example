// Lo que saben de una actividad todas las páginas de Planning: su paleta, su orden y cómo se lee su horario.

/** Los colores que admite el servidor (ActivityColor), con su nombre. El aspecto está en activities.css. */
export const ACTIVITY_COLORS = [
    { value: 'gray', name: 'Gris' },
    { value: 'red', name: 'Rojo' },
    { value: 'orange', name: 'Naranja' },
    { value: 'yellow', name: 'Amarillo' },
    { value: 'green', name: 'Verde' },
    { value: 'teal', name: 'Turquesa' },
    { value: 'blue', name: 'Azul' },
    { value: 'purple', name: 'Morado' },
];

const MIDNIGHT = '00:00';

/** Un fin menor que el inicio es del día siguiente. "00:00" no: es la medianoche con la que acaba ese día. */
export function endsNextDay(start, end) {
    return end !== MIDNIGHT && end < start;
}

/** "09:00–14:00", "23:00–07:00 (día siguiente)" o "Sin hora". */
export function timeLabel({ start, end }) {
    if (!start || !end) return 'Sin hora';
    return `${start}–${end}${endsNextDay(start, end) ? ' (día siguiente)' : ''}`;
}

/** El mismo orden que da el servidor: primero las que no tienen hora; después, por inicio y título. */
export function compareActivities(a, b) {
    return compare(a.start ?? '', b.start ?? '') || compare(a.title.toLowerCase(), b.title.toLowerCase());
}

function compare(a, b) {
    return a < b ? -1 : a > b ? 1 : 0;
}

/** Una actividad para leer: horario, título y notas sobre su color. Los textos van con textContent. */
export function activityBlock(activity) {
    const block = window.document.createElement('div');
    block.classList.add('activity');
    // Solo un color de la paleta llega a ser una clase; con otro se queda el aspecto base.
    if (ACTIVITY_COLORS.some(c => c.value === activity.color)) block.classList.add(`activity--${activity.color}`);
    block.append(line('activity__time', timeLabel(activity)), line('activity__title', activity.title));
    if (activity.notes) block.append(line('activity__notes', activity.notes));
    return block;
}

function line(className, text) {
    const element = window.document.createElement('span');
    element.classList.add(className);
    element.textContent = text;
    return element;
}
