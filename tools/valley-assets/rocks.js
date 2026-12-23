/**
 * Las rocas del valle, esculpidas por código: las agujas (anillos de columnas de roca fundidas alrededor del hueco de su
 * cristal, con estratos, grietas y un talud de derrubios en la base), las piedras sueltas (bloques con caras de fractura) y
 * los grupos de piedrecitas del primer plano (cantos rodados). Cada una es una función de
 * densidad (sdf.js) que surface nets convierte en malla. En los colores de los vértices no van colores, sino datos que el
 * juego convierte con la paleta (frontend/Games/Valley/model-colors.js):
 *
 * - rojo: oclusión ambiental (1 a cielo abierto, 0 tapado), calculada contra la roca y el suelo;
 * - verde: el tono del estrato (las capas de roca, horizontales y comunes a todas las columnas de una aguja);
 * - azul: una variación suave, para que la roca no sea uniforme.
 *
 * Unidades: metros. El suelo es y = 0: lo de debajo queda enterrado (cubre las laderas). Se prueba en Node
 * (tests/frontend/valley-rocks.test.mjs).
 */
import { fbm3, hash2, seededRandom, smoothstep, valueNoise3 } from '../../frontend/Games/Valley/noise.js';
import { ellipsoid, plane, prism, smoothMin } from './sdf.js';
import { gradientNormals, surfaceNets } from './surface-nets.js';
import { vertexOcclusion } from './occlusion.js';

/** Alto de cada estrato, en metros. */
const LAYER_HEIGHT = 1.6;

/**
 * La receta de una aguja: un anillo de columnas que abraza un hueco hexagonal, donde va el cristal (como en la imagen de
 * referencia: el cristal nace entre las rocas, no encima). Las columnas que tocan el hueco son las más altas y dentadas;
 * otras más bajas, por fuera, dan masa al racimo. El hueco tiene un suelo de roca a la altura del talud, donde empieza el
 * cristal con la base escondida. Devuelve la densidad, la caja donde buscarla y el encaje (`socket`: radio y suelo, con
 * centro en el eje). Mismo `seed`, misma aguja.
 */
export function spireRecipe(seed) {
    const random = seededRandom(seed);
    const height = 28 + random() * 8;
    const socket = { radius: 3.6 + random() * 0.6, floor: 0 };
    const talus = { radius: 10 + random() * 1.5, height: 3.5 + random() * 2 };
    socket.floor = round(talus.height * 0.6);

    const columns = [];
    // El anillo interior: columnas anchas pegadas al hueco, sin apenas huecos entre ellas, con dos casi tan altas como la
    // aguja en lados opuestos.
    const inner = 10 + Math.floor(random() * 4);
    const tallest = Math.floor(random() * inner);
    for (let i = 0; i < inner; i++) {
        const angle = (i / inner) * Math.PI * 2 + (random() - 0.5) * 0.3;
        const apothem = 1.7 + random() * 1.1;
        const distance = socket.radius + apothem * 0.7;
        const tall = i === tallest || i === (tallest + Math.floor(inner / 2)) % inner;
        const cx = Math.cos(angle) * distance, cz = Math.sin(angle) * distance;
        columns.push({
            cx, cz, sides: 5 + Math.floor(random() * 3), apothem, angle: random() * Math.PI, taper: 0.25 + random() * 0.3,
            lean: [cx * 0.006, cz * 0.006], height: height * (tall ? 0.85 + random() * 0.15 : 0.35 + random() * 0.45),
            capSlope: [(random() - 0.5) * 1.2, (random() - 0.5) * 1.2], depth: 6,
        });
    }
    // El segundo anillo, de media altura e inclinado hacia fuera: la masa escalonada del racimo.
    const outer = 6 + Math.floor(random() * 3);
    for (let i = 0; i < outer; i++) {
        const angle = (i / outer) * Math.PI * 2 + random() * 0.7;
        const distance = socket.radius + 3.8 + random() * 1.8;
        const cx = Math.cos(angle) * distance, cz = Math.sin(angle) * distance;
        columns.push({
            cx, cz, sides: 5 + Math.floor(random() * 3), apothem: 1.5 + random() * 1.1, angle: random() * Math.PI,
            taper: 0.25 + random() * 0.3, lean: [cx * 0.012, cz * 0.012], height: height * (0.2 + random() * 0.35),
            capSlope: [(random() - 0.5) * 1.2, (random() - 0.5) * 1.2], depth: 6,
        });
    }
    const layerSeed = seed % 100000;

    function layerTone(y, x, z) {
        // Los estratos ondulan un poco (no son planos perfectos), y cada uno tiene su tono y su saliente.
        const layer = (y + (valueNoise3(x * 0.08, y * 0.02, z * 0.08, layerSeed) - 0.5) * 2.2) / LAYER_HEIGHT;
        const index = Math.floor(layer);
        const blend = smoothstep(0.8, 1, layer - index);
        const tone = (i) => hash2(i, 7, layerSeed);
        return tone(index) * (1 - blend) + tone(index + 1) * blend;
    }

    function density(x, y, z) {
        let d = Infinity;
        for (const column of columns) d = smoothMin(d, prism(x, y, z, column), 0.45);
        // El talud: un cono bajo y ancho de derrubios, fundido con las columnas.
        const r = Math.hypot(x, z);
        const cone = Math.max((r / talus.radius + y / talus.height - 1) * Math.min(talus.radius, talus.height) * 0.7, -y - 6);
        d = smoothMin(d, cone + (fbm3(x * 0.35, y * 0.35, z * 0.35, { octaves: 3, seed: seed + 5 }) - 0.5) * 2.4, 2);
        // Estratos: unas capas sobresalen y otras se hunden (los escalones que se ven en la roca).
        d += (layerTone(y, x, z) - 0.5) * 0.75;
        // Grietas verticales: crestas de un ruido estirado a lo alto.
        const ridge = 1 - Math.abs(2 * fbm3(x * 0.45, y * 0.06, z * 0.45, { octaves: 3, seed: seed + 9 }) - 1);
        d += smoothstep(0.86, 0.98, ridge) * 0.5;
        // Erosión: un ruido estirado a lo alto que dobla las columnas sin borrar sus caras planas, y uno fino que pica.
        d += (fbm3(x * 0.2, y * 0.06, z * 0.2, { octaves: 3, seed: seed + 3 }) - 0.5) * 0.7;
        d += (valueNoise3(x * 1.3, y * 1.3, z * 1.3, seed + 11) - 0.5) * 0.15;
        // El hueco del cristal, al final y sin ruido: la roca no lo invade nunca. Por debajo del suelo, roca maciza.
        const hole = Math.min(socket.radius + 0.15 - r, y - socket.floor);
        return Math.max(d, hole);
    }

    const reach = Math.max(...columns.map((c) => Math.hypot(c.cx, c.cz) + c.apothem + c.height * 0.02), talus.radius) + 1.5;
    return {
        density,
        bounds: { min: [-reach - 1, -5, -reach - 1], max: [reach + 1, height + 3, reach + 1] },
        extras: { socket: { center: [0, 0], radius: round(socket.radius), floor: socket.floor } },
        tone: (x, y, z) => layerTone(y, x, z),
        variation: (x, y, z) => fbm3(x * 0.05, y * 0.05, z * 0.05, { octaves: 2, seed: seed + 21 }),
    };
}

