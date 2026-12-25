// La pícara del valle, lo que no necesita Babylon: cómo la mueven las teclas y el río (player-input.js), qué animación
// toca (player-anim.js), los troncos y las paredes con los que choca (colliders.js), las cuentas de la cámara que la
// sigue en tercera y en primera persona (follow-camera.js), el interruptor de la vista (view-toggle.js), el joystick
// táctil (touch-stick.js y touch-controls.js) y el botón de pantalla completa (fullscreen.js). Se ejecuta con `composer test-frontend` (todos) o `node tests/frontend/valley-player.test.mjs`.
import { check, finish, importFresh } from './support/harness.mjs';

const input = await importFresh('frontend/Games/Valley/player-input.js');
const anim = await importFresh('frontend/Games/Valley/player-anim.js');
const { TRUNK_RADIUS, trunkColliders, worldWalls } = await importFresh('frontend/Games/Valley/colliders.js');
const camera = await importFresh('frontend/Games/Valley/follow-camera.js');
const { bindViewToggle } = await importFresh('frontend/Games/Valley/view-toggle.js');
const stickMath = await importFresh('frontend/Games/Valley/touch-stick.js');
const { bindTouchControls } = await importFresh('frontend/Games/Valley/touch-controls.js');
const { bindFullscreen } = await importFresh('frontend/Games/Valley/fullscreen.js');
const { spawnPoint, spires, trees } = await importFresh('frontend/Games/Valley/layout.js');
const { riverCenterX } = await importFresh('frontend/Games/Valley/river.js');
const { WORLD, heightAt } = await importFresh('frontend/Games/Valley/terrain.js');

const { WALK_SPEED, RUN_SPEED, WADE_DEPTH } = input;
const near = (a, b, eps = 1e-9) => Math.abs(a - b) <= eps;
const held = (...actions) => new Set(actions);
const NORTH = { x: 0, z: 1 };
const speedOf = (v) => Math.hypot(v.x, v.z);

console.log('== teclas ==');
check('WASD y las flechas mueven', ['KeyW', 'ArrowUp'].every((c) => input.actionFor(c) === 'forward')
    && ['KeyS', 'ArrowDown'].every((c) => input.actionFor(c) === 'back')
    && ['KeyA', 'ArrowLeft'].every((c) => input.actionFor(c) === 'left')
    && ['KeyD', 'ArrowRight'].every((c) => input.actionFor(c) === 'right'));
check('Shift corre (los dos) y Espacio salta', input.actionFor('ShiftLeft') === 'run' && input.actionFor('ShiftRight') === 'run'
    && input.actionFor('Space') === 'jump');
check('V cambia de vista', input.actionFor('KeyV') === 'view');
check('las demás teclas no hacen nada (Tab sigue moviendo el foco)', input.actionFor('Tab') === null && input.actionFor('KeyE') === null);

console.log('== velocidad según la cámara ==');
const w = input.desiredVelocity(held('forward'), NORTH);
check('W con la cámara mirando al norte: al norte, andando', near(w.x, 0) && near(w.z, WALK_SPEED) && !w.running, JSON.stringify(w));
const d = input.desiredVelocity(held('right'), NORTH);
check('D: al este (la derecha de la cámara)', near(d.x, WALK_SPEED) && near(d.z, 0), JSON.stringify(d));
const a = input.desiredVelocity(held('left'), NORTH);
check('A: al oeste', near(a.x, -WALK_SPEED) && near(a.z, 0), JSON.stringify(a));
const s = input.desiredVelocity(held('back'), { x: 1, z: 0 });
check('S con la cámara mirando al este: al oeste, hacia la cámara', near(s.x, -WALK_SPEED) && near(s.z, 0), JSON.stringify(s));
const diag = input.desiredVelocity(held('forward', 'right'), NORTH);
check('en diagonal no va más rápido', near(speedOf(diag), WALK_SPEED) && diag.x > 0 && diag.z > 0, JSON.stringify(diag));
check('la cámara sin normalizar da lo mismo', near(input.desiredVelocity(held('forward'), { x: 0, z: 7 }).z, WALK_SPEED));
check('W y S a la vez se anulan', speedOf(input.desiredVelocity(held('forward', 'back'), NORTH)) === 0);
check('sin teclas, quieta (y Shift solo no la hace correr)', speedOf(input.desiredVelocity(held(), NORTH)) === 0
    && input.desiredVelocity(held('run'), NORTH).running === false);
