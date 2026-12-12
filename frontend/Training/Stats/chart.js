// Gráfica de líneas en SVG, hecha a mano y sin librerías: un valor por fecha (el peso máximo o las repeticiones de
// cada sesión). Solo arma el árbol; quien la use la inserta en su página y enlaza chart.css.
// Se construye con createElementNS + textContent, nunca innerHTML: el título y la unidad pueden venir del usuario.

const SVG_NS = 'http://www.w3.org/2000/svg';

// Tamaño fijo del dibujo; el ancho real lo pone el CSS y el navegador escala el viewBox.
const WIDTH = 320;
const HEIGHT = 160;
// Área de dibujo: a la izquierda queda sitio para los valores del eje Y y abajo para las fechas.
const PLOT = { left: 60, right: 306, top: 14, bottom: 134 };
// Margen arriba y abajo del eje Y, en proporción al rango, para que el máximo y el mínimo no toquen el borde.
const Y_MARGIN = 0.1;
const POINT_RADIUS = 3;

// Cada gráfica de la página necesita ids propios para su <title> y su <desc> (aria-labelledby).
let chartCount = 0;

/**
 * Gráfica de líneas de `points` ([{ date: Date | texto ISO, value: número | null }], en cualquier orden).
 * Los puntos con un valor que no es un número finito, o con una fecha que no vale, se saltan.
 * Devuelve un <figure class="chart"> con el <svg> y una <figcaption> con el título, o null si no queda ningún punto.
 */
export function lineChart({ title, unit, points }) {
    const valid = validPoints(points);
    if (valid.length === 0) return null;

    const doc = window.document;
    const n = ++chartCount;
    const titleId = `jk-chart-${n}-title`;
    const descId = `jk-chart-${n}-desc`;

    // Si los puntos cruzan de un año a otro, todas las fechas llevan el año: si no, "01/12" saldría en los dos extremos.
    const label = dateLabel(valid);

    const svg = svgElement('svg', {
        viewBox: `0 0 ${WIDTH} ${HEIGHT}`, class: 'chart__svg', role: 'img', 'aria-labelledby': `${titleId} ${descId}`,
    });
    // El <title> va primero: es el nombre accesible del dibujo.
    svg.append(
        svgElement('title', { id: titleId }, String(title ?? '')),
        svgElement('desc', { id: descId }, describe(valid, unit, label)),
    );

    const coords = place(valid);

    svg.append(svgElement('line', { class: 'chart__axis', x1: PLOT.left, y1: PLOT.bottom, x2: PLOT.right, y2: PLOT.bottom }));
    if (coords.length > 1) {
        svg.append(svgElement('polyline', { class: 'chart__line', points: coords.map(c => `${round(c.x)},${round(c.y)}`).join(' ') }));
    }
    for (const c of coords) {
        const circle = svgElement('circle', { class: 'chart__point', cx: round(c.x), cy: round(c.y), r: POINT_RADIUS });
        // Tooltip nativo del navegador al pasar por encima.
        circle.append(svgElement('title', {}, `${label(c.date)}: ${withUnit(c.value, unit)}`));
        svg.append(circle);
    }
    svg.append(...yLabels(coords, unit), ...xLabels(coords, label));

    const figure = doc.createElement('figure');
    figure.setAttribute('class', 'chart');
    const caption = doc.createElement('figcaption');
    caption.setAttribute('class', 'chart__caption');
    caption.textContent = String(title ?? '');
    figure.append(svg, caption);
    return figure;
}

/** Los puntos que se pueden dibujar, como { date: Date, value }, ordenados del más viejo al más nuevo. */
function validPoints(points) {
    const out = [];
    for (const p of Array.isArray(points) ? points : []) {
        if (typeof p?.value !== 'number' || !Number.isFinite(p.value)) continue;
        const date = toDate(p.date);
        if (date === null) continue;
        out.push({ date, value: p.value });
    }
    // sort es estable: dos sesiones a la misma hora conservan el orden en que llegaron.
    return out.sort((a, b) => a.date.getTime() - b.date.getTime());
}

function toDate(value) {
    if (!(value instanceof Date) && typeof value !== 'string') return null;
    // Una fecha sola ("2026-12-01") es ese día en hora local: new Date() la leería como medianoche UTC, que al oeste
    // de Greenwich es el día anterior.
    const dayOnly = typeof value === 'string' ? /^(\d{4})-(\d{2})-(\d{2})$/.exec(value) : null;
    const date = dayOnly !== null
        ? new Date(Number(dayOnly[1]), Number(dayOnly[2]) - 1, Number(dayOnly[3]))
        : new Date(value instanceof Date ? value.getTime() : value);
    return Number.isNaN(date.getTime()) ? null : date;
}

