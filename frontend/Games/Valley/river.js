/**
 * El río del valle: baja serpenteando de norte (z positivo, el horizonte) a sur (z negativo, donde empieza el jugador),
 * y se ensancha al acercarse, como en la imagen de referencia. Su centro es una función de z, así que nunca da la vuelta
 * sobre sí mismo. Puro: se prueba en Node.
 */

/** La x del centro del río a la altura z: dos ondas de distinta longitud dan un trazado que no parece repetido. */
export function riverCenterX(z) {
    return 18 * Math.sin(z * 0.018 + 0.6) + 7 * Math.sin(z * 0.047 + 2.1);
}

/** Cuánto cambia la x del centro por cada unidad de z (la derivada de riverCenterX). */
export function riverSlope(z) {
    return 18 * 0.018 * Math.cos(z * 0.018 + 0.6) + 7 * 0.047 * Math.cos(z * 0.047 + 2.1);
}

/** Medio ancho del agua a la altura z: unos 2,5 m al fondo y hasta unos 7 m cerca del inicio, con algo de vaivén. */
export function riverHalfWidth(z) {
    const towardsPlayer = Math.min(1, Math.max(0, (60 - z) / 220));
    return 2.5 + 4 * towardsPlayer + 0.8 * Math.sin(z * 0.09);
}

/**
 * Distancia aproximada en horizontal desde (x, z) hasta el centro del río. Corrige la distancia en x por la inclinación
 * del cauce: donde el río va en diagonal, la distancia real es menor que la diferencia en x.
 */
export function distanceToRiver(x, z) {
    const slope = riverSlope(z);
    return Math.abs(x - riverCenterX(z)) / Math.sqrt(1 + slope * slope);
}

/** Si (x, z) cae dentro del cauce (el agua, sin contar la orilla). */
export function isInRiver(x, z) {
    return distanceToRiver(x, z) < riverHalfWidth(z);
}