/**
 * La receta de una piedra suelta, de 1 m de radio aproximado: un elipsoide (cada piedra con sus proporciones) al que unos
 * cortes planos dejan caras de fractura, más algo de erosión. Se apoya en y = 0 tras hundirse `sink` metros.
 */
export function boulderRecipe(seed) {
    const random = seededRandom(seed);
    const rx = 0.85 + random() * 0.35, ry = 0.45 + random() * 0.45, rz = 0.75 + random() * 0.35;
    const cuts = [];
    for (let i = 0, count = 6 + Math.floor(random() * 5); i < count; i++) {
        const theta = random() * Math.PI * 2;
        const phi = Math.acos(random() * 1.6 - 0.6); // pocos cortes por debajo: la base queda enterrada
        const n = [Math.sin(phi) * Math.cos(theta), Math.cos(phi), Math.sin(phi) * Math.sin(theta)];
        cuts.push({ n, offset: (0.55 + random() * 0.35) * Math.hypot(n[0] * rx, n[1] * ry, n[2] * rz) });
    }
    const sink = ry * 0.35;
    function density(x, y, z) {
        // Centrada en (0, ry - sink, 0): el suelo (y = 0) corta la parte que va enterrada.
        const cy = y - (ry - sink);
        let d = ellipsoid(x, cy, z, rx, ry, rz);
        for (const { n, offset } of cuts) d = Math.max(d, plane(x, cy, z, n, offset));
        d += (fbm3(x * 1.6, cy * 1.6, z * 1.6, { octaves: 3, seed: seed + 3 }) - 0.5) * 0.18;
        d += (valueNoise3(x * 6, cy * 6, z * 6, seed + 5) - 0.5) * 0.03;
        return d;
    }
    return {
        density,
        bounds: { min: [-rx - 0.3, -sink - 0.3, -rz - 0.3], max: [rx + 0.3, 2 * ry - sink + 0.3, rz + 0.3] },
        tone: (x, y, z) => fbm3(x * 0.9 + 4, y * 2.5, z * 0.9, { octaves: 2, seed: seed + 7 }),
        variation: (x, y, z) => fbm3(x * 0.6, y * 0.6, z * 0.6, { octaves: 2, seed: seed + 9 }),
    };
}

