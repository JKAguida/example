/**
 * La pícara: el modelo de KayKit (assets/Rogue_Hooded.glb, Kay Lousberg, CC0) sobre el controlador de personaje de
 * Babylon con Havok (PhysicsCharacterController), que resuelve el suelo, las pendientes y los choques con una cápsula.
 * WASD o las flechas la mueven según hacia dónde mira la cámara (ella se gira hacia donde camina), Shift corre y Espacio
 * salta; en el móvil, el joystick y el botón de saltar (touch-controls.js) llegan por `setStick` y `jump`. En el río va
 * más lenta y no corre ni salta. Las reglas (velocidad, agua, giro y qué animación toca) son puras y
 * se prueban en Node: player-input.js y player-anim.js. Aquí solo se aplican a Babylon.
 *
 * El modelo trae sus armas (dos cuchillos, dos ballestas y un arrojadizo) y su capa, y se ven todas: decidido así.
 * En primera persona mira siempre hacia donde mira la cámara (A y D la llevan de lado) y su cuerpo va en su propia capa,
 * que la cámara deja fuera en esa vista (follow-camera.js).
 */
import { CLIPS, clipSpeed, fadeWeights, initialAnimState, nextAnimState } from './player-anim.js';
import {
    CHARACTER_GRAVITY, TURN_SPEED, actionFor, canJump, desiredVelocity, headingOf, jumpSpeed, turnToward, waterDepth,
} from './player-input.js';
import { PLAYER_LAYER, cameraForward } from './follow-camera.js';

/** La cápsula con la que choca (m): de su alto y algo estrecha, para que pase entre los pinos. */
const CAPSULE_HEIGHT = 1.7;
const CAPSULE_RADIUS = 0.35;
/** Alto del modelo con la capucha (m): el .glb mide 2,25 unidades y se escala a esto. */
const MODEL_HEIGHT = 1.75;
/**
 * La pendiente más empinada que sube (grados): más, y resbala hacia abajo. Las colinas no pasan de 30°; las montañas
 * del borde llegan a 46° y con un límite de 45° trepaba despacio y daba tirones (probado en el navegador): a 40° la frenan.
 */
const MAX_SLOPE_DEGREES = 40;
/** Segundos del fundido entre dos animaciones. */
const FADE = 0.15;
/**
 * Segundos después de saltar en los que no cuenta el suelo: en el primer fotograma del salto la cápsula sigue rozándolo, y
 * la velocidad sobre el suelo le quitaría el impulso hacia arriba (comprobado en el navegador: no despegaba).
 */
const LIFTOFF = 0.15;
/** Lo que más avanza un paso de la simulación (s): con la pestaña en segundo plano el fotograma puede tardar mucho. */
const MAX_STEP = 0.1;

/**
 * Descarga el modelo sin añadirlo a la escena. Se pide al empezar, en paralelo con lo demás. Usa el cargador de glTF de
 * Babylon (babylon.glTF2FileLoader.min.js, que valley.html carga antes): el modelo tiene esqueleto y animaciones.
 */
export function loadRogue(scene, BABYLON) {
    const url = new URL('./assets/Rogue_Hooded.glb', import.meta.url).href;
    // Ninguna animación arranca sola: las pone en marcha la máquina de estados.
    return BABYLON.LoadAssetContainerAsync(url, scene, { pluginOptions: { gltf: { animationStartMode: 0 } } });
}

/**
 * Crea a la pícara en `spawn` ({ x, y, z, headingDegrees }: los pies y hacia dónde mira) con el modelo ya descargado
 * (`container`, de loadRogue). La física de la escena tiene que estar activa. Devuelve `feet` (la posición de los pies,
 * que la cámara sigue), `yaw`, `meshes` (para sombras y reflejos), `useCamera(camera, view)` (la cámara y su vista, de
 * createFollowCamera: hasta que se le dan, no se mueve), `setStick(push)` (el empuje del joystick táctil, o null) y
 * `jump()`.
 */