const run = input.desiredVelocity(held('forward', 'run'), NORTH);
check('con Shift corre', near(speedOf(run), RUN_SPEED) && run.running, JSON.stringify(run));

console.log('== el río ==');
const spawn = spawnPoint();
check('en el punto de partida no hay agua', input.waterDepth(spawn.x, spawn.z) === 0);
const middle = { x: riverCenterX(0), z: 0 };
const deep = input.waterDepth(middle.x, middle.z);
check('en el centro del río hay agua (hasta 1,4 m)', deep > WADE_DEPTH && deep <= 1.4 + 1e-9, String(deep));
check('  y es lo que el suelo queda bajo el agua', near(deep, WORLD.waterLevel - heightAt(middle.x, middle.z)));
check('en seco no frena', input.wadeFactor(0) === 1);
check('cuanto más hondo, más lenta', input.wadeFactor(0.3) > input.wadeFactor(0.6) && input.wadeFactor(0.6) > input.wadeFactor(1));
check('  como mucho, a la mitad', input.wadeFactor(1.4) === 0.5 && input.wadeFactor(5) === 0.5);
const wading = input.desiredVelocity(held('forward', 'run'), NORTH, deep);
check('dentro del río no corre: anda, más lenta', !wading.running && speedOf(wading) < WALK_SPEED, JSON.stringify(wading));
check('  con el agua por los tobillos, todavía corre', input.desiredVelocity(held('forward', 'run'), NORTH, 0.1).running);
check('salta en el suelo y en seco; en el aire o dentro del río, no',
    input.canJump(true, 0) && !input.canJump(false, 0) && !input.canJump(true, deep));
check('el salto la sube JUMP_HEIGHT con su gravedad',
    near(input.jumpSpeed() ** 2 / (2 * input.CHARACTER_GRAVITY), input.JUMP_HEIGHT, 1e-9));

console.log('== hacia dónde mira ==');
check('el giro de cada dirección (0 al norte, π/2 al este)', near(input.headingOf(0, 1), 0) && near(input.headingOf(1, 0), Math.PI / 2)
    && near(Math.abs(input.headingOf(0, -1)), Math.PI));
check('gira poco a poco', near(input.turnToward(0, 1, 0.25), 0.25));
check('  y llega sin pasarse', input.turnToward(0, 0.1, 0.25) === 0.1);
const wrap = input.turnToward(Math.PI - 0.1, -Math.PI + 0.1, 0.05);
check('  por el camino corto: de 174° a −174° pasa por 180°', wrap > Math.PI - 0.1, String(wrap));

console.log('== animaciones ==');
const step = (state, inputs) => anim.nextAnimState(state, { grounded: true, speed: 0, jumped: false, dt: 1 / 60, ...inputs });
let st = anim.initialAnimState();
check('empieza quieta', st.state === 'idle');
check('andando y corriendo según la velocidad', step(st, { speed: WALK_SPEED }).state === 'walk'
    && step(st, { speed: RUN_SPEED }).state === 'run' && step(st, { speed: 0.1 }).state === 'idle');
st = step(st, { jumped: true });
check('al saltar, el impulso', st.state === 'jumpStart' && st.time === 0);
for (let i = 0; i < 20; i++) st = step(st, { grounded: false });
check('  y después en el aire', st.state === 'air', st.state);
for (let i = 0; i < 20; i++) st = step(st, { grounded: false });
st = step(st, { grounded: true });
check('al caer quieta, el aterrizaje', st.state === 'land', st.state);
for (let i = 0; i < 30; i++) st = step(st, { grounded: true });
check('  y vuelve a quieta', st.state === 'idle', st.state);
let fall = { state: 'run', time: 1, airborne: 0 };
for (let i = 0; i < 40; i++) fall = step(fall, { grounded: false, speed: RUN_SPEED });
check('cayendo de una ladera sin saltar, también en el aire', fall.state === 'air', fall.state);
check('  y si cae corriendo, sigue corriendo (sin aterrizaje)', step(fall, { grounded: true, speed: RUN_SPEED }).state === 'run');
let bump = { state: 'walk', time: 1, airborne: 0 };
for (let i = 0; i < 5; i++) bump = step(bump, { grounded: false, speed: WALK_SPEED });
check('un bache de unos fotogramas no la pone en el aire', bump.state === 'walk', bump.state);
check('cada estado tiene su animación del modelo', ['idle', 'walk', 'run', 'jumpStart', 'air', 'land']
    .every((k) => typeof anim.CLIPS[k]?.name === 'string') && !anim.CLIPS.jumpStart.loop && !anim.CLIPS.land.loop && anim.CLIPS.walk.loop);
