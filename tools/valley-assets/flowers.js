/**
 * Las flores del primer plano, generadas por código: tres especies, cada una una matita de varios tallos con hojas en la
 * base. Geometría low-poly sin texturas (pétalos de dos o cuatro triángulos), como las matas de pasto, porque se ven a
 * pocos metros y por cientos. Las cabezas son el doble de lo real, como el resto del valle (estilizado): a tamaño real
 * no se distinguían del pasto.
 *
 * - margarita: cabezuelas planas de pétalos finos alrededor de un botón;
 * - espiga: tallos altos con florecillas en anillos que se achican hacia la punta (como un altramuz);
 * - copa: cinco pétalos anchos levantados en forma de taza, con el centro a la vista.
 *
 * En los colores de los vértices van datos, no colores: rojo, oclusión (más oscuro abajo y dentro de la mata); verde, la
 * parte (PART: tallo u hoja, pétalo o centro); azul, un degradado dentro de la parte (de la base a la punta del pétalo o
 * de la espiga). Cada especie dice en `extras` qué colores de la paleta usa (petal, petalTip, center), y el juego los pinta
 * (model-colors.js). Unidades: metros, la base de la mata en el origen. Se prueba en Node (tests/frontend/valley-meadow.test.mjs).
 */
import { seededRandom } from '../../frontend/Games/Valley/noise.js';

/** El valor del canal verde de cada parte (byte). */
export const PART = Object.freeze({ stem: 0, petal: 128, center: 255 });

/** Las especies, en el orden de sus mallas, con los colores de la paleta (variables --valle-*) que pide cada parte. */
export const FLOWER_KINDS = Object.freeze([
    { name: 'margarita', petal: 'florClara', petalTip: 'florClara', center: 'florCentro' },
    { name: 'espiga', petal: 'flor', petalTip: 'florClara', center: 'flor' },
    { name: 'copa', petal: 'flor', petalTip: 'flor', center: 'florCentro' },
]);

/** Una matita de la especie `kind` (índice en FLOWER_KINDS): { mesh, extras }. Misma semilla, misma mata. */
export function flowerModel(kind, seed) {
    const random = seededRandom(seed);
    const mesh = meshBuilder();
    const { name, ...colors } = FLOWER_KINDS[kind];
    const build = { margarita, espiga, copa }[name];
    const stems = name === 'espiga' ? 2 + Math.floor(random() * 2) : 3 + Math.floor(random() * 3);
    for (let i = 0; i < stems; i++) {
        // Los tallos salen de un puñado de centímetros y se abren un poco hacia fuera.
        const heading = (i / stems) * Math.PI * 2 + random() * 0.8;
        const foot = [Math.cos(heading) * 0.03 * random(), 0, Math.sin(heading) * 0.03 * random()];
        const lean = 0.08 + random() * 0.18;
        const direction = normalize([Math.cos(heading) * lean, 1, Math.sin(heading) * lean]);
        const height = build.height * (0.75 + random() * 0.4);
        const tip = add(foot, scale(direction, height));
        stem(mesh, foot, tip, build.stemRadius);
        build(mesh, tip, direction, random);
    }
    for (let i = 0, count = 3 + Math.floor(random() * 3); i < count; i++) leaf(mesh, (i / count) * Math.PI * 2 + random(), build.leaf, random);
    const built = mesh.build();
    let top = 0;
    for (let v = 1; v < built.positions.length; v += 3) top = Math.max(top, built.positions[v]);
    return { mesh: built, extras: { name, ...colors, height: round(top) } };
}

/** Margarita: 10 a 13 pétalos finos, casi horizontales, y un botón abombado. */
function margarita(mesh, tip, direction, random) {
    const count = 10 + Math.floor(random() * 4);
    const [side, front] = frame(direction);
    for (let k = 0; k < count; k++) {
        const angle = (k / count) * Math.PI * 2 + random() * 0.15;
        const out = add(scale(side, Math.cos(angle)), scale(front, Math.sin(angle)));
        petal(mesh, tip, out, direction, { length: 0.05 + random() * 0.01, width: 0.013, lift: 0.15 + random() * 0.15 });
    }
    button(mesh, tip, direction, 0.019, 0.01);
}
margarita.height = 0.3;
margarita.stemRadius = 0.0035;
margarita.leaf = { length: 0.12, width: 0.018 };

