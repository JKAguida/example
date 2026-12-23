/**
 * El río: un solo plano de agua a la altura WORLD.waterLevel que cubre todo el mundo. El terreno queda por encima salvo en
 * el cauce, así que solo se ve donde está el río. Usa WaterMaterial (librería de materiales de Babylon), que refleja y
 * deja ver el fondo, con un mapa de ondas generado aquí mismo con el ruido del valle (sin descargar ninguna imagen).
 */
import { fbm } from './noise.js';
import { WORLD } from './terrain.js';

/** Resolución de las texturas de reflejo y refracción: el agua dibuja la escena dos veces más, a este tamaño. */
const RENDER_TARGET_SIZE = 512;

export function createWater(scene, palette, BABYLON, { reflected = [] } = {}) {
    const water = BABYLON.MeshBuilder.CreateGround('water', { width: WORLD.size, height: WORLD.size, subdivisions: 1 }, scene);
    water.position.y = WORLD.waterLevel;
    water.isPickable = false;

    const material = new BABYLON.WaterMaterial('water-material', scene,
        new BABYLON.Vector2(RENDER_TARGET_SIZE, RENDER_TARGET_SIZE));
    material.bumpTexture = waveNormalMap(scene, BABYLON);
    material.bumpHeight = 0.12;
    material.windForce = -4; // negativo: las ondas bajan con la corriente, hacia el sur
    material.windDirection = new BABYLON.Vector2(0, 1);
    material.waveHeight = 0; // el plano no se deforma: solo las ondas del mapa
    material.waveLength = 0.08;
    material.waterColor = palette.agua;
    material.colorBlendFactor = 0.45;
    material.backFaceCulling = true;
    for (const mesh of reflected) material.addToRenderList(mesh);

    water.material = material;
    return water;
}

/**
 * Un mapa de normales de 256 × 256 que se repite sin costuras: cada píxel guarda hacia dónde se inclina la superficie del
 * agua en ese punto, calculado a partir de un ruido periódico. No es un color de la paleta: son direcciones codificadas en
 * RGB, como en cualquier mapa de normales.
 */
function waveNormalMap(scene, BABYLON) {
    const size = 256;
    const period = 8; // celdas de ruido por lado: con periodo, el borde derecho empalma con el izquierdo
    const height = (px, py) => fbm((px / size) * period, (py / size) * period, { octaves: 3, seed: WORLD.seed + 21, period });

    const texture = new BABYLON.DynamicTexture('water-waves', { width: size, height: size }, scene, true);
    const context = texture.getContext();
    const image = context.createImageData(size, size);
    const strength = 6;
    for (let py = 0; py < size; py++) {
        for (let px = 0; px < size; px++) {
            const dx = (height((px + 1) % size, py) - height((px - 1 + size) % size, py)) * strength;
            const dy = (height(px, (py + 1) % size) - height(px, (py - 1 + size) % size)) * strength;
            const length = Math.hypot(dx, dy, 1);
            const o = (py * size + px) * 4;
            image.data[o] = ((-dx / length) * 0.5 + 0.5) * 255;
            image.data[o + 1] = ((-dy / length) * 0.5 + 0.5) * 255;
            image.data[o + 2] = ((1 / length) * 0.5 + 0.5) * 255;
            image.data[o + 3] = 255;
        }
    }
    context.putImageData(image, 0, 0);
    texture.update();
    texture.wrapU = BABYLON.Texture.WRAP_ADDRESSMODE;
    texture.wrapV = BABYLON.Texture.WRAP_ADDRESSMODE;
    return texture;
}
