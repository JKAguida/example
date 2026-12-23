/**
 * La malla del terreno: una rejilla de WORLD.size de lado cuyas alturas salen de heightAt (terrain.js). El color grande va
 * por vértice (lecho bajo el agua, verde en la orilla, roca en lo empinado y pasto dorado con manchas de luz y de sombra);
 * el detalle fino lo ponen tres texturas generadas en código (pasto, roca y arena) que TerrainMaterial mezcla según el
 * mapa de terrain-mix.js, con su relieve.
 */
import { DETAIL_MEAN } from './detail-textures.js';
import { fbm, lerp, smoothstep } from './noise.js';
import { MIX_SIZE, mixMapPixels } from './terrain-mix.js';
import { WORLD, heightAt } from './terrain.js';
import { detailTexture, textureFromPixels } from './textures.js';

/** Cada cuántos metros se repite cada textura de detalle sobre el suelo. */
const TILE_METERS = { grass: 3, rock: 6, sand: 2.5 };

/** Una celda cada 2 m: 40 401 vértices, suficiente para las colinas y barato en el móvil. */
const SUBDIVISIONS = 200;

export function createTerrainMesh(scene, palette, BABYLON) {
    const ground = BABYLON.MeshBuilder.CreateGround('terrain', {
        width: WORLD.size,
        height: WORLD.size,
        subdivisions: SUBDIVISIONS,
        updatable: true,
    }, scene);

    const positions = ground.getVerticesData(BABYLON.VertexBuffer.PositionKind);
    for (let i = 0; i < positions.length; i += 3) {
        positions[i + 1] = heightAt(positions[i], positions[i + 2]);
    }
    const normals = [];
    BABYLON.VertexData.ComputeNormals(positions, ground.getIndices(), normals);
    ground.updateVerticesData(BABYLON.VertexBuffer.PositionKind, positions);
    ground.updateVerticesData(BABYLON.VertexBuffer.NormalKind, normals);
    ground.setVerticesData(BABYLON.VertexBuffer.ColorKind, vertexColors(positions, normals, palette));
    // Las alturas cambian la caja que lo envuelve: sin esto, Babylon lo daría por fuera de la vista desde las colinas.
    ground.refreshBoundingInfo();

    ground.material = terrainMaterial(scene, BABYLON);
    ground.freezeWorldMatrix();
    return ground;
}

/**
 * TerrainMaterial: el rojo del mapa de mezcla multiplica el pasto, el verde lo cambia por roca y el azul por arena (ver
 * terrain-mix.js). Las texturas son máscaras de gris alrededor de DETAIL_MEAN que multiplican el color de los vértices;
 * diffuseColor lo compensa para que el conjunto no se oscurezca.
 */
function terrainMaterial(scene, BABYLON) {
    const material = new BABYLON.TerrainMaterial('terrain-material', scene);
    material.mixTexture = textureFromPixels('terrain-mix', mixMapPixels(), MIX_SIZE, scene, BABYLON, { repeat: false });
    const layers = [['grass', 1], ['rock', 2], ['sand', 3]];
    for (const [kind, slot] of layers) {
        const { luminance, normal } = detailTexture(kind, scene, BABYLON, { uScale: WORLD.size / TILE_METERS[kind] });
        material[`diffuseTexture${slot}`] = luminance;
        material[`bumpTexture${slot}`] = normal;
    }
    const compensation = 1 / DETAIL_MEAN;
    material.diffuseColor = new BABYLON.Color3(compensation, compensation, compensation);
    material.specularColor = new BABYLON.Color3(0, 0, 0); // el pasto no brilla
    return material;
}

/** Cuatro números (RGBA) por vértice, a partir de su altura, su inclinación (normal.y) y dos ruidos para las manchas. */
function vertexColors(positions, normals, palette) {
    const colors = new Float32Array((positions.length / 3) * 4);
    for (let v = 0, i = 0; i < positions.length; i += 3, v += 4) {
        const x = positions[i], y = positions[i + 1], z = positions[i + 2];
        const flatness = normals[i + 1]; // 1 en llano, menos cuanto más empinado

        // El pasto: dorado con manchas más oscuras y, encima, los parches de luz de la imagen.
        const patches = fbm(x * 0.03, z * 0.03, { octaves: 3, seed: WORLD.seed + 11 });
        const glints = smoothstep(0.62, 0.72, fbm(x * 0.06, z * 0.06, { octaves: 2, seed: WORLD.seed + 13 }));
        let color = mix(palette.pastoSombra, palette.pasto, smoothstep(0.3, 0.6, patches));
        color = mix(color, palette.pastoLuz, glints * 0.8);

        // La orilla verdea al acercarse al agua, y lo empinado deja ver la roca.
        color = mix(color, palette.pastoVerde, 1 - smoothstep(WORLD.waterLevel + 0.4, WORLD.waterLevel + 2.5, y));
        color = mix(color, palette.roca, 1 - smoothstep(0.72, 0.86, flatness));
        // Bajo el agua, el lecho.
        color = mix(color, palette.lecho, 1 - smoothstep(WORLD.waterLevel - 0.6, WORLD.waterLevel + 0.2, y));

        colors[v] = color[0];
        colors[v + 1] = color[1];
        colors[v + 2] = color[2];
        colors[v + 3] = 1;
    }
    return colors;
}

/** Mezcla dos colores (Color3 o [r, g, b]) y devuelve [r, g, b]. */
function mix(a, b, t) {
    const ca = Array.isArray(a) ? a : [a.r, a.g, a.b];
    const cb = Array.isArray(b) ? b : [b.r, b.g, b.b];
    return [lerp(ca[0], cb[0], t), lerp(ca[1], cb[1], t), lerp(ca[2], cb[2], t)];
}