export function createPlayer(scene, canvas, { container, spawn }, BABYLON) {
    const { node, groups, meshes } = setUpModel(scene, container, BABYLON);
    let yaw = (spawn.headingDegrees * Math.PI) / 180;
    node.position.set(spawn.x, spawn.y, spawn.z);
    node.rotation.y = yaw;

    const controller = new BABYLON.PhysicsCharacterController(
        new BABYLON.Vector3(spawn.x, spawn.y + CAPSULE_HEIGHT / 2 + 0.05, spawn.z),
        { capsuleHeight: CAPSULE_HEIGHT, capsuleRadius: CAPSULE_RADIUS },
        scene,
    );
    controller.maxSlopeCosine = Math.cos((MAX_SLOPE_DEGREES * Math.PI) / 180);
    controller.acceleration = 0.15; // lo que se acerca a la velocidad pedida en cada paso: arranca y frena enseguida

    const held = new Set();
    let jumpQueued = false;
    let stick = null;
    let liftoff = 0;
    let camera = null;
    let view = null;
    let anim = initialAnimState();
    let weights = { idle: 1 };
    groups.idle.start(true);
    groups.idle.weight = 1;

    listenToKeys(canvas, held, () => { jumpQueued = true; });

    const UP = BABYLON.Vector3.Up();
    const DOWN = BABYLON.Vector3.Down();
    const gravity = new BABYLON.Vector3(0, -CHARACTER_GRAVITY, 0);
    const forward = new BABYLON.Vector3();
    const desired = new BABYLON.Vector3();

    scene.onAfterPhysicsObservable.add(() => {
        const dt = Math.min((scene.deltaTime ?? 0) / 1000, MAX_STEP);
        if (!camera || dt <= 0) return;
        const support = controller.checkSupport(dt, DOWN);
        liftoff = Math.max(0, liftoff - dt);
        const grounded = liftoff === 0 && support.supportedState === BABYLON.CharacterSupportedState.SUPPORTED;
        const position = controller.getPosition();
        const depth = waterDepth(position.x, position.z);
        const look = cameraForward(camera.alpha);
        const want = desiredVelocity(held, look, depth, stick);
        forward.set(look.x, 0, look.z);
        desired.set(want.x, 0, want.z);

        const jumped = jumpQueued && canJump(grounded, depth);
        jumpQueued = false;
        if (jumped) liftoff = LIFTOFF;
        const current = controller.getVelocity();
        let velocity;
        if (jumped) {
            // El impulso hacia arriba, conservando lo que ya llevaba en horizontal.
            velocity = current.add(UP.scale(jumpSpeed() - current.dot(UP)));
        } else if (grounded) {
            velocity = onGround(controller, dt, forward, support, current, desired, UP);
        } else {
            velocity = inAir(controller, dt, forward, current, desired, gravity, UP);
        }
        const before = position.clone();
        controller.setVelocity(velocity);
        controller.integrate(dt, support, gravity);

        // El modelo sigue a la cápsula: sus pies en la base, girado hacia donde camina.
        const after = controller.getPosition();
        node.position.set(after.x, after.y - CAPSULE_HEIGHT / 2, after.z);
        // En primera persona mira donde mira la cámara (así su sombra va con la vista); en tercera, se gira hacia donde camina.
        if (view?.mode === 'first') yaw = headingOf(look.x, look.z);
        else if (want.x !== 0 || want.z !== 0) yaw = turnToward(yaw, headingOf(want.x, want.z), TURN_SPEED * dt);
        node.rotation.y = yaw;

        // La velocidad que lleva de verdad (lo que avanzó), no la que pide: pegada a una roca se queda quieta, no anda en el sitio.
        const speed = Math.hypot(after.x - before.x, after.z - before.z) / dt;
        const previous = anim.state;
        // Para la animación, resbalar en una ladera demasiado empinada también es pisar suelo: empujando contra ella se ve
        // quieta o andando, no la pose del salto (para la física sigue siendo aire: la gravedad la hace bajar).
        const touching = grounded || (liftoff === 0 && support.supportedState === BABYLON.CharacterSupportedState.SLIDING);
        anim = nextAnimState(anim, { grounded: touching, speed, jumped, dt });
        weights = applyAnimation(groups, weights, anim.state, previous, speed, dt);
    });

    return {
        get feet() { return node.position; },
        get yaw() { return yaw; },
        get state() { return anim.state; },
        controller,
        meshes,
        useCamera(followCamera, cameraView) {
            camera = followCamera;
            view = cameraView;
        },
        setStick(push) { stick = push; },
        jump() { jumpQueued = true; },
    };
}

/**
 * Añade el modelo a la escena bajo un nodo propio (el que se mueve y se gira), escalado a MODEL_HEIGHT, con un material
 * como el del resto del valle, y se queda solo con las animaciones que usa (las otras 70 se tiran).
 */
function setUpModel(scene, container, BABYLON) {
    const wanted = new Set(Object.values(CLIPS).map((clip) => clip.name));
    for (const group of container.animationGroups.filter((g) => !wanted.has(g.name))) {
        container.animationGroups.splice(container.animationGroups.indexOf(group), 1);
        group.dispose();
    }
    container.materials = container.materials.map((material) => flatMaterial(material, container.meshes, scene, BABYLON));
    container.addAllToScene();

    const node = new BABYLON.TransformNode('player', scene);
    node.rotationQuaternion = null; // se gira con rotation.y
    const root = container.meshes[0]; // __root__: convierte los ejes de glTF a los de Babylon
    root.parent = node;
    const { min, max } = root.getHierarchyBoundingVectors(true);
    node.scaling.setAll(MODEL_HEIGHT / (max.y - min.y));

    const groups = {};
    for (const [state, clip] of Object.entries(CLIPS)) {
        const group = container.animationGroups.find((g) => g.name === clip.name);
        if (!group) throw new Error(`Al modelo de la pícara le falta la animación ${clip.name}`);
        group.stop();
        group.loopAnimation = clip.loop;
        groups[state] = group;
    }
    const meshes = container.meshes.filter((m) => m.getTotalVertices() > 0);
    for (const mesh of meshes) mesh.layerMask = PLAYER_LAYER;
    return { node, groups, meshes };
}

