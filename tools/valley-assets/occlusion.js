/**
 * Oclusión ambiental por vértice: cuánto cielo ve cada punto de la superficie. Desde cada vértice se lanzan rayos por la
 * semiesfera que mira hacia fuera; un rayo que entra en la roca (o en el suelo) a poca distancia está tapado. Las grietas,
 * las juntas entre columnas y la base contra el suelo quedan más oscuras, y eso es lo que da profundidad a la roca sin
 * mapas horneados. Puro: se prueba en Node (tests/frontend/valley-rocks.test.mjs).
 */

/** Direcciones repartidas por igual sobre la esfera (espiral de Fibonacci), las mismas para todos los vértices. */
export function sphereDirections(count) {
    const directions = [];
    const golden = Math.PI * (3 - Math.sqrt(5));
    for (let i = 0; i < count; i++) {
        const y = 1 - (2 * (i + 0.5)) / count;
        const r = Math.sqrt(1 - y * y);
        directions.push([Math.cos(golden * i) * r, y, Math.sin(golden * i) * r]);
    }
    return directions;
}

/**
 * Un valor por vértice en [0, 1]: 1 es a cielo abierto, 0 tapado del todo.
 *
 * - solid(x, y, z): negativo dentro de lo que tapa (la roca y, si se quiere, el suelo).
 * - distances: los puntos de cada rayo donde se mira, en metros (el primero, ya separado de la superficie).
 * Cada rayo pesa según lo que mira hacia fuera (el coseno con la normal), como la luz difusa del cielo.
 */
export function vertexOcclusion(solid, positions, normals, { distances = [0.3, 0.7, 1.4, 2.6, 4.5], rays = 32 } = {}) {
    const directions = sphereDirections(rays);
    const result = new Float32Array(positions.length / 3);
    for (let v = 0; v < result.length; v++) {
        const px = positions[3 * v], py = positions[3 * v + 1], pz = positions[3 * v + 2];
        const nx = normals[3 * v], ny = normals[3 * v + 1], nz = normals[3 * v + 2];
        let open = 0, total = 0;
        for (const [dx, dy, dz] of directions) {
            const facing = dx * nx + dy * ny + dz * nz;
            if (facing < 0.2) continue; // rasantes: tocarían la propia superficie
            total += facing;
            let blocked = false;
            for (const t of distances) {
                if (solid(px + dx * t, py + dy * t, pz + dz * t) < 0) { blocked = true; break; }
            }
            if (!blocked) open += facing;
        }
        result[v] = total > 0 ? open / total : 1;
    }
    return result;
}
