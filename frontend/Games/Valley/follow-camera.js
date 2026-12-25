/**
 * La cámara que sigue a la pícara, con dos vistas. En tercera persona orbita a su alrededor, un poco por encima de su
 * cabeza: la rueda la acerca o la aleja y, si algo se mete entre ella y la cámara (una ladera, una aguja, una piedra), se
 * acerca hasta delante del obstáculo y, al quedar libre, vuelve despacio a su distancia; nunca queda bajo el suelo. En
 * primera persona va en sus ojos y mira desde ahí, del suelo al cielo; su cuerpo no se dibuja (sí su sombra y su reflejo).
 * En las dos, arrastrar la gira (el mismo gesto que tendrá el táctil) y las teclas no la mueven (son de la pícara). Es una
 * sola cámara de Babylon: el postproceso, los rayos de luz, el pasto y los pinos cercanos, enganchados a ella, no se
 * enteran del cambio. Empieza en tercera persona.
 *
 * Las cuentas (órbita, distancia, suelo, la vista desde los ojos) son funciones puras que se prueban en Node
 * (tests/frontend/valley-player.test.mjs); createFollowCamera usa Babylon y la física de la escena para mirar qué hay en
 * medio.
 */
import { heightAt } from './terrain.js';

/** Altura del punto que mira la cámara sobre los pies: justo por encima de la cabeza (la cápsula mide 1,7 m). */
export const TARGET_HEIGHT = 1.85;
/** Distancia a la que empieza, y lo más cerca y lo más lejos que la deja la rueda (m). */
export const START_RADIUS = 5;
export const MIN_RADIUS = 2.5;
export const MAX_RADIUS = 12;
/** Altura de los ojos sobre los pies en primera persona (el modelo mide 1,75 m con la capucha). */
export const EYE_HEIGHT = 1.6;
/**
 * Lo que puede inclinarse la cámara en cada vista (beta, desde la vertical; π/2 es mirar al horizonte). En tercera persona,
 * de casi cenital a algo por debajo del horizonte; en primera, de mirarse casi los pies a mirar casi al cénit.
 */
export const BETA_LIMITS = Object.freeze({
    third: Object.freeze([0.35, 1.7]),
    first: Object.freeze([0.3, 2.8]),
});
/**
 * La capa de la pícara (máscara de capas de Babylon, un bit fuera de los que usan las demás mallas). En primera persona la
 * cámara la deja fuera y no la dibuja; la sombra y el reflejo del agua usan su propia lista de mallas y la siguen viendo.
 */
export const PLAYER_LAYER = 0x10000000;
/** Las capas de siempre (las de Babylon por defecto). */
const SCENE_LAYERS = 0x0FFFFFFF;
/**
 * Al entrar en primera persona, la vista no mira más abajo que esto (beta): la cámara de tercera mira a la pícara desde
 * arriba, y heredar esa inclinación dejaba la vista clavada en el suelo (visto en el navegador). Unos 7° bajo el horizonte.
 */
const FIRST_PERSON_ENTRY_BETA = 1.45;
/** En primera persona la cámara orbita a esta distancia alrededor de un punto delante de los ojos (ver firstPersonTarget). */
const FIRST_PERSON_RADIUS = 1;
/**
 * Píxeles de arrastre por radián (más, más lento). Con el dedo, Babylon gira unas cinco veces menos que con el ratón por
 * el mismo gesto (medido en el navegador: 60 px giraban 0,04 rad con el dedo y 0,2 con el ratón), así que en móviles
 * la cámara es más sensible: recorrer media pantalla de un móvil (unos 180 px) con el pulgar gira unos 90° (con 150
 * giraba 46°).
 */
const MOUSE_SENSIBILITY = 1500;
const TOUCH_SENSIBILITY = 80;
/** Cuánto se separa del obstáculo o del suelo (m): el plano cercano de la cámara no debe atravesarlo. */
const CLEARANCE = 0.35;
/** A qué ritmo vuelve a su distancia al quedar libre (por segundo, exponencial). */
const RETURN_RATE = 4;

