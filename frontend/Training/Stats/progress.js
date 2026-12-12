// Sección "Progreso por ejercicio" de la página "Estadísticas": una tabla por ejercicio con lo que se hizo en cada
// sesión (series, repeticiones, peso máximo y volumen). Todo con createElement + textContent: los nombres los
// escribe el usuario.
import { fetchAPI } from "../../shared/api.js";
import { toast } from "../../shared/toast.js";
import { lineChart } from "./chart.js";

const NO_DATA = '—';
const COLUMNS = ['Fecha', 'Series', 'Repeticiones', 'Peso máx.', 'Volumen'];

/**
 * Pide el progreso y lo pinta en la sección (#progress, con #progress-list y #progress-empty). Nunca lanza: si el
 * servidor falla o la respuesta no trae la lista, avisa y deja la sección oculta.
 */
export async function loadProgress() {
    const response = await fetchAPI('/training/exercise-progress', null, 'GET');
    const exercises = response.data?.data?.exercises;
    if (response.status !== 200 || !Array.isArray(exercises)) {
        toast(null, 'error', 'No se pudo cargar tu progreso por ejercicio. Intenta de nuevo más tarde.');
        return;
    }
    render(exercises);
}

function render(exercises) {
    const section = window.document.getElementById('progress');
    const emptyMsg = window.document.getElementById('progress-empty');
    const list = window.document.getElementById('progress-list');

    const items = exercises.filter(isExercise).map(exerciseDetails).filter(item => item !== null);
    list.replaceChildren(...items);
    emptyMsg.classList.toggle('hidden', items.length > 0);
    section.classList.remove('hidden');
}

function isObject(value) {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

/** Lo que no es un objeto (null, un texto, una lista) tampoco tiene una lista de sesiones: se ignora. */
function isExercise(exercise) {
    return Array.isArray(exercise?.sessions);
}

/** Un <details> con el nombre en el <summary> y la tabla dentro; null si no tiene ninguna sesión que pintar. */
function exerciseDetails(exercise) {
    // El servidor las manda de la más vieja a la más nueva: la más nueva va arriba, que es con la que se compara.
    const sessions = exercise.sessions.filter(isObject).reverse();
    if (sessions.length === 0) return null;

    const name = typeof exercise.name === 'string' ? exercise.name : NO_DATA;
    const unilateral = exercise.unilateral === true;

    const details = element('details', 'progress__exercise');
    const summary = element('summary', 'progress__summary');
    summary.append(element('span', 'progress__name', name));
    if (unilateral) summary.append(element('span', 'progress__tag', 'por lado'));
    // Sin id, el servidor lo agrupó por nombre: el ejercicio ya no está en "Mis ejercicios".
    if (exercise.exerciseId === null) summary.append(element('span', 'progress__tag', 'borrado'));
    details.append(summary);

    if (unilateral) {
        details.append(element('p', 'progress__note', 'Se hace con un lado y después con el otro: las series cuentan cada lado.'));
    }
    const figure = chart(name, sessions);
    if (figure !== null) details.append(figure);
    details.append(table(`Progreso de ${name}`, sessions));
    return details;
}

/**
 * La gráfica del ejercicio: el peso máximo de cada sesión o, si ninguna lo tiene (peso corporal), las repeticiones
 * totales. La tabla de debajo es la alternativa en texto. null si no hay nada que dibujar.
 */
function chart(name, sessions) {
    const withWeight = sessions.some(s => Number.isFinite(s.maxWeightKg));
    return lineChart({
        title: withWeight ? `Peso máximo de ${name}` : `Repeticiones de ${name}`,
        unit: withWeight ? 'kg' : 'reps',
        points: sessions.map(s => ({ date: s.startedAt, value: withWeight ? s.maxWeightKg : s.totalReps })),
    });
}

/** La tabla va en un contenedor que se desplaza en horizontal si no cabe; con tabindex, también con el teclado. */
function table(title, sessions) {
    const scroll = element('div', 'progress__scroll');
    scroll.setAttribute('tabindex', '0');
    scroll.setAttribute('role', 'region');
    scroll.setAttribute('aria-label', title);

    const tableEl = element('table', 'progress__table');
    const head = element('thead');
    const headRow = element('tr');
    for (const column of COLUMNS) {
        const th = element('th', null, column);
        th.setAttribute('scope', 'col');
        headRow.append(th);
    }
    head.append(headRow);

    const body = element('tbody');
    body.append(...sessions.map(row));
    tableEl.append(element('caption', 'progress__caption', title), head, body);
    scroll.append(tableEl);
    return scroll;
}

function row(session) {
    const tr = element('tr');
    const date = element('th', null, localDate(session.startedAt));
    date.setAttribute('scope', 'row');
    tr.append(
        date,
        element('td', null, count(session.setsDone)),
        element('td', null, count(session.totalReps)),
        element('td', null, kg(session.maxWeightKg)),
        element('td', null, kg(session.volumeKg)),
    );
    return tr;
}

function element(tag, cls = null, text = null) {
    const el = window.document.createElement(tag);
    if (cls !== null) el.classList.add(cls);
    if (text !== null) el.textContent = text;
    return el;
}

/** dd/mm/aaaa en la hora del navegador, armado a mano (sin Intl, para no depender de su configuración). */
function localDate(iso) {
    if (typeof iso !== 'string') return NO_DATA;
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) return NO_DATA;
    const two = n => String(n).padStart(2, '0');
    return `${two(date.getDate())}/${two(date.getMonth() + 1)}/${date.getFullYear()}`;
}

function count(n) {
    return Number.isInteger(n) && n >= 0 ? String(n) : NO_DATA;
}

/** Con coma decimal, como el peso al entrenar ("12,5 kg"), redondeado a centésimas (el volumen es una suma). */
function kg(n) {
    // Number.isFinite no convierte: un texto ("15"), null o NaN no pasan.
    if (!Number.isFinite(n) || n < 0) return NO_DATA;
    return `${String(Math.round(n * 100) / 100).replace('.', ',')} kg`;
}
