/**
 * La física del valle con Havok: arranca el motor y arma lo que no se mueve y contra lo que choca la pícara. El suelo
 * es la propia malla del terreno (las mismas alturas que se ven, de heightAt); cada aguja choca con su modelo tal cual
 * (puede pegarse a la roca y meterse en sus huecos); cada piedra, con su envoltura convexa (casi idéntica: son
 * redondeadas); cada pino, con un cilindro en el tronco; y el borde del mundo, con cuatro paredes invisibles. El pasto,
 * las flores, las piedrecitas y los cristales no chocan.
 *
 * Usa las globales BABYLON y HavokPhysics (HavokPhysics_umd.js, que valley.html carga antes). El .wasm de Havok (2 MB)
 * se pide aparte; el servidor tiene que darlo como application/wasm.
 */
import { trunkColliders, worldWalls } from './colliders.js';

/** Descarga y compila Havok. Se llama al empezar, en paralelo con los modelos. */
export function loadHavok() {
    const wasm = new URL('../../lib/havok/HavokPhysics.wasm', import.meta.url).href;
    return window.HavokPhysics({ locateFile: () => wasm });
}

/**
 * Activa la física en la escena y crea los cuerpos fijos. `rocks`: { spires, boulders }, cada uno una lista de
 * { name, model, placements } (la variante, la pieza del .glb y dónde va cada copia: { x, y, z, scale, rotation }, como placeRocks).
 */
export function createPhysics(scene, havok, { terrain, rocks, treeList }, BABYLON) {
    // La gravedad de la escena solo la usarían cuerpos que caen; la pícara lleva la suya (player-input.js).
    scene.enablePhysics(new BABYLON.Vector3(0, -9.81, 0), new BABYLON.HavokPlugin(true, havok));

    staticBody('terrain-body', new BABYLON.PhysicsShapeMesh(terrain, scene), {}, scene, BABYLON);

    for (const { name, model, placements } of rocks.spires) {
        rockBodies(name, model, placements, (helper) => new BABYLON.PhysicsShapeMesh(helper, scene), scene, BABYLON);
    }
    for (const { name, model, placements } of rocks.boulders) {
        rockBodies(name, model, placements, (helper) => new BABYLON.PhysicsShapeConvexHull(helper, scene), scene, BABYLON);
    }

    // Un cilindro por pino, a su escala (Havok no escala las formas, así que no se puede compartir uno).
    for (const [index, trunk] of trunkColliders(treeList).entries()) {
        const shape = new BABYLON.PhysicsShapeCylinder(
            new BABYLON.Vector3(0, 0, 0), new BABYLON.Vector3(0, trunk.height, 0), trunk.radius, scene);
        staticBody(`trunk-body-${index}`, shape, { position: trunk }, scene, BABYLON);
    }

    for (const [index, wall] of worldWalls().entries()) {
        const shape = new BABYLON.PhysicsShapeBox(BABYLON.Vector3.Zero(), BABYLON.Quaternion.Identity(),
            new BABYLON.Vector3(wall.width, wall.height, wall.depth), scene);
        staticBody(`wall-body-${index}`, shape, { position: wall }, scene, BABYLON);
    }
}

/**
 * Un cuerpo fijo con una forma, en un nodo propio (sin malla que dibujar). `position` y `rotation` (giro en el eje
 * vertical, en radianes) colocan el nodo; la forma va en sus coordenadas.
 */
function staticBody(name, shape, { position, rotation = 0 }, scene, BABYLON) {
    const node = new BABYLON.TransformNode(name, scene);
    if (position) node.position.set(position.x, position.y, position.z);
    node.rotationQuaternion = BABYLON.Quaternion.RotationYawPitchRoll(rotation, 0, 0);
    node.freezeWorldMatrix();
    const body = new BABYLON.PhysicsBody(node, BABYLON.PhysicsMotionType.STATIC, false, scene);
    body.shape = shape;
    return body;
}

/**
 * Los cuerpos de las copias de un modelo de roca. Havok no escala formas, así que cada copia tiene la suya: se arma
 * desde una malla auxiliar (solo posiciones e índices, nunca se dibuja) con la escala de esa copia, que Babylon hornea en
 * los vértices; el giro y la posición los pone el nodo del cuerpo. La malla auxiliar se tira al terminar.
 */
function rockBodies(prefix, model, placements, makeShape, scene, BABYLON) {
    const helper = new BABYLON.Mesh(`${prefix}-collider-source`, scene);
    const data = new BABYLON.VertexData();
    data.positions = model.attributes.POSITION;
    data.indices = model.indices;
    data.applyToMesh(helper);
    helper.setEnabled(false);
    placements.forEach((p, index) => {
        helper.scaling.setAll(p.scale);
        staticBody(`${prefix}-body-${index}`, makeShape(helper), { position: p, rotation: p.rotation }, scene, BABYLON);
    });
    helper.dispose();
}
