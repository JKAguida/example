/**
 * Las cuentas del joystick táctil: del punto donde bajó el pulgar (el centro) y de dónde está ahora sale hacia dónde
 * quiere ir y con cuánta fuerza. Puro: se prueba en Node (tests/frontend/valley-player.test.mjs); touch-controls.js lo
 * usa con los dedos de verdad.
 *
 * Coordenadas de pantalla (en píxeles CSS): x a la derecha, y hacia abajo. El resultado va en las de la pícara: `x` a la
 * derecha de la cámara, `y` hacia delante (arriba en la pantalla).
 */

/** Píxeles que hay que alejar el pulgar del centro para empujar a fondo. */
export const STICK_RADIUS = 56;
/** Por debajo de esta parte del radio no empuja: un pulgar que tiembla no la mueve. */
export const DEAD_ZONE = 0.15;

/**
 * El empuje: { x, y, amount }. `amount` va de 0 (dentro de la zona muerta) a 1 (en el borde o más allá); `x` e `y` son la
 * dirección multiplicada por `amount`. La zona muerta se descuenta, para que el empuje crezca desde 0 al salir de ella.
 */
export function stickVector(origin, point, radius = STICK_RADIUS) {
    const dx = point.x - origin.x;
    const dy = point.y - origin.y;
    const distance = Math.hypot(dx, dy);
    const reach = Math.min(distance / radius, 1);
    if (reach <= DEAD_ZONE) return { x: 0, y: 0, amount: 0 };
    const amount = (reach - DEAD_ZONE) / (1 - DEAD_ZONE);
    return { x: (dx / distance) * amount, y: (-dy / distance) * amount, amount };
}

/** Dónde se dibuja el botón del joystick respecto del centro (px): sigue al pulgar sin salirse del círculo. */
export function knobOffset(origin, point, radius = STICK_RADIUS) {
    const dx = point.x - origin.x;
    const dy = point.y - origin.y;
    const distance = Math.hypot(dx, dy);
    if (distance <= radius) return { x: dx, y: dy };
    return { x: (dx / distance) * radius, y: (dy / distance) * radius };
}
