/**
 * Los cristales de las agujas, generados por código: un prisma hexagonal largo y estrecho, de caras algo desiguales, con
 * estrías verticales y la punta cortada por una cara grande inclinada (como en la imagen de referencia), no una pirámide
 * centrada. Es una sola malla cerrada: el cristal de antes eran tres cilindros apilados, cada uno con sus tapas, y como es
 * translúcido las tapas de dentro se veían como bandas (la punta parecía "empalmada").
 *
 * Geometría:
 * - el anillo: seis esquinas a ángulos y radios algo desiguales; cada cara se parte en STRIPS franjas, y los puntos entre
 *   franjas se hunden un poco hacia el eje (estrías: con caras planas, cada franja recibe la luz distinta);
 * - el cuerpo: el anillo a y = 0 (la base, escondida en el encaje de la roca) y a la altura donde empieza la punta;
 * - la punta: dos vértices muy juntos (una arista corta, el filo), desplazados del eje hacia un lado y a distinta altura.
 *   Cada punto del anillo se une al vértice de su lado: del lado contrario al desplazamiento sale la cara grande y
 *   tendida; del otro, caras cortas y empinadas;
 * - la base: un abanico hasta el centro (no se ve, pero cierra la malla).
 *
 * Caras planas: cada triángulo lleva sus propios vértices y su normal (las facetas se ven). En los colores de los vértices
 * van datos, no colores (los pinta el juego, frontend/Games/Valley/crystals.js): rojo, la altura dentro del cristal (0 en la
 * base, 1 en lo más alto); verde, el tono de la franja; azul, 0 en el cuerpo y 255 en la punta.
 *
 * Unidades: radio 1 (las esquinas, de media), la base en y = 0; el juego lo escala al encaje de cada aguja. Se prueba en
 * Node (tests/frontend/valley-crystals.test.mjs).
 */
import { seededRandom } from '../../frontend/Games/Valley/noise.js';

/** Franjas por cara del hexágono. */
export const STRIPS = 4;

/** Un cristal: { mesh: { positions, normals, indices, data }, extras: { height } }. Misma semilla, mismo cristal. */
export function crystalModel(seed) {
    const random = seededRandom(seed);
    const between = (a, b) => a + random() * (b - a);

    // Alto del cuerpo y de la punta, en radios: unas 15 veces el radio en total, como el cristal de la imagen.
    const body = between(11.5, 13);
    const tip = between(2, 2.6);

    // El anillo: esquinas desiguales y, entre ellas, los puntos de las estrías.
    const corners = Array.from({ length: 6 }, (_, k) => {
        const angle = (k * Math.PI) / 3 + between(-0.1, 0.1);
        const radius = between(0.9, 1.06);
        return [Math.cos(angle) * radius, Math.sin(angle) * radius];
    });
    const ring = [];
    const tones = []; // el tono de la franja que empieza en cada punto del anillo
    for (let k = 0; k < 6; k++) {
        const [ax, az] = corners[k];
        const [bx, bz] = corners[(k + 1) % 6];
        for (let s = 0; s < STRIPS; s++) {
            const t = s / STRIPS;
            let x = ax + (bx - ax) * t, z = az + (bz - az) * t;
            if (s > 0) {
                const sink = 1 - between(0.01, 0.045);
                x *= sink;
                z *= sink;
            }
            ring.push([x, z]);
            tones.push(between(0.55, 1));
        }
    }

    // El filo de la punta: desplazado del eje hacia `lean`, con un vértice algo más alto que el otro.
    const lean = between(0, Math.PI * 2);
    const offset = between(0.3, 0.45);
    const across = [-Math.sin(lean), Math.cos(lean)];
    const edge = between(0.12, 0.22);
    const center = [Math.cos(lean) * offset, Math.sin(lean) * offset];
    const apex = [
        [center[0] - across[0] * edge, body + tip, center[1] - across[1] * edge],
        [center[0] + across[0] * edge, body + tip - between(0.15, 0.35), center[1] + across[1] * edge],
    ];
    const height = body + tip;
    const side = ([x, z]) => ((x - center[0]) * across[0] + (z - center[1]) * across[1] < 0 ? 0 : 1);

    const positions = [], normals = [], data = [], indices = [];
    // Un triángulo con sus propios vértices y su normal; `tone` y `top` van a los datos de sus tres vértices.
    const triangle = (a, b, c, tone, top) => {
        const u = [b[0] - a[0], b[1] - a[1], b[2] - a[2]];
        const v = [c[0] - a[0], c[1] - a[1], c[2] - a[2]];
        const n = [u[1] * v[2] - u[2] * v[1], u[2] * v[0] - u[0] * v[2], u[0] * v[1] - u[1] * v[0]];
        const length = Math.hypot(...n);
        if (length < 1e-9) return; // degenerado: no aporta nada
        for (const p of [a, b, c]) {
            indices.push(positions.length / 3);
            positions.push(...p);
            normals.push(n[0] / length, n[1] / length, n[2] / length);
            data.push(Math.round((p[1] / height) * 255), Math.round(tone * 255), top ? 255 : 0, 255);
        }
    };

    // Sentido antihorario visto desde fuera (glTF). El anillo va de menor a mayor ángulo en el plano xz: visto desde
    // arriba (+y), con x a la derecha y z hacia abajo, eso es el sentido horario; por eso el orden de los triángulos.
    const n = ring.length;
    for (let i = 0; i < n; i++) {
        const [x0, z0] = ring[i];
        const [x1, z1] = ring[(i + 1) % n];
        const b0 = [x0, 0, z0], b1 = [x1, 0, z1], t0 = [x0, body, z0], t1 = [x1, body, z1];
        // El cuerpo: un rectángulo por franja.
        triangle(b0, t0, t1, tones[i], false);
        triangle(b0, t1, b1, tones[i], false);
        // La base: abanico hasta el centro.
        triangle(b0, b1, [0, 0, 0], 0.5, false);
        // La punta: cada tramo del anillo sube a su vértice; donde el anillo cambia de lado, un cuadrilátero hasta la arista.
        const s0 = side(ring[i]), s1 = side(ring[(i + 1) % n]);
        const tipTone = tones[i] * 0.5 + 0.5;
        if (s0 === s1) {
            triangle(t0, apex[s0], t1, tipTone, true);
        } else {
            triangle(t0, apex[s0], apex[s1], tipTone, true);
            triangle(t0, apex[s1], t1, tipTone, true);
        }
    }

    return {
        mesh: {
            positions: Float32Array.from(positions),
            normals: Float32Array.from(normals),
            indices: Uint32Array.from(indices),
            data: Uint8Array.from(data),
        },
        extras: { height: Math.round(height * 1000) / 1000 },
    };
}