/** Desplazamiento de la cámara respecto del punto que mira, con la convención de ArcRotateCamera de Babylon. */
export function orbitOffset(alpha, beta, radius) {
    return {
        x: radius * Math.cos(alpha) * Math.sin(beta),
        y: radius * Math.cos(beta),
        z: radius * Math.sin(alpha) * Math.sin(beta),
    };
}

/** Hacia dónde mira la cámara en horizontal ({ x, z }, de largo 1): del lado de la cámara hacia la pícara. */
export function cameraForward(alpha) {
    return { x: -Math.cos(alpha), z: -Math.sin(alpha) };
}

/** El alpha que deja la cámara detrás de alguien que mira con ese giro (yaw: 0 al norte, creciendo al este). */
export function alphaBehind(yaw) {
    // Mirando en (sin yaw, cos yaw), la cámara va del lado contrario: cos alpha = -sin yaw y sin alpha = -cos yaw.
    return Math.atan2(-Math.cos(yaw), -Math.sin(yaw));
}

/**
 * La distancia de este fotograma. `wanted`: la que pidió el jugador con la rueda; `blocked`: a cuánto está lo primero
 * que se interpone (Infinity si nada). Si algo tapa, salta delante de ello en el acto; si no, vuelve suave hacia
 * `wanted`.
 */
export function nextRadius(current, wanted, blocked, dt) {
    const limit = Math.max(Math.min(wanted, blocked - CLEARANCE), 0.3);
    if (limit < current) return limit;
    const t = 1 - Math.exp(-RETURN_RATE * dt);
    return current + (limit - current) * t;
}

/**
 * Acerca la cámara hasta que quede por encima del suelo (CLEARANCE m) en el sitio donde acabaría. `groundAt(x, z)` da la
 * altura del suelo; por defecto, la del valle. Devuelve el radio (el mismo si ya estaba libre).
 */
export function radiusAboveGround(target, alpha, beta, radius, groundAt = heightAt) {
    let r = radius;
    for (let i = 0; i < 12 && r > 0.3; i++) {
        const o = orbitOffset(alpha, beta, r);
        if (target.y + o.y >= groundAt(target.x + o.x, target.z + o.z) + CLEARANCE) return r;
        r *= 0.85;
    }
    return Math.max(r, 0.3);
}

/** La otra vista: 'first' ↔ 'third'. */
export function otherView(view) {
    return view === 'first' ? 'third' : 'first';
}

/**
 * La beta con la que se entra en una vista: en primera persona, hacia el horizonte si miraba más abajo
 * (FIRST_PERSON_ENTRY_BETA); en tercera, la misma, dentro de sus límites (si miraba al cielo, la cámara queda baja).
 */
export function betaOnEnter(mode, beta) {
    if (mode === 'first') return Math.max(beta, FIRST_PERSON_ENTRY_BETA);
    return Math.min(Math.max(beta, BETA_LIMITS.third[0]), BETA_LIMITS.third[1]);
}

/**
 * En primera persona: el punto al que hay que apuntar la cámara de órbita para que quede justo en los ojos (`eyes`) con ese
 * alpha y esa beta. La cámara de Babylon se coloca en `target + orbitOffset(...)`: si el punto es `eyes - orbitOffset(...)`,
 * queda en los ojos y mira en la misma dirección que miraba desde fuera; arrastrar la gira alrededor de los ojos.
 */
export function firstPersonTarget(eyes, alpha, beta, radius = FIRST_PERSON_RADIUS) {
    const o = orbitOffset(alpha, beta, radius);
    return { x: eyes.x - o.x, y: eyes.y - o.y, z: eyes.z - o.z };
}

/**
 * Crea la cámara y la engancha al lienzo. `follow()` devuelve la posición de los pies de la pícara (se llama en cada
 * fotograma, después de moverla); `startYaw`, hacia dónde mira al empezar (la cámara empieza detrás); `mobile`, si es un
 * móvil (se mira con el dedo: otra sensibilidad).
 * Devuelve { camera, view }: `view.mode` ('third' o 'first'), `view.set(mode)`, `view.toggle()` y `view.onChange(fn)`, que
 * avisa con la vista nueva cada vez que cambia.
 */