/** Espiga: anillos de 5 florecillas a lo largo del último tercio del tallo, más pequeñas hacia arriba. */
function espiga(mesh, tip, direction, random) {
    const spike = 0.18 + random() * 0.06;
    const rings = 8;
    const base = add(tip, scale(direction, -spike));
    for (let r = 0; r < rings; r++) {
        const t = r / (rings - 1);
        const center = add(base, scale(direction, spike * t));
        const size = 0.03 * (1 - 0.55 * t);
        const [side, front] = frame(direction);
        for (let k = 0; k < 5; k++) {
            const angle = (k / 5) * Math.PI * 2 + r * 0.6;
            const out = add(scale(side, Math.cos(angle)), scale(front, Math.sin(angle)));
            // Cada florecilla, un pétalo corto que sale del tallo inclinado hacia arriba; el degradado sube por la espiga.
            petal(mesh, center, out, direction, { length: size, width: size * 0.8, lift: 0.7, gradient: [t * 0.8, t * 0.8 + 0.2] });
        }
    }
    button(mesh, tip, direction, 0.01, 0.018, PART.petal, 1);
}
espiga.height = 0.45;
espiga.stemRadius = 0.004;
espiga.leaf = { length: 0.11, width: 0.03 };

/** Copa: cinco pétalos anchos, levantados unos 50°, con el centro a la vista. */
function copa(mesh, tip, direction, random) {
    const [side, front] = frame(direction);
    const turn = random() * Math.PI;
    for (let k = 0; k < 5; k++) {
        const angle = turn + (k / 5) * Math.PI * 2;
        const out = add(scale(side, Math.cos(angle)), scale(front, Math.sin(angle)));
        petal(mesh, tip, out, direction, { length: 0.055, width: 0.04, lift: 0.85 + random() * 0.15, cupped: true });
    }
    button(mesh, add(tip, scale(direction, 0.004)), direction, 0.015, 0.009);
}
copa.height = 0.28;
copa.stemRadius = 0.0038;
copa.leaf = { length: 0.12, width: 0.026 };

/** Un tallo: un prisma triangular fino de `from` a `to`. */
function stem(mesh, from, to, radius) {
    const direction = normalize(sub(to, from));
    const [side, front] = frame(direction);
    const base = mesh.count();
    for (const [point, r, occlusion] of [[from, radius * 1.3, 0.35], [to, radius, 0.9]]) {
        for (let j = 0; j < 3; j++) {
            const a = (j / 3) * Math.PI * 2;
            const normal = add(scale(side, Math.cos(a)), scale(front, Math.sin(a)));
            mesh.vertex(add(point, scale(normal, r)), upward(normal), occlusion, PART.stem, point === from ? 0 : 1);
        }
    }
    for (let j = 0; j < 3; j++) {
        const n = (j + 1) % 3;
        mesh.tri(base + j, base + 3 + j, base + 3 + n);
        mesh.tri(base + j, base + 3 + n, base + n);
    }
}

/**
 * Un pétalo que sale de `center` hacia `out` (horizontal) levantado `lift` (0 plano, 1 vertical hacia `up`): un rombo de
 * cuatro vértices (dos triángulos) o, si es `cupped`, ancho en la punta y curvado (cuatro triángulos).
 */
function petal(mesh, center, out, up, { length, width, lift, cupped = false, gradient = [0, 1] }) {
    const along = normalize(add(scale(out, Math.cos(lift)), scale(up, Math.sin(lift))));
    const across = normalize(cross(up, out));
    const normal = upward(normalize(cross(along, across)));
    const base = mesh.count();
    const at = (t, w, bend = 0) => add(add(center, scale(along, length * t)), add(scale(across, width * w), scale(out, bend * length)));
    if (!cupped) {
        mesh.vertex(at(0, 0), normal, 0.7, PART.petal, gradient[0]);
        mesh.vertex(at(0.45, -0.5), normal, 0.9, PART.petal, (gradient[0] + gradient[1]) / 2);
        mesh.vertex(at(1, 0), normal, 1, PART.petal, gradient[1]);
        mesh.vertex(at(0.45, 0.5), normal, 0.9, PART.petal, (gradient[0] + gradient[1]) / 2);
        mesh.tri(base, base + 1, base + 2);
        mesh.tri(base, base + 2, base + 3);
        return;
    }
    // Copa: estrecho en la base, ancho y algo vuelto hacia fuera en la punta.
    const points = [[0, 0, 0], [0.5, -0.4, 0], [0.5, 0.4, 0], [1, -0.5, 0.12], [1, 0.5, 0.12], [1.08, 0, 0.18]];
    points.forEach(([t, w, bend], i) => mesh.vertex(at(t, w, bend), normal, i === 0 ? 0.6 : 0.95, PART.petal, t * 0.9));
    mesh.tri(base, base + 1, base + 2);
    mesh.tri(base + 1, base + 3, base + 2);
    mesh.tri(base + 2, base + 3, base + 4);
    mesh.tri(base + 3, base + 5, base + 4);
}

