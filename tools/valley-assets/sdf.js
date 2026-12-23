/**
 * Piezas para esculpir con funciones de densidad (negativa dentro, positiva fuera, más o menos la distancia a la
 * superficie): prismas de roca, elipsoides, cortes planos y uniones suaves. Las combinan rocks.js y surface nets
 * (surface-nets.js) las convierte en malla. Puras: se prueban en Node (tests/frontend/valley-rocks.test.mjs).
 */

/** Unión suave de dos densidades: como min(a, b), pero redondeando la junta en un ancho k (las columnas se funden). */
export function smoothMin(a, b, k) {
    if (k <= 0) return Math.min(a, b);
    const h = Math.max(k - Math.abs(a - b), 0) / k;
    return Math.min(a, b) - h * h * k * 0.25;
}

/**
 * Un prisma de roca: un polígono regular de `sides` lados en planta, de apotema `apothem` (distancia del centro a cada
 * cara), girado `angle`, que se estrecha hacia arriba (`taper`: fracción que pierde en la cima), inclinado `lean` metros
 * por metro de altura en x y z, con la cima a `height` (algo sesgada por `capSlope`) y que baja hasta -`depth`.
 * La planta de caras planas es lo que da el aspecto columnar, de basalto, de las agujas.
 */
export function prism(x, y, z, { cx = 0, cz = 0, sides, apothem, angle = 0, taper = 0, lean = [0, 0], height, capSlope = [0, 0], depth = 4 }) {
    const px = x - cx - lean[0] * y;
    const pz = z - cz - lean[1] * y;
    const t = Math.min(Math.max(y / height, 0), 1);
    const a = apothem * (1 - taper * t);
    let side = -Infinity;
    for (let i = 0; i < sides; i++) {
        const theta = angle + (i / sides) * Math.PI * 2;
        side = Math.max(side, px * Math.cos(theta) + pz * Math.sin(theta) - a);
    }
    const top = y - (height + capSlope[0] * px + capSlope[1] * pz);
    const bottom = -y - depth;
    return Math.max(side, top, bottom);
}

/** Un elipsoide de semiejes (rx, ry, rz) centrado en el origen (aproximación barata de su distancia). */
export function ellipsoid(x, y, z, rx, ry, rz) {
    const k = Math.hypot(x / rx, y / ry, z / rz);
    return (k - 1) * Math.min(rx, ry, rz);
}

/** Distancia con signo a un plano de normal unitaria n que pasa a `offset` del origen: positiva por el lado de n. */
export function plane(x, y, z, n, offset) {
    return x * n[0] + y * n[1] + z * n[2] - offset;
}
