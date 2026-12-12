// Prueba la gráfica de líneas en SVG (frontend/Training/Stats/chart.js) con un DOM de mentira (no es un navegador real).
// Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/chart.test.mjs`.
// Prueba el árbol que se arma: namespace, coordenadas, etiquetas y accesibilidad. No prueba el CSS ni cómo se ve.

// Zona fija con desfase respecto a UTC, para que se note si las fechas se leen en UTC y no en hora local. Node la
// aplica aunque se cambie en marcha, antes de crear ninguna fecha.
process.env.TZ = 'America/Mexico_City';

import { check, finish, importFresh } from './support/harness.mjs';

const SVG_NS = 'http://www.w3.org/2000/svg';

let innerHtmlWrites = 0;
class FakeNode {
    constructor(tag, ns = null) {
        this.tagName = tag; this.namespaceURI = ns; this.attrs = {}; this.children = []; this.textContent = '';
    }
    set innerHTML(v) { innerHtmlWrites++; }
    get innerHTML() { return ''; }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    getAttribute(k) { return this.attrs[k] ?? null; }
    appendChild(el) { this.children.push(el); return el; }
    append(...els) { this.children.push(...els); }
    replaceChildren(...els) { this.children = els; }
}

const doc = {
    createElement: tag => new FakeNode(tag),
    createElementNS: (ns, tag) => new FakeNode(tag, ns),
};
globalThis.window = { document: doc };

const { lineChart } = await importFresh('frontend/Training/Stats/chart.js');

/** Todos los nodos del árbol, en orden de documento. */
const walk = node => [node, ...node.children.flatMap(walk)];
const byTag = (root, tag) => walk(root).filter(n => n.tagName === tag);
const svgOf = fig => fig.children.find(c => c.tagName === 'svg');
const circles = fig => byTag(svgOf(fig), 'circle');
const cx = c => Number(c.attrs.cx);
const cy = c => Number(c.attrs.cy);
/** Textos visibles del SVG (los <text>), sin los <title> de los puntos. */
const labels = fig => byTag(svgOf(fig), 'text');
const labelTexts = fig => labels(fig).map(t => t.textContent);
const day = (m, d) => new Date(2026, m - 1, d, 10, 0, 0); // hora local
const COORD_ATTRS = ['x', 'y', 'cx', 'cy', 'r', 'x1', 'x2', 'y1', 'y2', 'width', 'height'];
/** Todos los números de coordenadas de la gráfica (atributos y los de `points`). */
function coordinates(fig) {
    const out = [];
    for (const n of walk(svgOf(fig))) {
        for (const a of COORD_ATTRS) if (a in n.attrs) out.push(n.attrs[a]);
        if ('points' in n.attrs) out.push(...n.attrs.points.split(/[\s,]+/).filter(Boolean));
    }
    return out;
}
const allFinite = fig => coordinates(fig).every(v => /^-?\d+(\.\d{1,2})?$/.test(v) && Number.isFinite(Number(v)));

const SIX = [
    { date: day(11, 1), value: 12.5 }, { date: day(11, 8), value: 12.5 }, { date: day(11, 15), value: 13 },
    { date: day(11, 22), value: 16 }, { date: day(11, 26), value: 14 }, { date: day(12, 1), value: 15 },
];

