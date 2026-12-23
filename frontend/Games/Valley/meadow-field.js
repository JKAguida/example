/**
 * Las flores y las piedrecitas alrededor de la cámara: los modelos generados (assets/meadow.glb, de tools/valley-assets/)
 * repetidos con instancias finas, una malla por especie de flor y por grupo de piedras. Dónde va cada una lo dice
 * meadow.js; como el pasto, la lista se rehace cuando la cámara cambia de celda, y las del borde se encogen para que el
 * primer plano se vaya acabando en vez de cortarse en un círculo. Las flores se mecen con el mismo viento que el pasto.
 * No proyectan sombras (son pequeñas y muchas) pero las reciben.
 */
import { GRASS_CELL, cellOf, cellsAround } from './grass.js';
import { createWindPlugin } from './grass-field.js';
import { meadowCell } from './meadow.js';
import { flowerColors } from './model-colors.js';
import { modelMesh, rockMaterial, rockMesh } from './rock-models.js';

/** meadowModels: las piezas de meadow.glb (parseGlb). */
export function createMeadowField(scene, camera, palette, { spireList, meadowModels, quality }, BABYLON) {
    const names = Object.keys(meadowModels).sort();
    const flowerMaterial = new BABYLON.StandardMaterial('flower-material', scene);
    flowerMaterial.specularColor = new BABYLON.Color3(0, 0, 0);
    flowerMaterial.backFaceCulling = false; // pétalos y hojas son láminas
    const wind = createWindPlugin(flowerMaterial, BABYLON);
    const flowers = names.filter((n) => n.startsWith('flower-')).map((name) => {
        const model = meadowModels[name];
        return modelMesh(name, model, flowerColors(model.attributes.COLOR_0, palette, model.extras), flowerMaterial, scene, BABYLON);
    });
    const pebbleMaterial = rockMaterial('pebble-material', scene, BABYLON, { tileSize: 0.5 });
    const pebbles = names.filter((n) => n.startsWith('pebbles-')).map((name) => rockMesh(name, meadowModels[name], palette, pebbleMaterial, scene, BABYLON));
    for (const mesh of [...flowers, ...pebbles]) {
        mesh.receiveShadows = true;
        mesh.isPickable = false;
    }

    const cache = new Map();
    const cell = (cx, cz) => {
        const key = `${cx},${cz}`;
        if (!cache.has(key)) cache.set(key, meadowCell(cx, cz, { ...quality, spireList }));
        return cache.get(key);
    };

    const matrix = new BABYLON.Matrix();
    const scaling = new BABYLON.Vector3();
    const translation = new BABYLON.Vector3();
    function place(meshes, items, position) {
        const radius = quality.grassRadius;
        meshes.forEach((mesh, kind) => {
            const mine = items.filter((item) => item.kind === kind);
            mesh.isVisible = mine.length > 0; // sin copias, Babylon dibujaría la malla original en el origen
            if (mine.length === 0) return;
            const buffer = new Float32Array(mine.length * 16);
            mine.forEach((item, i) => {
                const fade = 1 - smooth(radius * 0.6, radius + GRASS_CELL, Math.hypot(item.x - position.x, item.z - position.z));
                const s = item.scale * fade;
                scaling.set(s, s, s);
                translation.set(item.x, item.y - 0.02, item.z);
                BABYLON.Matrix.ComposeToRef(scaling, BABYLON.Quaternion.RotationYawPitchRoll(item.rotation, 0, 0), translation, matrix);
                matrix.copyToArray(buffer, i * 16);
            });
            mesh.thinInstanceSetBuffer('matrix', buffer, 16, false);
            mesh.thinInstanceRefreshBoundingInfo(false);
        });
    }

    let currentCell = null;
    let time = 0;
    scene.onBeforeRenderObservable.add(() => {
        time += scene.getEngine().getDeltaTime() / 1000;
        wind.time = time;
        const position = camera.globalPosition;
        const key = cellOf(position.x, position.z).join(',');
        if (key === currentCell) return;
        currentCell = key;
        const cells = cellsAround(position.x, position.z, quality.grassRadius + GRASS_CELL).map(([cx, cz]) => cell(cx, cz));
        place(flowers, cells.flatMap((c) => c.flowers), position);
        place(pebbles, cells.flatMap((c) => c.pebbles), position);
    });
    return [...flowers, ...pebbles];
}

function smooth(edge0, edge1, x) {
    const t = Math.min(1, Math.max(0, (x - edge0) / (edge1 - edge0)));
    return t * t * (3 - 2 * t);
}
