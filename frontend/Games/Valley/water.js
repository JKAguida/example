/**
 * El río: un solo plano de agua a la altura WORLD.waterLevel que cubre todo el mundo. El terreno queda por encima salvo en
 * el cauce, así que solo se ve donde está el río. Usa WaterMaterial (librería de materiales de Babylon), que refleja y
 * deja ver el fondo, con un mapa de ondas generado aquí mismo con el ruido del valle (sin descargar ninguna imagen).
 */
import { normalPixels } from './detail-textures.js';
import { fbm } from './noise.js';
import { WORLD } from './terrain.js';
import { textureFromPixels } from './textures.js';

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
 * Un mapa de normales de 256 × 256 que se repite sin costuras, calculado a partir de un ruido periódico con las mismas
 * funciones que las texturas de detalle (detail-textures.js). No es un color de la paleta: son direcciones codificadas
 * en RGB, como en cualquier mapa de normales.
 */
function waveNormalMap(scene, BABYLON) {
    const size = 256;
    const period = 8; // celdas de ruido por lado: con periodo, el borde derecho empalma con el izquierdo
    const heights = new Float32Array(size * size);
    for (let py = 0; py < size; py++) {
        for (let px = 0; px < size; px++) {
            heights[py * size + px] = fbm((px / size) * period, (py / size) * period, { octaves: 3, seed: WORLD.seed + 21, period });
        }
    }
    return textureFromPixels('water-waves', normalPixels(heights, size, 6), size, scene, BABYLON);
}