/** El botón del centro: un cono bajo de 6 lados, de `radius` de ancho y `height` de alto. */
function button(mesh, center, up, radius, height, part = PART.center, gradient = 0.5) {
    const [side, front] = frame(up);
    const base = mesh.count();
    mesh.vertex(add(center, scale(up, height)), up, 1, part, gradient);
    for (let j = 0; j < 6; j++) {
        const a = (j / 6) * Math.PI * 2;
        const out = add(scale(side, Math.cos(a)), scale(front, Math.sin(a)));
        mesh.vertex(add(center, scale(out, radius)), upward(add(out, up)), 0.85, part, gradient);
    }
    for (let j = 0; j < 6; j++) mesh.tri(base, base + 1 + ((j + 1) % 6), base + 1 + j);
}

/** Una hoja de la base: una lanza que sale del suelo y se arquea hacia fuera (cuatro triángulos). */
function leaf(mesh, heading, { length, width }, random) {
    const out = [Math.cos(heading), 0, Math.sin(heading)];
    const across = [-out[2], 0, out[0]];
    const rise = 0.9 + random() * 0.3;
    const at = (t, w) => {
        const arc = Math.sin(t * Math.PI * 0.5);
        return add(add(scale(out, length * arc * 0.8), [0, length * rise * Math.sin(t * Math.PI * 0.6) * 0.6, 0]), scale(across, width * w));
    };
    const base = mesh.count();
    const normal = upward(normalize(add(out, [0, 1.5, 0])));
    [[0, -0.3], [0, 0.3], [0.5, -0.5], [0.5, 0.5], [1, 0]].forEach(([t, w]) => mesh.vertex(at(t, w), normal, 0.35 + 0.5 * t, PART.stem, t));
    mesh.tri(base, base + 2, base + 3);
    mesh.tri(base, base + 3, base + 1);
    mesh.tri(base + 2, base + 4, base + 3);
}

/** Acumula vértices y triángulos; `build` los devuelve en arrays tipados (datos RGBA en bytes, alfa 255). */
function meshBuilder() {
    const positions = [], normals = [], data = [], indices = [];
    return {
        count: () => positions.length / 3,
        vertex(p, n, occlusion, part, gradient) {
            positions.push(...p);
            normals.push(...n);
            data.push(Math.round(occlusion * 255), part, Math.round(Math.min(Math.max(gradient, 0), 1) * 255), 255);
        },
        tri(a, b, c) {
            indices.push(a, b, c);
        },
        build: () => ({
            positions: Float32Array.from(positions),
            normals: Float32Array.from(normals),
            data: Uint8Array.from(data),
            indices: Uint32Array.from(indices),
        }),
    };
}

const add = (a, b) => [a[0] + b[0], a[1] + b[1], a[2] + b[2]];
const sub = (a, b) => [a[0] - b[0], a[1] - b[1], a[2] - b[2]];
const scale = (a, s) => [a[0] * s, a[1] * s, a[2] * s];
const cross = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
const normalize = (a) => scale(a, 1 / (Math.hypot(...a) || 1));
const round = (n) => Math.round(n * 1000) / 1000;

/** Dos vectores unitarios perpendiculares a `direction` (y entre sí). */
function frame(direction) {
    const side = normalize(cross(direction, Math.abs(direction[1]) > 0.9 ? [1, 0, 0] : [0, 1, 0]));
    return [side, normalize(cross(side, direction))];
}

/**
 * La normal llevada hacia arriba: pétalos, hojas y tallos son láminas que se ven por las dos caras; con normales que miran
 * al cielo se iluminan como el suelo de alrededor y no salen negras a contraluz (como las briznas del pasto).
 */
function upward(normal) {
    const n = normal[1] < 0 ? scale(normal, -1) : normal;
    return normalize([n[0] * 0.5, n[1] * 0.5 + 0.8, n[2] * 0.5]);
}
