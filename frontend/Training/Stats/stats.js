import "../../shared/jk-header/jk-header.js";
import "../../shared/jk-footer/jk-footer.js";
import { fetchAPI, me } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { loadProgress } from "./progress.js";

const zoneNote = window.document.getElementById('stats-zone');
const emptyMsg = window.document.getElementById('empty-msg');
const list = window.document.getElementById('stats-list');

const FALLBACK_ZONE = 'UTC';

init();

async function init() {
    const session = await me();
    // 'no-session': el guard ya está llevando al login, la página no hace nada.
    if (session.state === 'error') {
        toast(null, 'error', 'No se pudo comprobar tu sesión. Intenta de nuevo más tarde.');
        return;
    }
    // Las dos secciones se piden a la vez y cada una avisa de su propio fallo: si una falla, la otra se pinta igual.
    if (session.state === 'ok') await Promise.all([loadStats(browserTimeZone()), loadProgress()]);
}

/** La zona horaria del navegador ("America/Mexico_City"), o UTC si no la da. */
function browserTimeZone() {
    try {
        const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
        return typeof zone === 'string' && zone !== '' ? zone : FALLBACK_ZONE;
    } catch {
        return FALLBACK_ZONE;
    }
}

/**
 * Pide las estadísticas contadas en esa zona. Si el servidor no la reconoce (su lista de zonas puede ser distinta de la
 * del navegador: Chrome todavía llama "Asia/Calcutta" a la India), las pide una vez más en UTC y lo dice.
 */
async function loadStats(zone, rejectedZone = null) {
    const response = await fetchAPI(`/training/stats?timeZone=${encodeURIComponent(zone)}`, null, 'GET');
    // Se decide por el code, como en el resto del front: con este endpoint, INVALID_INPUT solo puede ser la zona.
    if (response.data?.code === 'INVALID_INPUT' && zone !== FALLBACK_ZONE) {
        return loadStats(FALLBACK_ZONE, zone);
    }
    const stats = response.data?.data?.stats;
    if (response.status !== 200 || typeof stats !== 'object' || stats === null) {
        toast(null, 'error', 'No se pudieron cargar tus estadísticas. Intenta de nuevo más tarde.');
        return;
    }
    render(stats, rejectedZone);
}

function render(stats, rejectedZone) {
    zoneNote.textContent = rejectedZone === null
        ? `Semanas de lunes a domingo, en tu hora (${stats.timeZone}).`
        : `El servidor no reconoce tu zona horaria (${rejectedZone}): las semanas se cuentan de lunes a domingo en UTC.`;

    const empty = stats.totalWorkouts === 0;
    emptyMsg.classList.toggle('hidden', !empty);
    list.classList.toggle('hidden', empty);
    list.replaceChildren(...(empty ? [] : cardsOf(stats)));
}

function cardsOf(stats) {
    return [
        card('Racha actual', weeks(stats.currentStreakWeeks), streakHint(stats)),
        card('Mejor racha', weeks(stats.bestStreakWeeks)),
        card('Esta semana', sessions(stats.workoutsThisWeek)),
        card('Media semanal', average(stats.weeklyAverage), 'en las 4 últimas semanas completas'),
        card('Duración media', duration(stats.averageDurationSeconds)),
        setsCard(stats.setsDone, stats.setsPlanned),
        card('Sesiones en total', isCount(stats.totalWorkouts) ? String(stats.totalWorkouts) : '—'),
    ];
}

function card(label, value, detail = null) {
    const item = window.document.createElement('li');
    const title = window.document.createElement('h2');
    const figure = window.document.createElement('p');
    item.classList.add('stat');
    title.classList.add('stat__label');
    title.textContent = label;
    figure.classList.add('stat__value');
    figure.textContent = value;
    item.append(title, figure);
    if (detail !== null) {
        const note = window.document.createElement('p');
        note.classList.add('stat__detail');
        note.textContent = detail;
        item.append(note);
    }
    return item;
}

/** La racha no se rompe hasta que acaba la semana: si esta todavía no tiene sesión, se avisa. */
function streakHint(stats) {
    if (stats.workoutsThisWeek > 0) return 'Esta semana ya cuenta';
    return stats.currentStreakWeeks > 0 ? 'Entrena esta semana para mantenerla' : 'Entrena esta semana para empezar una';
}

function setsCard(done, planned) {
    if (!isCount(done) || !isCount(planned) || planned === 0) {
        return card('Series hechas', '—', 'Cuentan las sesiones guardadas con sus series');
    }
    return card('Series hechas', `${Math.round(done * 100 / planned)} %`, `${done} de ${planned} series planeadas`);
}

const NO_DATA = '—';

function isCount(n) {
    return Number.isInteger(n) && n >= 0;
}

function weeks(n) {
    if (!isCount(n)) return NO_DATA;
    return n === 1 ? '1 semana' : `${n} semanas`;
}

function sessions(n) {
    if (!isCount(n)) return NO_DATA;
    return n === 1 ? '1 sesión' : `${n} sesiones`;
}

/** De 0,25 en 0,25: con coma decimal, como el peso. Siempre en plural ("0,25 sesiones", "1 sesiones" no sale). */
function average(n) {
    if (typeof n !== 'number' || !Number.isFinite(n) || n < 0) return NO_DATA;
    return `${String(n).replace('.', ',')} sesiones`;
}

/** Al minuto: "52 min", "1 h 5 min", "1 h". */
function duration(seconds) {
    if (!isCount(seconds)) return NO_DATA;
    const minutes = Math.round(seconds / 60);
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    if (h === 0) return `${m} min`;
    return m === 0 ? `${h} h` : `${h} h ${m} min`;
}