check('al ritmo de su velocidad: más lenta en el río, los pies no resbalan',
    anim.clipSpeed('walk', WALK_SPEED) === 1 && anim.clipSpeed('walk', WALK_SPEED * 0.6) < 1 && anim.clipSpeed('idle', 0) === 1);
let weights = { idle: 1 };
weights = anim.fadeWeights(weights, 'walk', 0.05, 0.15);
check('el fundido reparte el peso entre la que llega y la que se va', weights.walk > 0 && weights.idle > 0
    && near(weights.walk + weights.idle, 1), JSON.stringify(weights));
for (let i = 0; i < 5; i++) weights = anim.fadeWeights(weights, 'walk', 0.05, 0.15);
check('  y al terminar solo queda la nueva', JSON.stringify(weights) === JSON.stringify({ walk: 1 }), JSON.stringify(weights));

console.log('== con qué choca ==');
const treeList = trees({ spireList: spires() });
const trunks = trunkColliders(treeList);
check('un tronco por pino, en su sitio', trunks.length === treeList.length
    && trunks.every((t, i) => t.x === treeList[i].x && t.z === treeList[i].z && t.y < treeList[i].y));
check('  a la escala del pino', trunks.every((t, i) => near(t.radius, TRUNK_RADIUS * treeList[i].scale)));
check('  más estrechos que el hueco entre pinos casi siempre: se puede pasar entre ellos',
    trunks.every((t) => t.radius < 0.5));
check('ningún tronco tapa el punto de partida', trunks.every((t) => Math.hypot(t.x - spawn.x, t.z - spawn.z) > 3));
const walls = worldWalls();
check('cuatro paredes que cierran el mundo', walls.length === 4
    && walls.some((wl) => wl.z > 0 && wl.width === WORLD.size) && walls.some((wl) => wl.z < 0 && wl.width === WORLD.size)
    && walls.some((wl) => wl.x > 0 && wl.depth === WORLD.size) && walls.some((wl) => wl.x < 0 && wl.depth === WORLD.size));
check('  dentro del mundo y lejos de lo que se recorre', walls.every((wl) => Math.max(Math.abs(wl.x), Math.abs(wl.z)) < WORLD.size / 2
    && Math.max(Math.abs(wl.x), Math.abs(wl.z)) > WORLD.size * 0.4));
check('  más altas que el suelo junto a ellas', walls.every((wl) => wl.y + wl.height / 2 > heightAt(Math.sign(wl.x) * 185, Math.sign(wl.z) * 185) + 20));

console.log('== cámara ==');
const behind = camera.alphaBehind(0);
const o = camera.orbitOffset(behind, Math.PI / 2, 5);
check('mirando al norte, la cámara empieza al sur, detrás', near(o.x, 0, 1e-9) && near(o.z, -5, 1e-9) && near(o.y, 0, 1e-9), JSON.stringify(o));
const f = camera.cameraForward(behind);
check('  y su "adelante" es el norte (W la aleja de la cámara)', near(f.x, 0, 1e-9) && near(f.z, 1, 1e-9));
const east = camera.orbitOffset(camera.alphaBehind(Math.PI / 2), Math.PI / 2, 5);
check('mirando al este, la cámara queda al oeste', near(east.x, -5, 1e-9) && near(east.z, 0, 1e-9), JSON.stringify(east));
check('alto sobre el punto que mira, según la inclinación', camera.orbitOffset(0, 0.5, 4).y > camera.orbitOffset(0, 1.2, 4).y);
check('si algo tapa, salta delante de ello', camera.nextRadius(5, 5, 2, 1 / 60) < 2);
check('  y al quedar libre vuelve despacio', (() => {
    const r = camera.nextRadius(2, 5, Infinity, 1 / 60);
    return r > 2 && r < 2.5;
})());
check('  sin pasarse de lo que pidió la rueda', camera.nextRadius(4.99, 5, Infinity, 10) <= 5);
const flat = () => 0;
check('sobre un llano no se acerca', camera.radiusAboveGround({ x: 0, y: 1.85, z: 0 }, 0, 1.2, 5, flat) === 5);
// Con la pícara agachada en un hoyo (el punto que mira a 1 m del suelo) y la cámara bajo el horizonte.
const r = camera.radiusAboveGround({ x: 0, y: 1, z: 0 }, 0, 1.7, 8, flat);
const below = camera.orbitOffset(0, 1.7, r);
check('mirando desde abajo, se acerca hasta quedar sobre el suelo', r < 8 && 1 + below.y >= 0.35 - 1e-9, String(r));
const wall = (x) => (x > 2 ? 30 : 0); // una ladera muy alta a 2 m
check('  y con una ladera detrás, también', camera.radiusAboveGround({ x: 0, y: 1.85, z: 0 }, 0, 1.2, 6, wall) < 2.5);