console.log('== Estructura ==');
{
    innerHtmlWrites = 0;
    const fig = lineChart({ title: 'Curl', unit: 'kg', points: SIX });
    const svg = svgOf(fig);
    check('devuelve un <figure class="chart">', fig?.tagName === 'figure' && fig.attrs.class?.split(' ').includes('chart'), JSON.stringify(fig?.attrs));
    check('  con un <svg> y una <figcaption>', !!svg && fig.children.some(c => c.tagName === 'figcaption'));
    check('  la figcaption lleva el título', fig.children.find(c => c.tagName === 'figcaption')?.textContent === 'Curl');
    check('todos los elementos del svg en el namespace SVG', walk(svg).every(n => n.namespaceURI === SVG_NS),
        walk(svg).filter(n => n.namespaceURI !== SVG_NS).map(n => n.tagName).join());
    check('  la figure y la figcaption son HTML (sin namespace SVG)', fig.namespaceURI !== SVG_NS
        && fig.children.find(c => c.tagName === 'figcaption').namespaceURI !== SVG_NS);
    check('viewBox fijo 0 0 320 160', svg.attrs.viewBox === '0 0 320 160', svg.attrs.viewBox);
    check('un círculo por punto', circles(fig).length === 6, String(circles(fig).length));
    check('una polyline con seis puntos', byTag(svg, 'polyline').length === 1
        && byTag(svg, 'polyline')[0].attrs.points.trim().split(/\s+/).length === 6, JSON.stringify(byTag(svg, 'polyline').map(p => p.attrs.points)));
    const pts = byTag(svg, 'polyline')[0].attrs.points.trim().split(/\s+/);
    check('  la polyline pasa por los círculos, en orden', pts.every((p, i) => p === `${circles(fig)[i].attrs.cx},${circles(fig)[i].attrs.cy}`), pts.join(' '));
    check('coordenadas finitas y con 2 decimales como mucho', allFinite(fig), coordinates(fig).join(' '));
    check('todo dentro del viewBox', circles(fig).every(c => cx(c) >= 0 && cx(c) <= 320 && cy(c) >= 0 && cy(c) <= 160));
    check('nada escribe innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
}

console.log('== Ejes ==');
{
    const fig = lineChart({ title: 'Curl', unit: 'kg', points: SIX });
    const cs = circles(fig);
    check('el más viejo a la izquierda y el más nuevo a la derecha', cs.every((c, i) => i === 0 || cx(c) > cx(cs[i - 1])), cs.map(cx).join());
    const hi = cs[3], lo = cs[0];
    check('el valor mayor más arriba (cy menor)', cs.every(c => c === hi || cy(hi) < cy(c)), cs.map(cy).join());
    check('el valor menor más abajo (cy mayor)', cs.every(c => cy(lo) >= cy(c)), cs.map(cy).join());
    check('  valores iguales, misma altura', cy(cs[0]) === cy(cs[1]));
    check('  13 entre 12,5 y 16, más cerca de 12,5', cy(cs[2]) < cy(lo) && cy(cs[2]) > cy(hi) && (cy(lo) - cy(cs[2])) < (cy(cs[2]) - cy(hi)));
    // El área de dibujo va de y = 14 a y = 134; con el margen, el máximo y el mínimo quedan por dentro de sus bordes.
    check('margen arriba y abajo: el máximo y el mínimo no tocan los bordes del área de dibujo', cy(hi) > 16 && cy(lo) < 132, `${cy(hi)} ${cy(lo)}`);
}
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [
        { date: day(11, 1), value: 10 }, { date: day(11, 2), value: 11 }, { date: day(11, 11), value: 12 },
    ] });
    const [a, b, c] = circles(fig).map(cx);
    const ratio = (b - a) / (c - a);
    check('X proporcional al tiempo: 1 día de 10 cae al 10 %', Math.abs(ratio - 0.1) < 0.01, `${a} ${b} ${c} → ${ratio}`);
}
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [SIX[5], SIX[2], SIX[0], SIX[4], SIX[1], SIX[3]] });
    const ordered = lineChart({ title: 'x', unit: 'kg', points: SIX });
    check('puntos desordenados se ordenan por fecha', JSON.stringify(circles(fig).map(c => c.attrs)) === JSON.stringify(circles(ordered).map(c => c.attrs)),
        circles(fig).map(c => `${c.attrs.cx},${c.attrs.cy}`).join(' '));
    check('  y la polyline también', byTag(svgOf(fig), 'polyline')[0].attrs.points === byTag(svgOf(ordered), 'polyline')[0].attrs.points);
}
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [
        { date: '2026-11-01T16:00:00.000Z', value: 10 }, { date: '2026-11-11T16:00:00.000Z', value: 20 },
    ] });
    const cs = circles(fig);
    check('acepta fechas como texto ISO', cs.length === 2 && cx(cs[0]) < cx(cs[1]) && cy(cs[1]) < cy(cs[0]), cs.map(c => `${c.attrs.cx},${c.attrs.cy}`).join(' '));
}