export function createFollowCamera(scene, canvas, { follow, startYaw, mobile = false }, BABYLON) {
    const feet = follow();
    const target = new BABYLON.Vector3(feet.x, feet.y + TARGET_HEIGHT, feet.z);
    const camera = new BABYLON.ArcRotateCamera('follow-camera', alphaBehind(startYaw), 1.2, START_RADIUS, target, scene);
    camera.minZ = 0.1;
    camera.maxZ = 1500;
    [camera.lowerBetaLimit, camera.upperBetaLimit] = BETA_LIMITS.third;
    camera.layerMask = SCENE_LAYERS | PLAYER_LAYER;
    // La distancia la lleva este módulo (ver abajo); los límites de Babylon solo evitan valores absurdos.
    camera.lowerRadiusLimit = 0.3;
    camera.upperRadiusLimit = MAX_RADIUS;
    camera.wheelDeltaPercentage = 0.01; // la rueda acerca o aleja un 1 % por paso, igual de suave cerca que lejos
    camera.angularSensibilityX = mobile ? TOUCH_SENSIBILITY : MOUSE_SENSIBILITY;
    camera.angularSensibilityY = mobile ? TOUCH_SENSIBILITY : MOUSE_SENSIBILITY;
    camera.panningSensibility = 0; // arrastrar con el botón derecho no desplaza el centro: siempre mira a la pícara
    camera.inputs.removeByType('ArcRotateCameraKeyboardMoveInput'); // las flechas mueven a la pícara, no la cámara
    camera.attachControl(canvas, true);

    const physics = scene.getPhysicsEngine();
    const hit = new BABYLON.PhysicsRaycastResult();
    const end = new BABYLON.Vector3();
    let wanted = START_RADIUS;
    let applied = START_RADIUS;
    let mode = 'third';
    const listeners = [];

    // Después de leer el ratón y antes de dibujar: la rueda cambió camera.radius y ese cambio es lo que pide el jugador.
    camera.onAfterCheckInputsObservable.add(() => {
        if (mode === 'first') {
            // En los ojos: la rueda no hace nada (se deshace su cambio) y la cámara no busca obstáculos (va dentro de la cápsula).
            const p = follow();
            camera.radius = FIRST_PERSON_RADIUS;
            const t = firstPersonTarget({ x: p.x, y: p.y + EYE_HEIGHT, z: p.z }, camera.alpha, camera.beta);
            camera.target.set(t.x, t.y, t.z);
            return;
        }
        wanted = Math.min(Math.max(wanted + (camera.radius - applied), MIN_RADIUS), MAX_RADIUS);
        const p = follow();
        camera.target.set(p.x, p.y + TARGET_HEIGHT, p.z);

        const o = orbitOffset(camera.alpha, camera.beta, wanted);
        end.set(camera.target.x + o.x, camera.target.y + o.y, camera.target.z + o.z);
        physics.raycastToRef(camera.target, end, hit);
        const blocked = hit.hasHit ? hit.hitDistance : Infinity;
        const dt = Math.min(scene.getEngine().getDeltaTime() / 1000, 0.1);
        applied = nextRadius(applied, wanted, blocked, dt);
        applied = radiusAboveGround(camera.target, camera.alpha, camera.beta, applied);
        camera.radius = applied;
    });

    const view = {
        get mode() { return mode; },
        set(next) {
            if (next === mode || (next !== 'first' && next !== 'third')) return;
            mode = next;
            [camera.lowerBetaLimit, camera.upperBetaLimit] = BETA_LIMITS[mode];
            camera.beta = betaOnEnter(mode, camera.beta);
            if (mode === 'third') camera.radius = applied; // de nuevo a la distancia que tenía
            camera.layerMask = mode === 'first' ? SCENE_LAYERS : SCENE_LAYERS | PLAYER_LAYER;
            for (const listener of listeners) listener(mode);
        },
        toggle() { view.set(otherView(mode)); },
        onChange(listener) { listeners.push(listener); },
    };
    return { camera, view };
}
