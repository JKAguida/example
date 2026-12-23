/**
 * Los pinos detallados del valle, generados por código: un tronco algo curvo con corteza, verticilos de ramas (cada piso,
 * varias ramas que salen a la vez) cada vez más cortas hacia arriba, y en cada rama "tarjetas" de agujas cruzadas: planos
 * con una textura de ramitas con transparencia recortada, el truco habitual del follaje en tiempo real. La silueta sigue
 * la de los conos de lejos (frontend/Games/Valley/pines.js) para que el cambio de uno a otro no salte a la vista.
 *
 * Como en las rocas, en los colores de los vértices van datos, no colores (rojo: oclusión; verde: tono), y el juego los
 * pinta con la paleta. La textura de agujas es gris con transparencia: también una máscara, no un color.
 * Unidades: metros, el pie del tronco en el origen. Se prueba en Node (tests/frontend/valley-pines.test.mjs).
 */
import { seededRandom, valueNoise } from '../../frontend/Games/Valley/noise.js';

/** La textura de agujas: una ramita que va de izquierda (u = 0, donde se une a la rama) a derecha (u = 1, la punta). */
export const NEEDLE_TEXTURE = { width: 256, height: 128 };

/**
 * Píxeles RGBA de la textura de agujas: un tallo con ramitas laterales, todo cubierto de agujas cortas inclinadas hacia
 * la punta. Gris (cada aguja con su brillo) y alfa con borde suavizado; fuera de las agujas, transparente.
 */
export function needleTexturePixels({ width, height } = NEEDLE_TEXTURE, seed = 5) {
    const random = seededRandom(seed);
    const lum = new Float32Array(width * height);
    const alpha = new Float32Array(width * height);

    // Un trazo con borde suavizado: cada píxel se queda con el trazo más opaco que lo cubre.
    function stroke(x0, y0, x1, y1, halfWidth, brightness) {
        const minX = Math.max(0, Math.floor(Math.min(x0, x1) - halfWidth - 1));
        const maxX = Math.min(width - 1, Math.ceil(Math.max(x0, x1) + halfWidth + 1));
        const minY = Math.max(0, Math.floor(Math.min(y0, y1) - halfWidth - 1));
        const maxY = Math.min(height - 1, Math.ceil(Math.max(y0, y1) + halfWidth + 1));
        const dx = x1 - x0, dy = y1 - y0, length2 = dx * dx + dy * dy || 1;
        for (let y = minY; y <= maxY; y++) {
            for (let x = minX; x <= maxX; x++) {
                const t = Math.min(Math.max(((x + 0.5 - x0) * dx + (y + 0.5 - y0) * dy) / length2, 0), 1);
                const d = Math.hypot(x + 0.5 - (x0 + t * dx), y + 0.5 - (y0 + t * dy));
                const a = Math.min(Math.max(halfWidth + 0.5 - d, 0), 1);
                const i = y * width + x;
                if (a > alpha[i]) {
                    alpha[i] = a;
                    lum[i] = brightness;
                }
            }
        }
    }

    // Agujas a los dos lados de un tallo, inclinadas hacia su punta, más cortas cerca de ella.
    function needles(points, spread) {
        for (let k = 0; k < points.length - 1; k += 1) {
            const [x, y] = points[k];
            const [nx, ny] = points[k + 1];
            const along = Math.atan2(ny - y, nx - x);
            const tip = 1 - k / points.length;
            for (const side of [-1, 1]) {
                const angle = along + side * (0.9 + random() * 0.35);
                const length = spread * (0.55 + 0.45 * tip) * (0.8 + random() * 0.4);
                stroke(x, y, x + Math.cos(angle) * length, y + Math.sin(angle) * length, 0.8, 0.7 + random() * 0.3);
            }
        }
    }

    // El tallo principal, algo curvo, de izquierda a derecha por el centro.
    const stem = [];
    for (let x = 4; x <= width - 6; x += 2) stem.push([x, height / 2 + Math.sin((x / width) * Math.PI) * 6]);
    // Ramitas laterales alternas, hacia la punta, más cortas cuanto más cerca de ella.
    let up = random() < 0.5;
    for (let k = 8; k < stem.length - 6; k += 5 + Math.floor(random() * 3)) {
        const [x, y] = stem[k];
        const t = k / stem.length;
        const angle = (up ? -1 : 1) * (0.55 + random() * 0.3);
        const length = (height * 0.42) * (1 - t * 0.6);
        const twig = [];
        for (let s = 0; s <= length; s += 2) twig.push([x + Math.cos(angle) * s, y + Math.sin(angle) * s]);
        for (let s = 0; s < twig.length - 1; s++) stroke(twig[s][0], twig[s][1], twig[s + 1][0], twig[s + 1][1], 0.9, 0.45);
        needles(twig, 11);
        up = !up;
    }
    for (let s = 0; s < stem.length - 1; s++) stroke(stem[s][0], stem[s][1], stem[s + 1][0], stem[s + 1][1], 1.4, 0.4);
    needles(stem, 13);

    const pixels = new Uint8Array(width * height * 4);
    for (let i = 0; i < width * height; i++) {
        const g = Math.round(lum[i] * 255);
        pixels.set([g, g, g, Math.round(alpha[i] * 255)], i * 4);
    }
    return pixels;
}

