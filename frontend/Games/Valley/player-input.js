/**
 * Cómo se mueve la pícara: de las teclas que se tienen pulsadas y de hacia dónde mira la cámara sale la velocidad que
 * pide (dirección y rapidez), y de la profundidad del agua, cuánto la frena el río. Puro: no usa Babylon ni el
 * navegador, se prueba en Node (tests/frontend/valley-player.test.mjs).
 *
 * Convención de ejes (la de Babylon): x al este, z al norte, y arriba. Un giro (yaw) de 0 mira al norte (+z) y crece
 * hacia el este (+x), como `rotation.y`.
 */
import { WORLD, heightAt } from './terrain.js';

/** Metros por segundo andando y corriendo. */
export const WALK_SPEED = 2;
export const RUN_SPEED = 5.5;
/** Alto del salto, en metros (lo que sube el centro del cuerpo con la gravedad del personaje). */
export const JUMP_HEIGHT = 0.9;
/** Gravedad del personaje (m/s²): más fuerte que la real, para que el salto no parezca a cámara lenta. */
export const CHARACTER_GRAVITY = 18;
/** Radianes por segundo que gira hacia donde camina: un giro completo en algo más de medio segundo. */
export const TURN_SPEED = 10;

/** Con el joystick táctil, desde este empuje (0 a 1) corre; por debajo anda (touch-stick.js da el empuje). */
export const RUN_PUSH = 0.9;
/** Con el joystick, a partir de este empuje anda a su velocidad normal; con menos, más despacio. */
const FULL_WALK_PUSH = 0.6;

/** Con el agua por encima de esta profundidad (m) ya está dentro del río: no corre ni salta. */
export const WADE_DEPTH = 0.3;
/** A esta profundidad (m) o más, el río la frena del todo hasta SLOWEST_WADE. */
const DEEP_WADE = 1.2;
/** Lo más que la frena el río: la mitad de su velocidad. */
const SLOWEST_WADE = 0.5;

/**
 * Qué hace cada tecla, por `KeyboardEvent.code` (la posición de la tecla, no la letra: WASD sigue en su sitio con un
 * teclado AZERTY o Dvorak).
 */
const ACTIONS = Object.freeze({
    KeyW: 'forward', ArrowUp: 'forward',
    KeyS: 'back', ArrowDown: 'back',
    KeyA: 'left', ArrowLeft: 'left',
    KeyD: 'right', ArrowRight: 'right',
    ShiftLeft: 'run', ShiftRight: 'run',
    Space: 'jump',
    KeyV: 'view', // cambia entre tercera y primera persona (view-toggle.js)
});

/** La acción de una tecla, o null si la tecla no hace nada en el juego. */
export function actionFor(code) {
    return ACTIONS[code] ?? null;
}

/** Cuánto hay de agua sobre el suelo en (x, z), en metros: 0 fuera del río. */
export function waterDepth(x, z) {
    return Math.max(0, WORLD.waterLevel - heightAt(x, z));
}

/** Por cuánto se multiplica su velocidad con esa profundidad: 1 en seco, bajando hasta la mitad a DEEP_WADE m. */
export function wadeFactor(depth) {
    const t = Math.min(Math.max(depth / DEEP_WADE, 0), 1);
    return 1 - (1 - SLOWEST_WADE) * t;
}

/**
 * La velocidad que pide el jugador. `held`: las acciones pulsadas (un Set); `forward`: hacia dónde mira la cámara en
 * horizontal ({ x, z }, no hace falta que mida 1); `depth`: el agua bajo sus pies; `stick`: el empuje del joystick táctil
 * ({ x, y, amount }, de touch-stick.js) o null.
 * Devuelve { x, z } (m/s, en el plano) y `running` (si corre de verdad: con Shift o el joystick a fondo, moviéndose y
 * fuera del agua). W la lleva hacia donde mira la cámara, S hacia la cámara, A y D a los lados; en diagonal no va más
 * rápido. Si hay teclas pulsadas mandan ellas; si no, el joystick.
 */
export function desiredVelocity(held, forward, depth = 0, stick = null) {
    const length = Math.hypot(forward.x, forward.z);
    if (length < 1e-6) return { x: 0, z: 0, running: false };
    const fx = forward.x / length;
    const fz = forward.z / length;
    // La derecha de la cámara: el avance girado un cuarto de vuelta en el sentido de las agujas del reloj, visto desde arriba.
    const rx = fz;
    const rz = -fx;

    let ahead = (held.has('forward') ? 1 : 0) - (held.has('back') ? 1 : 0);
    let aside = (held.has('right') ? 1 : 0) - (held.has('left') ? 1 : 0);
    let wantsRun = held.has('run');
    let walkShare = 1;
    if (ahead === 0 && aside === 0 && stick && stick.amount > 0) {
        ahead = stick.y;
        aside = stick.x;
        wantsRun = stick.amount >= RUN_PUSH;
        walkShare = Math.min(stick.amount / FULL_WALK_PUSH, 1);
    }
    let x = fx * ahead + rx * aside;
    let z = fz * ahead + rz * aside;
    const amount = Math.hypot(x, z);
    if (amount < 1e-6) return { x: 0, z: 0, running: false };

    const running = wantsRun && depth <= WADE_DEPTH;
    const speed = (running ? RUN_SPEED : WALK_SPEED * walkShare) * wadeFactor(depth);
    x = (x / amount) * speed;
    z = (z / amount) * speed;
    return { x, z, running };
}

/** Si puede saltar: con los pies en el suelo y fuera del río. */
export function canJump(grounded, depth) {
    return grounded && depth <= WADE_DEPTH;
}

/** La velocidad hacia arriba (m/s) que la eleva JUMP_HEIGHT metros con CHARACTER_GRAVITY. */
export function jumpSpeed() {
    return Math.sqrt(2 * CHARACTER_GRAVITY * JUMP_HEIGHT);
}

/** El giro (yaw, en radianes) que mira en la dirección { x, z }. */
export function headingOf(x, z) {
    return Math.atan2(x, z);
}

/**
 * Gira `current` hacia `target` (los dos en radianes) por el camino más corto, sin pasar de `maxStep` radianes. Así se
 * da la vuelta en vez de girar de golpe, y de 170° a −170° gira 20°, no 340°.
 */
export function turnToward(current, target, maxStep) {
    let delta = (target - current) % (2 * Math.PI);
    if (delta > Math.PI) delta -= 2 * Math.PI;
    if (delta < -Math.PI) delta += 2 * Math.PI;
    if (Math.abs(delta) <= maxStep) return target;
    return current + Math.sign(delta) * maxStep;
}
