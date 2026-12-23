/**
 * La malla del terreno: una rejilla de WORLD.size de lado cuyas alturas salen de heightAt (terrain.js) y cuyos colores van
 * por vértice: lecho bajo el agua, verde en la orilla, roca en lo empinado y pasto dorado con manchas de luz y de sombra.
 */
import { fbm, lerp, smoothstep } from './noise.js';
import { WORLD, heightAt } from './terrain.js';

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

    const material = new BABYLON.StandardMaterial('terrain-material', scene);
    material.diffuseColor = new BABYLON.Color3(1, 1, 1); // el color lo ponen los vértices
    material.specularColor = new BABYLON.Color3(0, 0, 0); // el pasto no brilla
    ground.material = material;
    ground.freezeWorldMatrix();
    return ground;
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