/** El gris medio de la parte opaca de la textura: el juego lo compensa, como con las texturas de detalle. */
export function opaqueMean(pixels) {
    let sum = 0, count = 0;
    for (let i = 0; i < pixels.length; i += 4) {
        if (pixels[i + 3] < 128) continue;
        sum += pixels[i];
        count++;
    }
    return count > 0 ? sum / count / 255 : 1;
}

/**
 * Un pino: { trunk, needles, extras }. `trunk` y `needles` son mallas (positions, normals, indices, data y, en las
 * agujas, uvs) y `extras` lleva su altura y el radio de su copa. Mismo `seed`, mismo pino.
 */
export function pineModel(seed) {
    const random = seededRandom(seed);
    const height = 8.6 + random() * 0.8;
    const bend = [(random() - 0.5) * 0.5, (random() - 0.5) * 0.5];
    const axis = (y) => {
        const t = Math.max(y, 0) / height;
        return [bend[0] * t * t, y, bend[1] * t * t];
    };
    const trunk = meshBuilder();
    const needles = meshBuilder(true);
    const crownBottom = 1.3;

    // El tronco: anillos de 7 lados que adelgazan hacia la punta, con la corteza abollada por un ruido.
    const sides = 7;
    const rings = [];
    for (let y = -0.3; y <= height + 0.01; y += 0.45) rings.push(y);
    rings.forEach((y, i) => {
        const [cx, , cz] = axis(y);
        const radius = 0.24 * Math.pow(Math.max(1 - y / height, 0), 0.8) + 0.02;
        for (let j = 0; j <= sides; j++) {
            const a = (j / sides) * Math.PI * 2;
            const bark = 1 + (valueNoise(j % sides * 1.7, y * 1.4, seed) - 0.5) * 0.18;
            const nx = Math.cos(a), nz = Math.sin(a);
            const open = y < crownBottom ? 0.85 : 0.5; // bajo la copa, a la sombra de las ramas
            const streak = valueNoise((j % sides) * 2.3, y * 0.35, seed + 1);
            trunk.vertex([cx + nx * radius * bark, y, cz + nz * radius * bark], [nx, 0, nz], open, streak);
        }
        if (i === 0) return;
        const row = (i - 1) * (sides + 1), next = i * (sides + 1);
        for (let j = 0; j < sides; j++) trunk.quad(row + j, next + j, next + j + 1, row + j + 1);
    });

    // Los verticilos: un piso de ramas cada medio metro, más cortas hacia arriba (la silueta del cono).
    const crownRadius = (y) => 0.25 + 2 * Math.pow(Math.max(1 - (y - crownBottom) / (height - crownBottom), 0), 1.05);
    let whorl = 0;
    for (let y = crownBottom; y < height - 0.5; y += 0.5 + random() * 0.15, whorl++) {
        const t = (y - crownBottom) / (height - crownBottom);
        const count = 4 + Math.floor(random() * 3);
        const start = whorl * 2.4 + random();
        for (let b = 0; b < count; b++) {
            const heading = start + (b / count) * Math.PI * 2 + (random() - 0.5) * 0.4;
            const length = crownRadius(y) * (0.85 + random() * 0.3);
            const pitch = -0.3 + 0.65 * t + (random() - 0.5) * 0.15; // las de abajo caen, las de arriba suben
            const direction = [Math.cos(heading) * Math.cos(pitch), Math.sin(pitch), Math.sin(heading) * Math.cos(pitch)];
            const root = axis(y);
            const tone = 0.25 + random() * 0.5;
            branch(trunk, root, direction, length);
            foliage(needles, root, direction, length, { tone, t, axis, crownRadius, random });
        }
    }
    // La guía: tarjetas verticales cruzadas en la punta.
    const top = axis(height - 0.9);
    for (let k = 0; k < 3; k++) {
        card(needles, top, [0, 1, 0], horizontal(k * Math.PI / 3), 0.15, 1.15, 0.55, 0, { tone: 0.6, t: 1, axis, crownRadius, droop: 0 });
    }

    return {
        trunk: trunk.build(),
        needles: needles.build(),
        extras: { height: round(height), crown: round(crownRadius(crownBottom)) },
    };
}