console.log('== primera persona ==');
check('la otra vista', camera.otherView('third') === 'first' && camera.otherView('first') === 'third');
const eyes = { x: 10, y: 5.6, z: -3 };
for (const [alpha, beta] of [[-Math.PI / 2, 1.2], [0.4, 0.5], [2.5, 2.6]]) {
    const t = camera.firstPersonTarget(eyes, alpha, beta);
    const at = camera.orbitOffset(alpha, beta, 1);
    const placed = { x: t.x + at.x, y: t.y + at.y, z: t.z + at.z };
    check(`con alpha ${alpha.toFixed(2)} y beta ${beta}: la cámara queda en los ojos`,
        near(placed.x, eyes.x) && near(placed.y, eyes.y) && near(placed.z, eyes.z), JSON.stringify(placed));
}
const ahead = camera.firstPersonTarget(eyes, camera.alphaBehind(0), Math.PI / 2);
check('  y mira hacia donde miraba desde fuera (al norte, de frente)', near(ahead.x, eyes.x) && ahead.z > eyes.z && near(ahead.y, eyes.y),
    JSON.stringify(ahead));
const up = camera.firstPersonTarget(eyes, 0, camera.BETA_LIMITS.first[1]);
const down = camera.firstPersonTarget(eyes, 0, camera.BETA_LIMITS.first[0]);
check('en primera persona se mira al cielo y casi a los pies', up.y > eyes.y + 0.9 && down.y < eyes.y - 0.9, `${up.y} ${down.y}`);
check('  en tercera, la cámara no baja mucho del horizonte', camera.BETA_LIMITS.third[1] < Math.PI / 2 + 0.2);
check('al entrar en primera persona desde arriba, la vista sube hacia el horizonte (no se queda mirando el suelo)',
    camera.betaOnEnter('first', 1.2) > 1.4 && camera.betaOnEnter('first', 1.2) < Math.PI / 2);
check('  si ya miraba al horizonte o arriba, no se toca', camera.betaOnEnter('first', 1.6) === 1.6 && camera.betaOnEnter('first', 2.5) === 2.5);
check('al volver a tercera mirando al cielo, la cámara queda en su límite bajo', camera.betaOnEnter('third', 2.5) === camera.BETA_LIMITS.third[1]
    && camera.betaOnEnter('third', 1.2) === 1.2);
check('los ojos van más bajos que el punto que mira la cámara en tercera, y dentro de la cápsula de 1,7 m',
    camera.EYE_HEIGHT < camera.TARGET_HEIGHT && camera.EYE_HEIGHT < 1.7);
check('la capa de la pícara no la comparte ninguna malla del valle (las de Babylon usan 0x0FFFFFFF)',
    (camera.PLAYER_LAYER & 0x0FFFFFFF) === 0 && camera.PLAYER_LAYER !== 0);

console.log('== el interruptor de la vista ==');
function fakeElement() {
    const handlers = {};
    return {
        attributes: {}, hidden: true, focused: 0,
        setAttribute(name, value) { this.attributes[name] = value; },
        addEventListener(type, fn) { (handlers[type] ??= []).push(fn); },
        fire(type, event = {}) { for (const fn of handlers[type] ?? []) fn({ preventDefault() { this.prevented = true; }, ...event }); },
        focus() { this.focused++; },
    };
}
function fakeView() {
    const listeners = [];
    return {
        mode: 'third',
        toggle() { this.mode = camera.otherView(this.mode); listeners.forEach((fn) => fn(this.mode)); },
        onChange(fn) { listeners.push(fn); },
    };
}
const button = fakeElement();
const canvas = fakeElement();
const view = fakeView();
bindViewToggle(button, canvas, view);
check('el botón aparece, apagado (tercera persona)', button.hidden === false && button.attributes['aria-pressed'] === 'false');
button.fire('click');
check('pulsarlo pasa a primera persona y lo enciende', view.mode === 'first' && button.attributes['aria-pressed'] === 'true');
check('  y devuelve el foco al lienzo, para seguir con el teclado', canvas.focused === 1);
canvas.fire('keydown', { code: 'KeyV', repeat: false });
check('V en el lienzo vuelve a tercera, y el botón lo sigue', view.mode === 'third' && button.attributes['aria-pressed'] === 'false');
canvas.fire('keydown', { code: 'KeyV', repeat: true });
check('  mantener V pulsada no la hace parpadear', view.mode === 'third');
canvas.fire('keydown', { code: 'KeyW', repeat: false });
check('  las demás teclas no cambian la vista', view.mode === 'third');

