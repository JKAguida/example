// Dónde va cada actividad en la cuadrícula de un día: a qué altura, en qué columna y con cuáles se cruza.
// Sin DOM ni CSS: devuelve minutos y columnas, y la página los convierte en posiciones. Así se prueba en Node.

import { compareActivities, endsNextDay } from './activities.js';

const DAY_MINUTES = 24 * 60;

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
 * Dos bloques se cruzan si comparten algún minuto: 09:00-10:00 y 10:00-11:00 no se cruzan. Los que se cruzan
 * se reparten columnas, y cada uno sabe con cuáles choca *en ese día*, para escribir el aviso a su lado.
 *
 * `stack` es el orden de apilado dentro de su grupo de cruces, de 1 en adelante: queda encima la que empieza más tarde
 * y, a igual inicio, la más corta. Sirve cuando los bloques se montan (la cascada del móvil); un bloque que no se cruza
 * con ninguno tiene 1.
 *
 * @param {Array<object>} activities las del día, como las da la API
 * @param {Array<object>} previousDay las del día anterior; de ellas solo cuentan las que pasan de medianoche
 * @returns {{ untimed: object[], blocks: Array<{ activity, part, top, bottom, column, columns, stack, overlaps: Array<{ activity, part }> }> }}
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

    placeInColumns(blocks);
    for (const one of blocks) {
        one.overlaps = blocks
            .filter(other => other !== one && other.top < one.bottom && one.top < other.bottom)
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
    return { activity, part, top, bottom, column: 0, columns: 1, stack: 1, overlaps: [] };
}

/** Por inicio; a igual inicio, la más larga primero, para que ocupe la columna de la izquierda. Después, como la API. */
function byPosition(a, b) {
    return a.top - b.top || b.bottom - a.bottom || compareActivities(a.activity, b.activity) || compareIds(a.activity, b.activity);
}

function compareIds(a, b) {
    return a.id < b.id ? -1 : a.id > b.id ? 1 : 0;
}

/**
 * Agrupa los bloques que se encadenan cruzándose y, dentro de cada grupo, da a cada uno la primera columna libre.
 * Todos los del grupo comparten el número de columnas, para que tengan el mismo ancho y no se monten.
 * El apilado sigue el orden de `byPosition`: cada bloque del grupo queda encima de los anteriores.
 */
function placeInColumns(blocks) {
    let group = [];
    let columnEnds = [];
    let groupBottom = -1;
    const closeGroup = () => {
        for (const member of group) member.columns = columnEnds.length;
        group = []; columnEnds = []; groupBottom = -1;
    };
    for (const one of blocks) {
        if (one.top >= groupBottom) closeGroup();
        let column = columnEnds.findIndex(end => end <= one.top);
        if (column === -1) column = columnEnds.length;
        columnEnds[column] = one.bottom;
        one.column = column;
        one.stack = group.length + 1;
        group.push(one);
        groupBottom = Math.max(groupBottom, one.bottom);
    }
    closeGroup();
}
