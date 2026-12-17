// Las fechas de "Mi semana" como texto "YYYY-MM-DD", igual que las da y las pide la API. Las cuentas se hacen en UTC:
// una fecha sin hora no tiene zona, y así un cambio de horario del navegador no mueve ningún día.

/** Los mismos límites que PlanDate en el servidor: del primer domingo de 2000 al último sábado de 2099. */
export const MIN_DATE = '2000-01-02';
export const MAX_DATE = '2099-12-26';

export const WEEKDAYS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
export const WEEKDAYS_SHORT = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

/** La fecha de hoy en el reloj de la persona. No sale de toISOString(), que da la de UTC: a las 23:30 en México ya sería mañana. */
export function todayLocal(now = new Date()) {
    return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/** Los minutos que llevan pasados del día en el reloj de la persona (08:12 → 492). */
export function minutesNow(now = new Date()) {
    return now.getHours() * 60 + now.getMinutes();
}

export function addDays(date, days) {
    const moved = toUtc(date);
    moved.setUTCDate(moved.getUTCDate() + days);
    return fromUtc(moved);
}

/** 0 el domingo, 6 el sábado. */
export function weekdayOf(date) {
    return toUtc(date).getUTCDay();
}

/** El domingo con el que empieza la semana de esa fecha. */
export function weekStartOf(date) {
    return addDays(date, -weekdayOf(date));
}

/** Los siete días, de domingo a sábado, de la semana de esa fecha. */
export function weekOf(date) {
    const start = weekStartOf(date);
    return [0, 1, 2, 3, 4, 5, 6].map(i => addDays(start, i));
}

export function isPlannable(date) {
    return date >= MIN_DATE && date <= MAX_DATE;
}

/** La fecha que queda a `days` de distancia, o null si se sale de lo que se puede planificar. */
export function moveWithinLimits(date, days) {
    const moved = addDays(date, days);
    return isPlannable(moved) ? moved : null;
}

/** "2026-12": el mes de una fecha. */
export function monthOf(date) {
    return date.slice(0, 7);
}

export function shiftMonth(month, months) {
    const [year, number] = month.split('-').map(Number);
    const first = new Date(Date.UTC(year, number - 1 + months, 1));
    return fromUtc(first).slice(0, 7);
}

/** Si en ese mes hay algún día que se pueda planificar: con eso se apagan "‹" y "›" del calendario en los extremos. */
export function monthHasPlannableDays(month) {
    return month >= monthOf(MIN_DATE) && month <= monthOf(MAX_DATE);
}

/**
 * Las semanas completas, de domingo a sábado, que cubren un mes. Cada día sabe si es del mes, para pintar
 * más apagados los de los meses vecinos.
 *
 * @returns {Array<Array<{ date: string, inMonth: boolean }>>}
 */
export function monthGrid(month) {
    const first = `${month}-01`;
    const last = addDays(`${shiftMonth(month, 1)}-01`, -1);
    const weeks = [];
    for (let start = weekStartOf(first); start <= last; start = addDays(start, 7)) {
        weeks.push(weekOf(start).map(date => ({ date, inMonth: monthOf(date) === month })));
    }
    return weeks;
}

export function dayNumber(date) {
    return Number(date.slice(8, 10));
}

/** "miércoles 16 de diciembre". */
export function dayLabel(date) {
    return `${WEEKDAYS[weekdayOf(date)]} ${dayNumber(date)} de ${MONTHS[Number(date.slice(5, 7)) - 1]}`;
}

/** "diciembre de 2026". */
export function monthLabel(month) {
    return `${MONTHS[Number(month.slice(5, 7)) - 1]} de ${month.slice(0, 4)}`;
}

/** "13–19 de diciembre de 2026", "29 de noviembre – 5 de diciembre de 2026" o "27 de diciembre de 2026 – 2 de enero de 2027". */
export function weekLabel(date) {
    const days = weekOf(date);
    const [start, end] = [days[0], days[6]];
    const [startMonth, endMonth] = [MONTHS[Number(start.slice(5, 7)) - 1], MONTHS[Number(end.slice(5, 7)) - 1]];
    const [startYear, endYear] = [start.slice(0, 4), end.slice(0, 4)];
    if (startYear !== endYear) return `${dayNumber(start)} de ${startMonth} de ${startYear} – ${dayNumber(end)} de ${endMonth} de ${endYear}`;
    if (startMonth !== endMonth) return `${dayNumber(start)} de ${startMonth} – ${dayNumber(end)} de ${endMonth} de ${endYear}`;
    return `${dayNumber(start)}–${dayNumber(end)} de ${endMonth} de ${endYear}`;
}

function toUtc(date) {
    const [year, month, day] = date.split('-').map(Number);
    return new Date(Date.UTC(year, month - 1, day));
}

function fromUtc(moment) {
    return `${String(moment.getUTCFullYear()).padStart(4, '0')}-${pad(moment.getUTCMonth() + 1)}-${pad(moment.getUTCDate())}`;
}

function pad(number) {
    return String(number).padStart(2, '0');
}