console.log('== joystick táctil ==');
const { STICK_RADIUS, DEAD_ZONE, stickVector, knobOffset } = stickMath;
const thumb = { x: 100, y: 200 };
check('en el centro no empuja', stickVector(thumb, thumb).amount === 0);
check('  ni temblando dentro de la zona muerta', stickVector(thumb, { x: 100 + STICK_RADIUS * DEAD_ZONE * 0.9, y: 200 }).amount === 0);
const upPush = stickVector(thumb, { x: 100, y: 200 - STICK_RADIUS });
check('pulgar arriba en el borde: adelante a fondo', near(upPush.amount, 1) && near(upPush.y, 1) && near(upPush.x, 0), JSON.stringify(upPush));
const rightPush = stickVector(thumb, { x: 100 + STICK_RADIUS * 3, y: 200 });
check('  a la derecha y más allá del borde: a la derecha, a fondo y no más', near(rightPush.amount, 1) && near(rightPush.x, 1), JSON.stringify(rightPush));
const half = stickVector(thumb, { x: 100, y: 200 + STICK_RADIUS * 0.6 });
check('a medio camino hacia abajo: atrás, con empuje intermedio', half.y < 0 && half.amount > 0.3 && half.amount < 0.7, JSON.stringify(half));
check('el empuje crece desde 0 al salir de la zona muerta', stickVector(thumb, { x: 100 + STICK_RADIUS * (DEAD_ZONE + 0.01), y: 200 }).amount < 0.05);
const k = knobOffset(thumb, { x: 100 + STICK_RADIUS * 2, y: 200 });
check('el botón del joystick sigue al pulgar sin salirse del círculo', near(k.x, STICK_RADIUS) && near(k.y, 0)
    && JSON.stringify(knobOffset(thumb, { x: 110, y: 190 })) === JSON.stringify({ x: 10, y: -10 }));

console.log('== moverse con el joystick ==');
const stickWalk = input.desiredVelocity(held(), NORTH, 0, { x: 0, y: 0.7, amount: 0.7 });
check('empuje medio adelante: anda al norte', near(stickWalk.x, 0) && near(stickWalk.z, WALK_SPEED) && !stickWalk.running, JSON.stringify(stickWalk));
const slow = input.desiredVelocity(held(), NORTH, 0, { x: 0.3, y: 0, amount: 0.3 });
check('  con poco empuje, más despacio (y a la derecha)', slow.x > 0 && speedOf(slow) < WALK_SPEED, JSON.stringify(slow));
const stickRun = input.desiredVelocity(held(), NORTH, 0, { x: 0, y: 1, amount: 1 });
check('a fondo corre', stickRun.running && near(speedOf(stickRun), RUN_SPEED), JSON.stringify(stickRun));
check('  pero no dentro del río', !input.desiredVelocity(held(), NORTH, deep, { x: 0, y: 1, amount: 1 }).running);
check('sin empuje, quieta', speedOf(input.desiredVelocity(held(), NORTH, 0, { x: 0, y: 0, amount: 0 })) === 0);
check('si hay teclas, mandan las teclas', near(input.desiredVelocity(held('right'), NORTH, 0, { x: 0, y: 1, amount: 1 }).x, WALK_SPEED));

