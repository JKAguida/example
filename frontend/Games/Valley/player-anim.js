/**
 * Qué animación de la pícara se ve en cada momento: una pequeña máquina de estados que mira si toca el suelo, a qué
 * velocidad va y si acaba de saltar, y el fundido entre una animación y la siguiente. Puro: se prueba en Node
 * (tests/frontend/valley-player.test.mjs); player.js lo aplica a las animaciones del modelo.
 */
import { RUN_SPEED, WALK_SPEED } from './player-input.js';

/** Cada estado con su animación del modelo (Rogue_Hooded.glb, de KayKit) y si se repite. */
export const CLIPS = Object.freeze({
    idle: { name: 'Idle', loop: true },
    walk: { name: 'Walking_A', loop: true },
    run: { name: 'Running_A', loop: true },
    jumpStart: { name: 'Jump_Start', loop: false },
    air: { name: 'Jump_Idle', loop: true },
    land: { name: 'Jump_Land', loop: false },
});

/** Por debajo de esta velocidad (m/s) está quieta. */
const STILL = 0.3;
/** Entre andar y correr: a medio camino de las dos velocidades. */
const RUN_FROM = (WALK_SPEED + RUN_SPEED) / 2;
/** Segundos sin suelo antes de pasar a "en el aire": así un bache o el borde de un escalón no la hacen saltar. */
const AIR_AFTER = 0.18;
/** Segundos del impulso del salto y del aterrizaje (lo que duran, más o menos, Jump_Start y Jump_Land). */
const JUMP_START_TIME = 0.25;
const LAND_TIME = 0.3;
/** Un aterrizaje solo se ve si estuvo en el aire al menos esto: bajar un escalón no lo merece. */
const LAND_AFTER_AIR = 0.35;

/** El estado inicial: quieta y en el suelo. */
export function initialAnimState() {
    return { state: 'idle', time: 0, airborne: 0 };
}

/**
 * El estado siguiente. `previous`: lo que devolvió la llamada anterior; `input`: { grounded (los pies en el suelo),
 * speed (velocidad horizontal, m/s), jumped (si en este fotograma empezó un salto), dt (segundos) }.
 * Devuelve { state, time (segundos en ese estado), airborne (segundos seguidos sin suelo) }.
 */
export function nextAnimState(previous, { grounded, speed, jumped, dt }) {
    const airborne = grounded ? 0 : previous.airborne + dt;
    const stay = (state) => ({ state, time: previous.time + dt, airborne });
    const go = (state) => (state === previous.state ? stay(state) : { state, time: 0, airborne });

    if (jumped) return { state: 'jumpStart', time: 0, airborne };
    if (previous.state === 'jumpStart') {
        if (previous.time + dt < JUMP_START_TIME) return stay('jumpStart');
        return go(grounded ? groundState(speed) : 'air');
    }
    if (previous.state === 'air') {
        if (!grounded) return stay('air');
        // Al caer quieta se ve el aterrizaje; corriendo o andando, sigue sin pararse.
        return go(previous.time >= LAND_AFTER_AIR && speed < STILL ? 'land' : groundState(speed));
    }
    if (!grounded && airborne >= AIR_AFTER) return go('air');
    if (previous.state === 'land') {
        if (previous.time + dt < LAND_TIME && speed < STILL) return stay('land');
        return go(groundState(speed));
    }
    return go(groundState(speed));
}

/** Quieta, andando o corriendo, según la velocidad. */
function groundState(speed) {
    if (speed < STILL) return 'idle';
    return speed < RUN_FROM ? 'walk' : 'run';
}

/**
 * A qué ritmo va la animación de andar o correr: el de su velocidad nominal, para que los pies no resbalen cuando el río
 * la frena. Entre la mitad y algo más del ritmo normal; las demás animaciones van a su ritmo.
 */
export function clipSpeed(state, speed) {
    const nominal = state === 'walk' ? WALK_SPEED : state === 'run' ? RUN_SPEED : 0;
    if (nominal === 0) return 1;
    return Math.min(Math.max(speed / nominal, 0.5), 1.2);
}

/**
 * Un paso del fundido: el peso de la animación del estado `current` sube hacia 1 y el de las demás baja hacia 0, en
 * `fade` segundos de punta a punta. `weights`: { estado: peso } (se devuelve un objeto nuevo, sin los que llegaron a 0).
 */
export function fadeWeights(weights, current, dt, fade) {
    const step = fade > 0 ? dt / fade : 1;
    const result = {};
    for (const [state, weight] of Object.entries(weights)) {
        if (state === current) continue;
        const next = weight - step;
        if (next > 0) result[state] = next;
    }
    result[current] = Math.min(1, (weights[current] ?? 0) + step);
    return result;
}