/**
 * La receta de un grupo de piedrecitas: de 3 a 6 cantos rodados (elipsoides aplastados y girados, sin caras de fractura:
 * los ha pulido el agua) medio enterrados, el mayor en medio y los otros alrededor, que no se funden entre sí. Cada canto
 * tiene su tono, para que el grupo no parezca de una pieza. Mide unos 0,6 m de ancho; el juego lo escala.
 */
export function pebbleRecipe(seed) {
    const random = seededRandom(seed);
    const pebbles = [];
    const count = 3 + Math.floor(random() * 4);
    for (let i = 0; i < count; i++) {
        const big = i === 0;
        const rx = big ? 0.13 + random() * 0.05 : 0.05 + random() * 0.07;
        const angle = random() * Math.PI * 2;
        const distance = big ? 0 : 0.12 + random() * 0.16;
        pebbles.push({
            x: Math.cos(angle) * distance, z: Math.sin(angle) * distance,
            rx, ry: rx * (0.45 + random() * 0.25), rz: rx * (0.6 + random() * 0.3),
            yaw: random() * Math.PI, tone: 0.15 + random() * 0.75,
        });
    }
    // El canto cuya superficie queda más cerca del punto (para los datos de cada vértice).
    const nearest = (x, y, z) => {
        let best = null, bestD = Infinity;
        for (const p of pebbles) {
            const d = pebbleDensity(p, x, y, z);
            if (d < bestD) { bestD = d; best = p; }
        }
        return best;
    };
    function density(x, y, z) {
        let d = Infinity;
        for (const p of pebbles) d = Math.min(d, pebbleDensity(p, x, y, z));
        return d + (valueNoise3(x * 30, y * 30, z * 30, seed + 5) - 0.5) * 0.006;
    }
    const reach = Math.max(...pebbles.map((p) => Math.hypot(p.x, p.z) + p.rx)) + 0.04;
    return {
        density,
        bounds: { min: [-reach, -0.1, -reach], max: [reach, 0.2, reach] },
        tone: (x, y, z) => nearest(x, y, z).tone,
        variation: (x, y, z) => fbm3(x * 12, y * 12, z * 12, { octaves: 2, seed: seed + 9 }),
    };
}

/** Un canto rodado: el elipsoide girado `yaw` alrededor de la vertical, hundido un 35 % de su alto. */
function pebbleDensity(p, x, y, z) {
    const dx = x - p.x, dz = z - p.z;
    const c = Math.cos(p.yaw), s = Math.sin(p.yaw);
    return ellipsoid(dx * c - dz * s, y - p.ry * 0.65, dx * s + dz * c, p.rx, p.ry, p.rz);
}

/**
 * La malla de una receta con sus datos por vértice. `cell` es el tamaño del detalle en metros. Devuelve las posiciones,
 * normales, índices, los datos en bytes (RGBA: oclusión, estrato, variación, 255) y lo que el juego necesita saber:
 * `footprint` (el radio que ocupa a ras de suelo), `height` y los `extras` de la receta (el encaje del cristal).
 */
export function buildRock(recipe, cell, { occlusionRays = 32 } = {}) {
    const { density, bounds } = recipe;
    const cells = [0, 1, 2].map((a) => Math.ceil((bounds.max[a] - bounds.min[a]) / cell));
    const { positions, indices } = surfaceNets(density, bounds, cells);
    const normals = gradientNormals(density, positions, cell * 0.5);

    // Lo que tapa el cielo: la roca y el suelo (y < 0). La escala de los rayos sigue al tamaño de la pieza.
    const solid = (x, y, z) => Math.min(density(x, y, z), y);
    const size = Math.max(...[0, 1, 2].map((a) => bounds.max[a] - bounds.min[a]));
    const scale = Math.min(1, size / 12);
    const occlusion = vertexOcclusion(solid, positions, normals, {
        rays: occlusionRays, distances: [0.3, 0.7, 1.4, 2.6, 4.5].map((d) => Math.max(d * scale, cell * 0.75)),
    });

    const data = new Uint8Array((positions.length / 3) * 4);
    let footprint = 0;
    for (let v = 0; v < positions.length / 3; v++) {
        const x = positions[3 * v], y = positions[3 * v + 1], z = positions[3 * v + 2];
        data[4 * v] = Math.round(occlusion[v] * 255);
        data[4 * v + 1] = Math.round(Math.min(Math.max(recipe.tone(x, y, z), 0), 1) * 255);
        data[4 * v + 2] = Math.round(Math.min(Math.max(recipe.variation(x, y, z), 0), 1) * 255);
        data[4 * v + 3] = 255;
        if (y > 0) footprint = Math.max(footprint, Math.hypot(x, z));
    }

    const extras = { footprint: round(footprint), ...recipe.extras };
    let top = 0;
    for (let v = 1; v < positions.length; v += 3) top = Math.max(top, positions[v]);
    extras.height = round(top);
    return { positions, normals, indices, data, extras };
}

const round = (n) => Math.round(n * 1000) / 1000;
