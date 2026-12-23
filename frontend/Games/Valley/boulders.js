/**
 * Las piedras sueltas: modelos generados (assets/boulders.glb, de tools/valley-assets/), seis variantes repetidas con
 * instancias finas (un dibujo por variante).
 */
import { placeRocks, rockMaterial, rockMesh } from './rock-models.js';

/** boulderModels: las piezas de boulders.glb (parseGlb). Devuelve una malla por variante. */
export function createBoulders(scene, palette, { boulderList, boulderModels }, BABYLON) {
    // Escala uniforme: con una deformada, la luz de las caras saldría torcida. La variedad de formas la dan las variantes.
    const variants = Object.keys(boulderModels).sort();
    const material = rockMaterial('boulder-material', scene, BABYLON, { tileSize: 1.6 });
    const boulders = [];
    variants.forEach((name, variant) => {
        const mine = boulderList.filter((_, index) => index % variants.length === variant);
        if (mine.length === 0) return;
        const mesh = rockMesh(name, boulderModels[name], palette, material, scene, BABYLON);
        // El modelo ya trae su parte enterrada bajo y = 0; se hunde algo más por si el suelo baja hacia un lado.
        placeRocks(mesh, mine.map((b) => ({ x: b.x, y: b.y - b.size * 0.15, z: b.z, scale: b.size, rotation: b.rotation })), BABYLON);
        boulders.push(mesh);
    });
    return boulders;
}
