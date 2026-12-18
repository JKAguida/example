// Dónde va cada actividad en la cuadrícula de un día: a qué altura, en qué columna y con cuáles se cruza.
// Sin DOM ni CSS: devuelve minutos y columnas, y la página los convierte en posiciones. Así se prueba en Node.

import { compareActivities, endsNextDay } from './activities.js';

const DAY_MINUTES = 24 * 60;

/**
 * El alto mínimo de un bloque, en minutos: 4.4rem en una escala de 6.4rem por hora (los dos valores están en week.css).
 * Una actividad más corta se pinta así de alta, y ocupa en pantalla más de lo que dura.
 */
export const MIN_BLOCK_MINUTES = 4.4 / 6.4 * 60;

/** "09:30" → 570. */
export function minutesOf(time) {
    const [hours, minutes] = time.split(':').map(Number);
    return hours * 60 + minutes;
}

/**
 * Los bloques de un día, de 0 a 1440 minutos, y aparte las actividades sin hora.
 *
 * Cada bloque es un trozo de una actividad dentro de ese día:
 * - `whole`: empieza y acaba ese día. Un fin "00:00" es la medianoche con la que acaba el día.
 * - `first`: empieza ese día y sigue en el siguiente (23:00-07:00): va hasta las 24:00.
 * - `continuation`: viene del día anterior y llega hasta su fin. Por eso hacen falta las del día anterior.
 *
 * Dos bloques se cruzan si comparten algún minuto: 09:00-10:00 y 10:00-11:00 no se cruzan. Cada uno sabe con cuáles
 * se cruza *en ese día*, para escribir el aviso a su lado.
 *
 * Se colocan de dos formas, y week.css elige una según el ancho:
 * - En el ordenador, columnas lado a lado (`column` de `columns`). Cuentan como cruce también las que solo se tocan por
 *   el alto mínimo (10:00-10:10 y 10:10-10:30): así no se tapan, aunque no lleven aviso.
 * - En el móvil, cascada: `cascade` es la columna contando solo los cruces de verdad, y cada una se desplaza a la derecha
 *   según ella. Las que solo se tocan por el alto mínimo no van en cascada: la de después baja hasta donde acaba la otra
 *   en pantalla (`pushedTop`), aunque su borde ya no coincida con su hora.
 *
 * `stack` es el orden de apilado en todo el día, de 1 en adelante: queda encima la que empieza más tarde y, a igual
 * inicio, la más corta. Sirve cuando los bloques se montan: la cascada del móvil, y una actividad corta que con su alto
 * mínimo tapa el principio de la siguiente aunque no se crucen. Por eso cuenta en todo el día y no en cada grupo.
 *
 * @param {Array<object>} activities las del día, como las da la API
 * @param {Array<object>} previousDay las del día anterior; de ellas solo cuentan las que pasan de medianoche
 * @returns {{ untimed: object[], blocks: Array<{ activity, part, top, bottom, pushedTop, column, columns, cascade, stack, overlaps: Array<{ activity, part }> }> }}
 */
export function layoutDay(activities, previousDay = []) {
    const untimed = activities.filter(a => !hasTime(a)).sort(compareActivities);
    const blocks = [
        ...previousDay.filter(a => hasTime(a) && endsNextDay(a.start, a.end))
            .map(activity => block(activity, 'continuation', 0, minutesOf(activity.end))),
        ...activities.filter(hasTime).map(activity => endsNextDay(activity.start, activity.end)
            ? block(activity, 'first', minutesOf(activity.start), DAY_MINUTES)
            : block(activity, 'whole', minutesOf(activity.start), endOf(activity))),
    ].sort(byPosition);

    placeInColumns(blocks, shownBottom, 'column', 'columns');
    placeInColumns(blocks, one => one.bottom, 'cascade');
    pushDown(blocks);
    blocks.forEach((one, index) => { one.stack = index + 1; });
    for (const one of blocks) {
        one.overlaps = blocks
            .filter(other => other !== one && cross(one, other))
            .map(other => ({ activity: other.activity, part: other.part }));
    }
    return { untimed, blocks };
}

/**
 * Los siete días de una semana tal como la da GET /planning/week. El domingo recibe `carriedOver`, lo que sigue del
 * sábado anterior; cada uno de los otros, las actividades del día de antes.
 */
export function layoutWeek(week) {
    return week.days.map((day, index) => ({
        date: day.date,
        ...layoutDay(day.activities, index === 0 ? week.carriedOver : week.days[index - 1].activities),
    }));
}

function hasTime(activity) {
    return Boolean(activity.start && activity.end);
}

/** "00:00" como fin es la medianoche del final del día, no la del principio. */
function endOf(activity) {
    return activity.end === '00:00' ? DAY_MINUTES : minutesOf(activity.end);
}

function block(activity, part, top, bottom) {
    return { activity, part, top, bottom, pushedTop: top, column: 0, columns: 1, cascade: 0, stack: 1, overlaps: [] };
}

/** Comparten algún minuto de verdad, por su hora. */
function cross(a, b) {
    return a.top < b.bottom && b.top < a.bottom;
}

/** Hasta dónde llega en pantalla, en su sitio: lo que dura, o el alto mínimo si dura menos. */
function shownBottom(one) {
    return Math.max(one.bottom, one.top + MIN_BLOCK_MINUTES);
}

/**
 * Para la cascada del móvil: cada bloque baja hasta donde acaban en pantalla los anteriores con los que no se cruza.
 * En la cascada todos llegan al borde derecho, así que dos que se tocan siempre se montan. El que baja mide desde ahí
 * hasta su fin, y como mínimo el alto mínimo: por eso puede empujar a su vez al siguiente.
 */
function pushDown(blocks) {
    blocks.forEach((one, index) => {
        one.pushedTop = blocks.slice(0, index)
            .filter(earlier => !cross(earlier, one))
            .reduce((top, earlier) => Math.max(top, earlier.bottom, earlier.pushedTop + MIN_BLOCK_MINUTES), one.top);
    });
}

/** Por inicio; a igual inicio, la más larga primero, para que ocupe la columna de la izquierda. Después, como la API. */
function byPosition(a, b) {
    return a.top - b.top || b.bottom - a.bottom || compareActivities(a.activity, b.activity) || compareIds(a.activity, b.activity);
}

function compareIds(a, b) {
    return a.id < b.id ? -1 : a.id > b.id ? 1 : 0;
}

/**
 * Agrupa los bloques que se encadenan montándose (hasta `bottomOf` de cada uno) y, dentro de cada grupo, da a cada uno
 * la primera columna libre, en el campo `columnKey`. Si hay `columnsKey`, todos los del grupo guardan ahí cuántas
 * columnas tiene, para que tengan el mismo ancho y no se monten.
 */
function placeInColumns(blocks, bottomOf, columnKey, columnsKey = null) {
    let group = [];
    let columnEnds = [];
    let groupBottom = -1;
    const closeGroup = () => {
        if (columnsKey) for (const member of group) member[columnsKey] = columnEnds.length;
        group = []; columnEnds = []; groupBottom = -1;
    };
    for (const one of blocks) {
        if (one.top >= groupBottom) closeGroup();
        let column = columnEnds.findIndex(end => end <= one.top);
        if (column === -1) column = columnEnds.length;
        columnEnds[column] = bottomOf(one);
        one[columnKey] = column;
        group.push(one);
        groupBottom = Math.max(groupBottom, bottomOf(one));
    }
    closeGroup();
}
