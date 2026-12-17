// Lo que "Mi semana" calcula sobre la semana que da la API, sin DOM: qué se pinta en el día elegido, cómo se cambia un
// día tras una respuesta, a qué hora cae un clic y qué avisos lleva un bloque. Así se prueba en Node.

import { endsNextDay } from '../shared/activities.js';
import { layoutDay } from '../shared/day-layout.js';
import { addDays } from './week-dates.js';

const DAY_MINUTES = 24 * 60;
const SLOT_MINUTES = 30;
/** Un clic en un hueco propone una hora de duración. */
const NEW_ACTIVITY_MINUTES = 60;

export const CONTINUATION_NOTICE = 'Viene del día anterior';

/** El día de esa fecha dentro de la semana cargada, o null si es de otra semana. */
export function dayIn(week, date) {
    return week?.days.find(day => day.date === date) ?? null;
}

/** Lo que se pinta en ese día: sus bloques, con lo que sigue del día anterior, y aparte las que no tienen hora. */
export function layoutOfDay(week, date) {
    const day = dayIn(week, date);
    if (day === null) return { untimed: [], blocks: [] };
    // El domingo, lo que sigue del sábado anterior viene aparte, en carriedOver.
    const previous = date === week.start ? week.carriedOver : dayIn(week, addDays(date, -1)).activities;
    return layoutDay(day.activities, previous);
}

/**
 * La semana con el día que devolvió el servidor tras un cambio. Si es el sábado anterior (se cambió la parte que
 * sigue el domingo), lo que cambia es carriedOver. Un día de otra semana no cambia nada.
 */
export function withDay(week, day) {
    if (day.date === addDays(week.start, -1)) {
        return { ...week, carriedOver: day.activities.filter(a => a.start && a.end && endsNextDay(a.start, a.end)) };
    }
    if (dayIn(week, day.date) === null) return week;
    return { ...week, days: week.days.map(existing => existing.date === day.date ? day : existing) };
}

/** La fecha a la que pertenece la actividad de un bloque: la de una continuación es la del día anterior. */
export function dateOfBlock(block, date) {
    return block.part === 'continuation' ? addDays(date, -1) : date;
}

/** "Se cruza con Desayunar", "… con Desayunar y Leer". Los nombres no se repiten. null si no se cruza con nada. */
export function overlapNotice(block) {
    const titles = [...new Set(block.overlaps.map(other => other.activity.title))];
    if (titles.length === 0) return null;
    const names = titles.length === 1 ? titles[0] : `${titles.slice(0, -1).join(', ')} y ${titles.at(-1)}`;
    return `Se cruza con ${names}`;
}

/**
 * La hora de una actividad nueva al hacer clic a esa altura del día (0 arriba, 1 abajo): la media hora en la que cae
 * el clic y una hora de duración. Desde las 23:00 el fin pasa al día siguiente, o es la medianoche que cierra el día.
 */
export function slotAt(fraction) {
    const minute = Math.min(Math.max(fraction, 0), 1) * DAY_MINUTES;
    const start = Math.min(Math.floor(minute / SLOT_MINUTES) * SLOT_MINUTES, DAY_MINUTES - SLOT_MINUTES);
    return { start: timeOf(start), end: timeOf((start + NEW_ACTIVITY_MINUTES) % DAY_MINUTES) };
}

/** 570 → "09:30". */
export function timeOf(minutes) {
    return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
}

/** El id de la actividad que no estaba antes: la que se acaba de crear, para llevarle el foco. */
export function addedActivityId(before, after) {
    const known = new Set(before.map(a => a.id));
    return after.find(a => !known.has(a.id))?.id ?? null;
}
