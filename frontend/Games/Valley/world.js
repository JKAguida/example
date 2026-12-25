/**
 * Arma el valle completo en un lienzo: cielo y luces, terreno, río, agujas con cristales, pinos, piedras, pasto, flores y
 * piedrecitas, sombras del sol y el acabado de la imagen, y una cámara provisional para recorrerlo (en la entrega 2 la
 * reemplaza el jugador).
 * No sabe nada de la sesión ni de la API: recibe el lienzo y devuelve el motor y la escena. Usa la global BABYLON
 * (babylon.js) y los materiales de babylonjs.materials.min.js, que valley.html carga antes. Es asíncrono: las rocas son
 * modelos generados (assets/*.glb) que se descargan mientras se arman el cielo y el terreno.
 */
import { valleyPalette } from './palette.js';
import { createSky } from './sky.js';
import { createAtmosphere } from './atmosphere.js';
import { createTerrainMesh } from './terrain-mesh.js';
import { createWater } from './water.js';
import { createSpires } from './spires.js';
import { createPines } from './pines.js';
import { createBoulders } from './boulders.js';
import { createShadows } from './shadows.js';
import { createPostProcess } from './postprocess.js';
import { createGodRays } from './godrays.js';
import { createGrassField } from './grass-field.js';
import { createMeadowField } from './meadow-field.js';
import { qualityFor } from './quality.js';
import { loadGlb } from './rock-models.js';
import { boulders, spawnPoint, spires, trees } from './layout.js';
import { WORLD, heightAt } from './terrain.js';

/** Altura de los ojos sobre el suelo, en metros. */
const EYE_HEIGHT = 1.7;

export async function createWorld(canvas) {
    const BABYLON = window.BABYLON;
    const models = Promise.all([
        loadGlb(new URL('./assets/spires.glb', import.meta.url)),
        loadGlb(new URL('./assets/crystals.glb', import.meta.url)),
        loadGlb(new URL('./assets/boulders.glb', import.meta.url)),
        loadGlb(new URL('./assets/pines.glb', import.meta.url)),
        loadGlb(new URL('./assets/meadow.glb', import.meta.url)),
    ]);
    // Con antialias; sin adaptToDeviceRatio: en pantallas muy densas dibuja a la resolución CSS, que basta para un
    // paisaje y ahorra mucho trabajo en el móvil.
    const engine = new BABYLON.Engine(canvas, true, {}, false);
    const scene = new BABYLON.Scene(engine);
    scene.skipPointerMovePicking = true; // nada en el valle se selecciona con el ratón

    const palette = valleyPalette(BABYLON);
    const quality = qualityFor({ isMobile: Boolean(engine.hostInformation?.isMobile) });
    const { sky, sunLight } = createSky(scene, palette, BABYLON);
    createAtmosphere(scene, palette, sunLight.direction.scale(-1), BABYLON); // hacia el sol
    const terrain = createTerrainMesh(scene, palette, BABYLON);

    const [spireModels, crystalModels, boulderModels, pineModels, meadowModels] = await models;
    const spireList = spires();
    const { rocks, crystals } = createSpires(scene, palette, spireList, { spireModels, crystalModels }, BABYLON);
    const pines = createPines(scene, palette, { treeList: trees({ spireList }), pineModels, quality }, BABYLON);
    const boulderMeshes = createBoulders(scene, palette, { boulderList: boulders({ spireList }), boulderModels }, BABYLON);

    const solids = [terrain, ...rocks, ...pines.meshes, ...boulderMeshes];
    createWater(scene, palette, BABYLON, { reflected: [sky, ...solids, ...crystals] });
    createShadows(scene, sunLight, { casters: solids, receivers: solids }, quality, BABYLON);

    const camera = provisionalCamera(scene, canvas, BABYLON);
    pines.update(camera.position); // la primera lista de pinos cercanos, antes del primer fotograma
    scene.onBeforeRenderObservable.add(() => pines.update(camera.position));
    createGrassField(scene, camera, palette, { spireList, quality }, BABYLON);
    createMeadowField(scene, camera, palette, { spireList, meadowModels, quality }, BABYLON);
    createPostProcess(scene, camera, palette, quality, BABYLON);
    createGodRays(scene, camera, palette, quality, sunLight.direction.scale(-1), BABYLON); // tras el pipeline

    engine.runRenderLoop(() => scene.render());
    return { engine, scene, camera };
}

/**
 * Cámara provisional para mirar el valle mientras no hay jugador: WASD o flechas para moverse, E y Q para subir y bajar,
 * arrastrar para mirar. Empieza en el punto de partida mirando río arriba, y nunca baja del suelo ni sale del mundo.
 */
function provisionalCamera(scene, canvas, BABYLON) {
    const spawn = spawnPoint();
    const start = new BABYLON.Vector3(spawn.x, spawn.y + EYE_HEIGHT + 3, spawn.z);
    const camera = new BABYLON.UniversalCamera('provisional-camera', start, scene);
    camera.setTarget(new BABYLON.Vector3(spawn.x - 10, spawn.y + 6, spawn.z + 120));
    camera.minZ = 0.1;
    camera.maxZ = 1500;
    camera.speed = 0.7;
    camera.angularSensibility = 2500;
    camera.keysUp.push(87); // W
    camera.keysDown.push(83); // S
    camera.keysLeft.push(65); // A
    camera.keysRight.push(68); // D
    camera.keysUpward.push(69); // E
    camera.keysDownward.push(81); // Q
    camera.attachControl(canvas, true);

    const limit = WORLD.size / 2 - 5;
    scene.onBeforeRenderObservable.add(() => {
        const p = camera.position;
        p.x = Math.min(limit, Math.max(-limit, p.x));
        p.z = Math.min(limit, Math.max(-limit, p.z));
        p.y = Math.min(120, Math.max(heightAt(p.x, p.z) + EYE_HEIGHT, p.y));
    });
    return camera;
}