/**
 * Coordenadas de cada punto. X proporcional al tiempo (no al orden) e Y del mínimo al máximo con un margen. Sin
 * rango (un solo instante, o todos los valores iguales) el punto va en medio, sin dividir por cero.
 */
function place(valid) {
    const times = valid.map(p => p.date.getTime());
    const values = valid.map(p => p.value);
    const t0 = Math.min(...times), t1 = Math.max(...times);
    const v0 = Math.min(...values), v1 = Math.max(...values);
    const margin = (v1 - v0) * Y_MARGIN;
    const low = v0 - margin, high = v1 + margin;

    const x = t => t1 === t0 ? (PLOT.left + PLOT.right) / 2 : PLOT.left + (t - t0) / (t1 - t0) * (PLOT.right - PLOT.left);
    // En SVG la y crece hacia abajo: el valor más alto tiene la y más pequeña.
    const y = v => high === low ? (PLOT.top + PLOT.bottom) / 2 : PLOT.bottom - (v - low) / (high - low) * (PLOT.bottom - PLOT.top);
    return valid.map(p => ({ ...p, x: x(p.date.getTime()), y: y(p.value) }));
}

/** El máximo arriba y el mínimo abajo, a la altura de su punto. Si son iguales, una sola etiqueta. */
function yLabels(coords, unit) {
    const max = coords.reduce((a, b) => b.value > a.value ? b : a);
    const min = coords.reduce((a, b) => b.value < a.value ? b : a);
    const label = c => svgElement('text', { class: 'chart__label', x: PLOT.left - 6, y: round(c.y + 4), 'text-anchor': 'end' }, withUnit(c.value, unit));
    return max.value === min.value ? [label(max)] : [label(max), label(min)];
}

/**
 * La primera fecha al principio del eje X y la última al final. Con un solo instante (un punto, o todos a la misma
 * hora) los puntos van en medio, y una sola fecha con ellos.
 */
function xLabels(coords, dateText) {
    const y = HEIGHT - 8;
    const first = coords[0], last = coords[coords.length - 1];
    const label = (c, x, anchor) => svgElement('text', { class: 'chart__label', x: round(x), y, 'text-anchor': anchor }, dateText(c.date));
    if (first.date.getTime() === last.date.getTime()) return [label(first, first.x, 'middle')];
    return [label(first, PLOT.left, 'start'), label(last, PLOT.right, 'end')];
}

/** "De 12,5 kg a 15 kg entre el 01/11 y el 01/12, 6 sesiones": del primer valor al último, en orden de fecha. */
function describe(valid, unit, dateText) {
    const first = valid[0], last = valid[valid.length - 1];
    if (valid.length === 1) return `${withUnit(first.value, unit)} el ${dateText(first.date)}, 1 sesión`;
    return `De ${withUnit(first.value, unit)} a ${withUnit(last.value, unit)} entre el ${dateText(first.date)} y el ${dateText(last.date)}, ${valid.length} sesiones`;
}

/** "12,5 kg": dos decimales como mucho, sin ceros de más y con coma decimal. */
function withUnit(value, unit) {
    const number = String(Math.round(value * 100) / 100).replace('.', ',');
    return unit ? `${number} ${unit}` : number;
}

/**
 * Cómo se escriben las fechas de esta gráfica: "05/03" en hora local, o "05/03/26" si los puntos (ya ordenados) son
 * de años distintos. Armado a mano, sin Intl, para que no dependa del idioma del navegador.
 */
function dateLabel(valid) {
    const withYear = valid[0].date.getFullYear() !== valid[valid.length - 1].date.getFullYear();
    const pad = n => String(n).padStart(2, '0');
    return date => `${pad(date.getDate())}/${pad(date.getMonth() + 1)}` + (withYear ? `/${pad(date.getFullYear() % 100)}` : '');
}

/** Coordenada con dos decimales como mucho, para que los atributos no lleven 15 cifras. */
function round(n) {
    return Math.round(n * 100) / 100;
}

function svgElement(tag, attrs = {}, text = null) {
    const el = window.document.createElementNS(SVG_NS, tag);
    for (const [k, v] of Object.entries(attrs)) el.setAttribute(k, String(v));
    if (text !== null) el.textContent = text;
    return el;
}