/**
 * El modelo trae un material PBR que, sin un mapa de entorno (el valle no tiene), se ve oscuro y sin la niebla de color
 * del resto. Se cambia por uno estándar con su misma textura (los colores de KayKit van en una paleta pequeña) y sin
 * brillo, como las rocas y los pinos.
 */
function flatMaterial(pbr, meshes, scene, BABYLON) {
    const material = new BABYLON.StandardMaterial(`${pbr.name}-flat`, scene);
    if (pbr.albedoTexture) material.diffuseTexture = pbr.albedoTexture;
    else if (pbr.albedoColor) material.diffuseColor = pbr.albedoColor.clone();
    material.specularColor = new BABYLON.Color3(0, 0, 0);
    for (const mesh of meshes) if (mesh.material === pbr) mesh.material = material;
    pbr.dispose(false, false); // sin tirar la textura, que ahora usa el material nuevo
    return material;
}

/** Velocidad sobre el suelo: la que pide, pegada a la superficie (cuesta arriba no despega, cuesta abajo no rebota). */
function onGround(controller, dt, forward, support, current, desired, UP) {
    const velocity = controller.calculateMovement(dt, forward, support.averageSurfaceNormal, current,
        support.averageSurfaceVelocity, desired, UP);
    velocity.subtractInPlace(support.averageSurfaceVelocity);
    // Si la velocidad apunta hacia arriba (subiendo una ladera), se recalcula a lo largo de la superficie con el mismo
    // avance horizontal: así no sale despedida al llegar a lo alto de una loma.
    if (velocity.dot(UP) > 1e-3) {
        const length = velocity.length();
        velocity.normalizeFromLength(length);
        const horizontal = length / support.averageSurfaceNormal.dot(UP);
        const along = support.averageSurfaceNormal.cross(velocity).cross(UP);
        velocity.copyFrom(along.scaleInPlace(horizontal));
    }
    return velocity.addInPlace(support.averageSurfaceVelocity);
}

/** Velocidad en el aire: se puede corregir algo la dirección, y la gravedad tira hacia abajo. */
function inAir(controller, dt, forward, current, desired, gravity, UP) {
    const velocity = controller.calculateMovement(dt, forward, UP, current, current.scale(0), desired, UP);
    velocity.addInPlace(UP.scale(-velocity.dot(UP)));
    velocity.addInPlace(UP.scale(current.dot(UP)));
    return velocity.addInPlace(gravity.scale(dt));
}

/**
 * Pasa el estado de la animación al modelo: fundido entre la animación que toca y las que se van, las que no se ven se
 * paran, y las de una vez (empezar el salto, aterrizar) arrancan desde el principio al entrar en su estado.
 */
function applyAnimation(groups, weights, state, previous, speed, dt) {
    const next = fadeWeights(weights, state, dt, FADE);
    if (state !== previous && !CLIPS[state].loop) groups[state].stop();
    for (const [name, group] of Object.entries(groups)) {
        const weight = next[name] ?? 0;
        if (weight === 0) {
            if (group.isPlaying) group.stop();
            continue;
        }
        if (!group.isPlaying) group.start(CLIPS[name].loop);
        group.weight = weight;
    }
    groups[state].speedRatio = clipSpeed(state, speed);
    return next;
}

/**
 * Las teclas, en el lienzo (tiene tabindex: con el foco en él se juega, y el resto de la página sigue usando su
 * teclado). Las teclas del juego no desplazan la página. Al perder el foco se sueltan todas: si no, la pícara seguiría
 * andando sola con una tecla que se soltó fuera.
 */
function listenToKeys(canvas, held, onJump) {
    canvas.addEventListener('keydown', (event) => {
        const action = actionFor(event.code);
        if (!action || action === 'view') return; // cambiar de vista no es cosa de la pícara (view-toggle.js)
        event.preventDefault();
        if (action === 'jump' && !event.repeat) onJump();
        held.add(action);
    });
    canvas.addEventListener('keyup', (event) => {
        const action = actionFor(event.code);
        if (!action || action === 'view') return;
        event.preventDefault();
        held.delete(action);
    });
    canvas.addEventListener('blur', () => held.clear());
}
