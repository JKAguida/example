/**
 * Surface nets: convierte un volumen (una función de densidad en 3D) en una malla de triángulos. Es la forma de esculpir
 * por código: una roca es una función que da negativo dentro y positivo fuera, y la malla es la superficie donde vale 0.
 *
 * Cómo funciona: se muestrea la función en una rejilla. Cada celda cuyas esquinas cambian de signo lleva un vértice, en el
 * promedio de los puntos donde sus aristas cruzan el 0. Cada arista de la rejilla que cruza el 0 da un cuadrilátero que
 * une los vértices de las cuatro celdas que la rodean. Más sencillo que marching cubes (sin tablas de casos) y con mallas
 * más regulares. Se prueba en Node (tests/frontend/valley-assets.test.mjs).
 */

/**
 * La malla de la superficie density(x, y, z) = 0, con dentro donde es negativa.
 *
 * - bounds: { min: [x, y, z], max: [x, y, z] }, la caja donde se busca. La función tiene que ser positiva en el borde de la
 *   caja, o la malla queda abierta por ahí.
 * - cells: celdas por eje (un número, o [nx, ny, nz]); el tamaño del detalle es (max - min) / cells.
 *
 * Devuelve { positions: Float32Array, indices: Uint32Array }, con los triángulos en sentido antihorario visto desde
 * fuera (la cara de delante en glTF).
 */
export function surfaceNets(density, { min, max }, cells) {
    const n = Array.isArray(cells) ? cells : [cells, cells, cells];
    const step = [0, 1, 2].map((a) => (max[a] - min[a]) / n[a]);
    const px = n[0] + 1, py = n[1] + 1, pz = n[2] + 1;

    // Muestras en los puntos de la rejilla.
    const samples = new Float32Array(px * py * pz);
    const at = (i, j, k) => i + px * (j + py * k);
    for (let k = 0; k < pz; k++) {
        for (let j = 0; j < py; j++) {
            for (let i = 0; i < px; i++) {
                samples[at(i, j, k)] = density(min[0] + i * step[0], min[1] + j * step[1], min[2] + k * step[2]);
            }
        }
    }

    // Un vértice por celda que cruza la superficie.
    const cellVertex = new Int32Array(n[0] * n[1] * n[2]).fill(-1);
    const cellAt = (i, j, k) => i + n[0] * (j + n[1] * k);
    const positions = [];
    const CORNERS = [[0, 0, 0], [1, 0, 0], [0, 1, 0], [1, 1, 0], [0, 0, 1], [1, 0, 1], [0, 1, 1], [1, 1, 1]];
    const EDGES = [[0, 1], [2, 3], [4, 5], [6, 7], [0, 2], [1, 3], [4, 6], [5, 7], [0, 4], [1, 5], [2, 6], [3, 7]];
    const values = new Float32Array(8);
    for (let k = 0; k < n[2]; k++) {
        for (let j = 0; j < n[1]; j++) {
            for (let i = 0; i < n[0]; i++) {
                let inside = 0;
                for (let c = 0; c < 8; c++) {
                    values[c] = samples[at(i + CORNERS[c][0], j + CORNERS[c][1], k + CORNERS[c][2])];
                    if (values[c] < 0) inside++;
                }
                if (inside === 0 || inside === 8) continue;
                let sx = 0, sy = 0, sz = 0, crossings = 0;
                for (const [a, b] of EDGES) {
                    if ((values[a] < 0) === (values[b] < 0)) continue;
                    const t = values[a] / (values[a] - values[b]);
                    sx += CORNERS[a][0] + t * (CORNERS[b][0] - CORNERS[a][0]);
                    sy += CORNERS[a][1] + t * (CORNERS[b][1] - CORNERS[a][1]);
                    sz += CORNERS[a][2] + t * (CORNERS[b][2] - CORNERS[a][2]);
                    crossings++;
                }
                cellVertex[cellAt(i, j, k)] = positions.length / 3;
                positions.push(
                    min[0] + (i + sx / crossings) * step[0],
                    min[1] + (j + sy / crossings) * step[1],
                    min[2] + (k + sz / crossings) * step[2],
                );
            }
        }
    }

    // Un cuadrilátero por arista de la rejilla que cruza la superficie (las del borde de la caja no tienen cuatro celdas).
    const indices = [];
    const vertex = (i, j, k) => cellVertex[cellAt(i, j, k)];
    // outwardPositive: la superficie mira hacia el sentido positivo del eje (el punto de la arista con menor índice está dentro).
    function quad(a, b, c, d, outwardPositive) {
        // Antihorario visto desde fuera; se parte por la diagonal más corta (triángulos menos alargados).
        const [v0, v1, v2, v3] = outwardPositive ? [a, b, c, d] : [a, d, c, b];
        const dist = (p, q) => Math.hypot(
            positions[3 * p] - positions[3 * q], positions[3 * p + 1] - positions[3 * q + 1], positions[3 * p + 2] - positions[3 * q + 2]);
        if (dist(v0, v2) <= dist(v1, v3)) indices.push(v0, v1, v2, v0, v2, v3);
        else indices.push(v0, v1, v3, v1, v2, v3);
    }
    for (let k = 0; k < pz; k++) {
        for (let j = 0; j < py; j++) {
            for (let i = 0; i < px; i++) {
                const inside = samples[at(i, j, k)] < 0;
                // Arista en x: la rodean las celdas (i, j-1..j, k-1..k).
                if (i < n[0] && j > 0 && k > 0 && j < n[1] && k < n[2] && inside !== (samples[at(i + 1, j, k)] < 0)) {
                    quad(vertex(i, j, k), vertex(i, j - 1, k), vertex(i, j - 1, k - 1), vertex(i, j, k - 1), inside);
                }
                // Arista en y: celdas (i-1..i, j, k-1..k).
                if (j < n[1] && i > 0 && k > 0 && i < n[0] && k < n[2] && inside !== (samples[at(i, j + 1, k)] < 0)) {
                    quad(vertex(i, j, k), vertex(i, j, k - 1), vertex(i - 1, j, k - 1), vertex(i - 1, j, k), inside);
                }
                // Arista en z: celdas (i-1..i, j-1..j, k).
                if (k < n[2] && i > 0 && j > 0 && i < n[0] && j < n[1] && inside !== (samples[at(i, j, k + 1)] < 0)) {
                    quad(vertex(i, j, k), vertex(i - 1, j, k), vertex(i - 1, j - 1, k), vertex(i, j - 1, k), inside);
                }
            }
        }
    }
    return { positions: Float32Array.from(positions), indices: Uint32Array.from(indices) };
}

/**
 * Normales suaves a partir del gradiente de la densidad (diferencias centrales): apuntan hacia donde la función crece, o
 * sea, hacia fuera. `h` es el paso de la derivada; con la mitad del tamaño de celda sale bien.
 */
export function gradientNormals(density, positions, h) {
    const normals = new Float32Array(positions.length);
    for (let v = 0; v < positions.length; v += 3) {
        const [x, y, z] = [positions[v], positions[v + 1], positions[v + 2]];
        const gx = density(x + h, y, z) - density(x - h, y, z);
        const gy = density(x, y + h, z) - density(x, y - h, z);
        const gz = density(x, y, z + h) - density(x, y, z - h);
        const length = Math.hypot(gx, gy, gz) || 1;
        normals[v] = gx / length;
        normals[v + 1] = gy / length;
        normals[v + 2] = gz / length;
    }
    return normals;
}