console.log('== Puntos que no valen ==');
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [
        { date: day(11, 1), value: 10 }, { date: day(11, 2), value: null }, { date: day(11, 3), value: NaN },
        { date: day(11, 4), value: Infinity }, { date: day(11, 5), value: '12' }, { date: day(11, 6), value: 20 },
        { date: 'no es una fecha', value: 30 },
    ] });
    check('null, NaN, Infinity, texto y fechas inválidas se saltan', circles(fig).length === 2, String(circles(fig).length));
    check('  y no cuentan para el eje Y (máximo 20)', labelTexts(fig).includes('20 kg') && !labelTexts(fig).includes('30 kg'), labelTexts(fig).join(' | '));
    check('  coordenadas finitas', allFinite(fig), coordinates(fig).join(' '));
}
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [{ date: day(12, 1), value: null }, { date: day(12, 3), value: 15 }] });
    const svg = svgOf(fig);
    check('un solo punto válido: un círculo y ninguna línea', circles(fig).length === 1 && byTag(svg, 'polyline').length === 0 && byTag(svg, 'path').length === 0);
    check('  centrado y con coordenadas finitas', allFinite(fig) && cx(circles(fig)[0]) > 100 && cx(circles(fig)[0]) < 220, coordinates(fig).join(' '));
    check('  una etiqueta de valor y una de fecha', JSON.stringify(labelTexts(fig)) === JSON.stringify(['15 kg', '03/12']), labelTexts(fig).join(' | '));
    check('  descripción en singular', byTag(svg, 'desc')[0]?.textContent === '15 kg el 03/12, 1 sesión', byTag(svg, 'desc')[0]?.textContent);
}
{
    const fig = lineChart({ title: 'x', unit: 'reps', points: [
        { date: day(11, 1), value: 30 }, { date: day(11, 5), value: 30 }, { date: day(11, 9), value: 30 },
    ] });
    const cs = circles(fig);
    check('todos iguales: coordenadas finitas (sin dividir por cero)', allFinite(fig), coordinates(fig).join(' '));
    check('  línea horizontal', cs.every(c => cy(c) === cy(cs[0])) && byTag(svgOf(fig), 'polyline').length === 1);
    check('  en medio del área de dibujo', cy(cs[0]) > 60 && cy(cs[0]) < 90, String(cy(cs[0])));
    check('  una sola etiqueta de valor', labelTexts(fig).filter(t => t.endsWith('reps')).length === 1, labelTexts(fig).join(' | '));
}
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [{ date: day(11, 1), value: 10 }, { date: day(11, 1), value: 12 }] });
    check('dos puntos en el mismo instante: coordenadas finitas', allFinite(fig), coordinates(fig).join(' '));
    const dates = labels(fig).filter(t => t.textContent === '01/11');
    check('  una sola fecha, centrada como los puntos', dates.length === 1 && Number(dates[0].attrs.x) === cx(circles(fig)[0]),
        labels(fig).map(t => `${t.textContent}@${t.attrs.x}`).join(' | '));
}
check('sin puntos devuelve null', lineChart({ title: 'x', unit: 'kg', points: [] }) === null);
check('sin puntos válidos devuelve null', lineChart({ title: 'x', unit: 'kg', points: [{ date: day(11, 1), value: null }, { date: day(11, 2), value: NaN }] }) === null);

console.log('== Etiquetas ==');
{
    const fig = lineChart({ title: 'Curl', unit: 'kg', points: SIX });
    const texts = labelTexts(fig);
    check('mínimo y máximo con la unidad y coma decimal', texts.includes('12,5 kg') && texts.includes('16 kg'), texts.join(' | '));
    const min = labels(fig).find(t => t.textContent === '12,5 kg'), max = labels(fig).find(t => t.textContent === '16 kg');
    check('  el máximo arriba del mínimo', Number(max.attrs.y) < Number(min.attrs.y), `${max.attrs.y} ${min.attrs.y}`);
    check('primera y última fecha en dd/mm', texts.includes('01/11') && texts.includes('01/12'), texts.join(' | '));
    const first = labels(fig).find(t => t.textContent === '01/11'), last = labels(fig).find(t => t.textContent === '01/12');
    check('  la primera a la izquierda de la última', Number(first.attrs.x) < Number(last.attrs.x));
    check('  solo esas cuatro etiquetas', texts.length === 4, texts.join(' | '));
}
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [{ date: day(11, 1), value: 12.345 }, { date: day(11, 2), value: 100.1 }] });
    check('valores redondeados a 2 decimales', labelTexts(fig).includes('12,35 kg') || labelTexts(fig).includes('12,34 kg'), labelTexts(fig).join(' | '));
    check('  100,1 sin ceros de más', labelTexts(fig).includes('100,1 kg'), labelTexts(fig).join(' | '));
}
{
    const fig = lineChart({ title: 'x', unit: 'reps', points: [{ date: day(11, 1), value: 24 }, { date: day(11, 9), value: 30 }] });
    check('repeticiones: "24 reps" y "30 reps"', labelTexts(fig).includes('24 reps') && labelTexts(fig).includes('30 reps'), labelTexts(fig).join(' | '));
}
{
    // 03:00 UTC del 1 de diciembre es el 30 de noviembre a las 21:00 en Ciudad de México.
    const fig = lineChart({ title: 'x', unit: 'kg', points: [{ date: '2026-11-15T18:00:00Z', value: 10 }, { date: '2026-12-01T03:00:00Z', value: 11 }] });
    check('las fechas se leen en hora local, no en UTC (01/12 03:00 UTC → 30/11)', labelTexts(fig).includes('30/11') && !labelTexts(fig).includes('01/12'), labelTexts(fig).join(' | '));
    check('  día y mes con dos cifras', labelTexts(fig).includes('15/11'), labelTexts(fig).join(' | '));
}
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [{ date: day(3, 5), value: 10 }, { date: day(4, 9), value: 11 }] });
    check('día y mes de una cifra se rellenan con cero (05/03, 09/04)', labelTexts(fig).includes('05/03') && labelTexts(fig).includes('09/04'), labelTexts(fig).join(' | '));
}