console.log('== controles táctiles ==');
function fakeNode() {
    const handlers = {};
    const classes = new Set();
    return {
        hidden: true, style: {}, captured: null,
        classList: { toggle(name, on) { if (on) classes.add(name); else classes.delete(name); }, has: (n) => classes.has(n) },
        addEventListener(type, fn) { (handlers[type] ??= []).push(fn); },
        fire(type, event = {}) { for (const fn of handlers[type] ?? []) fn({ preventDefault() {}, ...event }); },
        setPointerCapture(id) { this.captured = id; },
        getBoundingClientRect() { return { left: 10, top: 20 }; },
    };
}
const touch = { zone: fakeNode(), stick: fakeNode(), knob: fakeNode(), jumpButton: fakeNode() };
const pushes = [];
let jumps = 0;
bindTouchControls(touch, { onStick: (p) => pushes.push(p), onJump: () => { jumps++; } });
check('se muestran la zona del joystick y el botón de saltar', touch.zone.hidden === false && touch.jumpButton.hidden === false);
touch.zone.fire('pointerdown', { pointerId: 1, clientX: 110, clientY: 220 });
check('al tocar, el joystick se centra en el pulgar (en coordenadas de la zona)', touch.stick.style.left === '100px'
    && touch.stick.style.top === '200px' && touch.stick.classList.has('valley__stick--active'));
touch.zone.fire('pointermove', { pointerId: 1, clientX: 110, clientY: 220 - STICK_RADIUS });
const last = pushes.at(-1);
check('  al mover el pulgar arriba, empuja adelante a fondo', last && near(last.y, 1) && near(last.amount, 1), JSON.stringify(last));
touch.zone.fire('pointerdown', { pointerId: 2, clientX: 300, clientY: 300 });
touch.zone.fire('pointermove', { pointerId: 2, clientX: 400, clientY: 300 });
check('  un segundo dedo en la zona no cambia nada', near(pushes.at(-1).y, 1) && touch.stick.style.left === '100px');
touch.zone.fire('pointerup', { pointerId: 2 });
check('  y al levantarlo, el joystick sigue', pushes.at(-1) !== null);
touch.zone.fire('pointerup', { pointerId: 1 });
check('al soltar el pulgar, deja de empujar y el joystick vuelve a su sitio', pushes.at(-1) === null && touch.stick.style.left === ''
    && !touch.stick.classList.has('valley__stick--active') && touch.knob.style.transform === '');
touch.zone.fire('pointerdown', { pointerId: 3, clientX: 50, clientY: 50 });
touch.zone.fire('pointercancel', { pointerId: 3 });
check('si el navegador cancela el toque, también suelta', pushes.at(-1) === null);
touch.jumpButton.fire('pointerdown');
check('Saltar salta al bajar el dedo', jumps === 1);
touch.jumpButton.fire('click', { detail: 1 });
check('  y el clic que llega después no salta otra vez', jumps === 1);
touch.jumpButton.fire('click', { detail: 0 });
check('  pero con el teclado o un lector de pantalla (clic sin puntero), sí', jumps === 2);

console.log('== pantalla completa ==');
function fakeDoc(enabled) {
    const handlers = {};
    return {
        fullscreenEnabled: enabled, fullscreenElement: null, exits: 0,
        addEventListener(type, fn) { (handlers[type] ??= []).push(fn); },
        fire(type) { for (const fn of handlers[type] ?? []) fn(); },
        exitFullscreen() { this.exits++; return Promise.resolve(); },
    };
}
const fsButton = { ...fakeElement(), textContent: '' };
const fsStage = { requests: 0, requestFullscreen() { this.requests++; return Promise.resolve(); } };
const fsDoc = fakeDoc(true);
let resized = 0;
bindFullscreen(fsButton, fsStage, () => { resized++; }, fsDoc);
check('el botón aparece donde el navegador lo permite', fsButton.hidden === false && fsButton.textContent === 'Pantalla completa');
fsButton.fire('click');
check('pulsarlo pide la pantalla completa para el escenario', fsStage.requests === 1);
fsDoc.fullscreenElement = fsStage;
fsDoc.fire('fullscreenchange');
check('  al entrar, el texto dice cómo salir y el motor se ajusta', fsButton.textContent === 'Salir de pantalla completa' && resized === 1);
fsButton.fire('click');
check('  pulsarlo otra vez sale', fsDoc.exits === 1);
fsDoc.fullscreenElement = null;
fsDoc.fire('fullscreenchange');
check('  al salir, vuelve el texto y el motor se ajusta otra vez', fsButton.textContent === 'Pantalla completa' && resized === 2);
const noFs = { ...fakeElement(), textContent: '' };
bindFullscreen(noFs, fsStage, () => {}, fakeDoc(false));
check('donde no se permite (el iPhone), el botón no aparece', noFs.hidden === true);

finish();
