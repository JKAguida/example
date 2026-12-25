/**
 * Arma el valle completo en un lienzo: cielo y luces, terreno, río, agujas con cristales, pinos, piedras, pasto, flores y
 * piedrecitas, sombras del sol y el acabado de la imagen; la física (Havok) y la pícara, con la cámara que la sigue.
 * No sabe nada de la sesión ni de la API: recibe el lienzo y devuelve el motor, la escena, la cámara con su vista (tercera
 * o primera persona) y la pícara. Usa las
 * globales BABYLON (babylon.js, con los materiales y el cargador de glTF) y HavokPhysics, que valley.html carga antes. Es
 * asíncrono: las rocas son modelos generados (assets/*.glb) que se descargan, junto con Havok y la pícara, mientras se
 * arman el cielo y el terreno.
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
import { createFollowCamera } from './follow-camera.js';
import { createPhysics, loadHavok } from './physics.js';
import { createPlayer, loadRogue } from './player.js';
import { qualityFor } from './quality.js';
import { loadGlb } from './rock-models.js';
import { boulders, spawnPoint, spires, trees } from './layout.js';

export async function createWorld(canvas) {
    const BABYLON = window.BABYLON;
    const models = Promise.all([
        loadGlb(new URL('./assets/spires.glb', import.meta.url)),
        loadGlb(new URL('./assets/crystals.glb', import.meta.url)),
        loadGlb(new URL('./assets/boulders.glb', import.meta.url)),
        loadGlb(new URL('./assets/pines.glb', import.meta.url)),
        loadGlb(new URL('./assets/meadow.glb', import.meta.url)),
    ]);
    const havokReady = loadHavok();
    // Con antialias; sin adaptToDeviceRatio: en pantallas muy densas dibuja a la resolución CSS, que basta para un
    // paisaje y ahorra mucho trabajo en el móvil.
    const engine = new BABYLON.Engine(canvas, true, {}, false);
    const scene = new BABYLON.Scene(engine);
    scene.skipPointerMovePicking = true; // nada en el valle se selecciona con el ratón

    const rogueReady = loadRogue(scene, BABYLON);

    const palette = valleyPalette(BABYLON);
    const quality = qualityFor({ isMobile: Boolean(engine.hostInformation?.isMobile) });
    const { sky, sunLight } = createSky(scene, palette, BABYLON);
    createAtmosphere(scene, palette, sunLight.direction.scale(-1), BABYLON); // hacia el sol
    const terrain = createTerrainMesh(scene, palette, BABYLON);

    const [spireModels, crystalModels, boulderModels, pineModels, meadowModels] = await models;
    const spireList = spires();
    const treeList = trees({ spireList });
    const spireParts = createSpires(scene, palette, spireList, { spireModels, crystalModels }, BABYLON);
    const { rocks, crystals } = spireParts;
    const pines = createPines(scene, palette, { treeList, pineModels, quality }, BABYLON);
    const boulderParts = createBoulders(scene, palette, { boulderList: boulders({ spireList }), boulderModels }, BABYLON);

    const solids = [terrain, ...rocks, ...pines.meshes, ...boulderParts.meshes];
    const water = createWater(scene, palette, BABYLON, { reflected: [sky, ...solids, ...crystals] });
    const shadows = createShadows(scene, sunLight, { casters: solids, receivers: solids }, quality, BABYLON);

    createPhysics(scene, await havokReady, {
        terrain,
        rocks: { spires: spireParts.colliders, boulders: boulderParts.colliders },
        treeList,
    }, BABYLON);
    const player = createPlayer(scene, canvas, { container: await rogueReady, spawn: spawnPoint() }, BABYLON);
    const { camera, view } = createFollowCamera(scene, canvas, {
        follow: () => player.feet,
        startYaw: player.yaw,
        mobile: Boolean(engine.hostInformation?.isMobile),
    }, BABYLON);
    player.useCamera(camera, view);
    for (const mesh of player.meshes) {
        shadows.addShadowCaster(mesh, false);
        mesh.receiveShadows = true;
        water.material.addToRenderList(mesh);
    }

    pines.update(camera.position); // la primera lista de pinos cercanos, antes del primer fotograma
    scene.onBeforeRenderObservable.add(() => pines.update(camera.position));
    createGrassField(scene, camera, palette, { spireList, quality }, BABYLON);
    createMeadowField(scene, camera, palette, { spireList, meadowModels, quality }, BABYLON);
    createPostProcess(scene, camera, palette, quality, BABYLON);
    createGodRays(scene, camera, palette, quality, sunLight.direction.scale(-1), BABYLON); // tras el pipeline

    engine.runRenderLoop(() => scene.render());
    return { engine, scene, camera, view, player };
}