/** Una rama: un tubo fino de 5 lados del tronco a la punta (se ve entre las tarjetas, sobre todo desde abajo). */
function branch(mesh, root, direction, length) {
    const side = normalize(cross(direction, [0, 1, 0]));
    const up = normalize(cross(side, direction));
    const sides = 5;
    const base = mesh.count();
    for (let r = 0; r < 2; r++) {
        const radius = r === 0 ? 0.045 * Math.sqrt(length) + 0.01 : 0.008;
        const center = add(root, scale(direction, r === 0 ? 0 : length * 0.95));
        for (let j = 0; j <= sides; j++) {
            const a = (j / sides) * Math.PI * 2;
            const normal = add(scale(side, Math.cos(a)), scale(up, Math.sin(a)));
            mesh.vertex(add(center, scale(normal, radius)), normal, 0.45, 0.3);
        }
    }
    for (let j = 0; j < sides; j++) mesh.quad(base + j, base + sides + 1 + j, base + sides + 1 + j + 1, base + j + 1);
}

/** Las tarjetas de una rama: 2 a 4, cruzadas alrededor de ella (desde cualquier lado se ve follaje). */
function foliage(mesh, root, direction, length, options) {
    const count = length > 1.2 ? 4 : length > 0.6 ? 3 : 2;
    const roll = options.random() * Math.PI;
    for (let k = 0; k < count; k++) {
        const side = rotateAround(normalize(cross(direction, [0, 1, 0])), direction, roll + (k / count) * Math.PI);
        card(mesh, root, direction, side, length * 0.08, length * 1.08, 0.5 + 0.35 * length, 0.15 * length, options);
    }
}

/**
 * Una tarjeta: un plano de `from` a `to` metros a lo largo de la rama, de `width` de ancho en la dirección `side`, que se
 * vence `droop` metros hacia la punta. u va a lo largo (0 en la rama), v a lo ancho. Normales hacia fuera de la copa.
 */
function card(mesh, root, direction, side, from, to, width, droop, { tone, t, axis, crownRadius }) {
    const base = mesh.count();
    const corners = [[from, 0], [to, 0], [to, 1], [from, 1]];
    for (const [along, across] of corners) {
        const sag = droop * (along / to) ** 2;
        const p = add(add(root, scale(direction, along)), scale(side, (across - 0.5) * width));
        p[1] -= sag;
        const center = axis(p[1]);
        const out = [p[0] - center[0], 0, p[2] - center[2]];
        const radial = Math.min(Math.hypot(out[0], out[2]) / (crownRadius(p[1]) + 0.1), 1);
        const normal = normalize([out[0], 0.6 + 0.4 * (1 - radial), out[2]]);
        // Más oscuro dentro de la copa y en los pisos de abajo; las puntas, más claras.
        const occlusion = (0.45 + 0.55 * radial) * (0.8 + 0.2 * t);
        mesh.vertex(p, normal, occlusion, Math.min(tone + 0.25 * radial, 1), [along / to, across]);
    }
    mesh.quad(base, base + 1, base + 2, base + 3);
}

/** Acumula vértices y triángulos; `build` los devuelve en arrays tipados (datos RGBA en bytes, alfa 255). */
function meshBuilder(withUvs = false) {
    const positions = [], normals = [], data = [], uvs = [], indices = [];
    return {
        count: () => positions.length / 3,
        vertex(p, n, occlusion, tone, uv = [0, 0]) {
            positions.push(...p);
            normals.push(...n);
            data.push(Math.round(occlusion * 255), Math.round(tone * 255), 0, 255);
            if (withUvs) uvs.push(...uv);
        },
        // Dos triángulos; a, b, c, d en sentido antihorario visto desde fuera.
        quad(a, b, c, d) {
            indices.push(a, b, c, a, c, d);
        },
        build() {
            const mesh = {
                positions: Float32Array.from(positions),
                normals: Float32Array.from(normals),
                data: Uint8Array.from(data),
                indices: Uint32Array.from(indices),
            };
            if (withUvs) mesh.uvs = Float32Array.from(uvs);
            return mesh;
        },
    };
}

const add = (a, b) => [a[0] + b[0], a[1] + b[1], a[2] + b[2]];
const scale = (a, s) => [a[0] * s, a[1] * s, a[2] * s];
const cross = (a, b) => [a[1] * b[2] - a[2] * b[1], a[2] * b[0] - a[0] * b[2], a[0] * b[1] - a[1] * b[0]];
const dot = (a, b) => a[0] * b[0] + a[1] * b[1] + a[2] * b[2];
const normalize = (a) => scale(a, 1 / (Math.hypot(...a) || 1));
const horizontal = (angle) => [Math.cos(angle), 0, Math.sin(angle)];
const round = (n) => Math.round(n * 1000) / 1000;

/** Gira v un ángulo alrededor del eje unitario k (fórmula de Rodrigues). */
function rotateAround(v, k, angle) {
    const c = Math.cos(angle), s = Math.sin(angle);
    return add(add(scale(v, c), scale(cross(k, v), s)), scale(k, dot(k, v) * (1 - c)));
}