{
    // Una fecha sola ("2026-12-01") la lee new Date() como medianoche UTC, que en México es el día anterior.
    const fig = lineChart({ title: 'x', unit: 'kg', points: [{ date: '2026-12-01', value: 10 }, { date: '2026-12-08', value: 12 }] });
    check('una fecha sin hora se lee como ese día en hora local (01/12, no 30/11)',
        labelTexts(fig).includes('01/12') && labelTexts(fig).includes('08/12'), labelTexts(fig).join(' | '));
}
{
    const fig = lineChart({ title: 'x', unit: 'kg', points: [{ date: new Date(2025, 11, 1, 10), value: 10 }, { date: day(12, 1), value: 12 }] });
    const svg = svgOf(fig);
    check('si los puntos son de años distintos, las fechas llevan el año (dd/mm/aa)',
        labelTexts(fig).includes('01/12/25') && labelTexts(fig).includes('01/12/26'), labelTexts(fig).join(' | '));
    check('  también la descripción', byTag(svg, 'desc')[0].textContent === 'De 10 kg a 12 kg entre el 01/12/25 y el 01/12/26, 2 sesiones', byTag(svg, 'desc')[0].textContent);
    check('  y los tooltips', circles(fig)[0].children[0].textContent === '01/12/25: 10 kg', circles(fig)[0].children[0].textContent);
}

console.log('== Accesibilidad ==');
{
    const a = lineChart({ title: 'Curl', unit: 'kg', points: SIX });
    const b = lineChart({ title: 'Press', unit: 'kg', points: SIX });
    const svgA = svgOf(a), svgB = svgOf(b);
    const titleA = svgA.children.find(c => c.tagName === 'title'), descA = svgA.children.find(c => c.tagName === 'desc');
    check('role="img" en el svg', svgA.attrs.role === 'img');
    check('<title> y <desc> como hijos directos del svg, con id', !!titleA?.attrs.id && !!descA?.attrs.id);
    check('  el <title> es el primer hijo del svg', svgA.children[0] === titleA);
    check('aria-labelledby apunta al <title> y al <desc>', svgA.attrs['aria-labelledby'] === `${titleA.attrs.id} ${descA.attrs.id}`, svgA.attrs['aria-labelledby']);
    check('  el <title> lleva el título', titleA.textContent === 'Curl');
    check('la descripción resume la gráfica', descA.textContent === 'De 12,5 kg a 15 kg entre el 01/11 y el 01/12, 6 sesiones', descA.textContent);
    const idsA = walk(svgA).map(n => n.attrs.id).filter(Boolean), idsB = walk(svgB).map(n => n.attrs.id).filter(Boolean);
    check('dos gráficas no comparten ningún id', idsA.length === 2 && idsB.length === 2 && idsA.every(id => !idsB.includes(id)), `${idsA} / ${idsB}`);
    const tips = circles(a).map(c => c.children.find(ch => ch.tagName === 'title')?.textContent);
    check('cada círculo lleva un <title> con fecha y valor', JSON.stringify(tips) === JSON.stringify(
        ['01/11: 12,5 kg', '08/11: 12,5 kg', '15/11: 13 kg', '22/11: 16 kg', '26/11: 14 kg', '01/12: 15 kg']), JSON.stringify(tips));
}
{
    innerHtmlWrites = 0;
    const evil = '<script>alert(1)</script>';
    const fig = lineChart({ title: evil, unit: '<b>kg</b>', points: SIX });
    check('un título con <script> sale como texto', fig.children.find(c => c.tagName === 'figcaption').textContent === evil
        && svgOf(fig).children.find(c => c.tagName === 'title').textContent === evil);
    check('  ningún elemento <script> en el árbol', byTag(fig, 'script').length === 0 && byTag(fig, 'b').length === 0);
    check('  ningún innerHTML', innerHtmlWrites === 0, String(innerHtmlWrites));
}

finish();
