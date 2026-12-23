/**
 * Los pinos y las piedras sueltas. Cada uno se modela una vez y se repite con instancias "finas" (thin instances): una sola
 * malla y una matriz por copia, así cientos de pinos cuestan un único dibujo.
 */
import { DETAIL_MEAN } from './detail-textures.js';
import { valueNoise } from './noise.js';
import { detailTexture } from './textures.js';

export function createVegetation(scene, palette, { treeList, boulderList }, BABYLON) {
    const pine = pineMesh(scene, palette, BABYLON);
    placeInstances(pine, treeList.map((t) => ({
        x: t.x, y: t.y - 0.2, z: t.z, scale: [t.scale, t.scale, t.scale], rotation: t.rotation,
    })), BABYLON);

    const boulder = boulderMesh(scene, palette, BABYLON);
    placeInstances(boulder, boulderList.map((b) => ({
        // Medio hundida: asoma del suelo o del agua en vez de posarse encima.
        x: b.x, y: b.y - b.size * b.stretch * 0.35, z: b.z, scale: [b.size, b.size * b.stretch, b.size * 1.1], rotation: b.rotation,
    })), BABYLON);

    return { pine, boulder };
}

/** Un pino low-poly: tronco y tres conos de copa, cada parte con su color en los vértices, y caras planas. */
function pineMesh(scene, palette, BABYLON) {
    const parts = [];
    const trunk = BABYLON.MeshBuilder.CreateCylinder('pine-trunk', { height: 2.2, diameterTop: 0.3, diameterBottom: 0.45, tessellation: 6 }, scene);
    trunk.position.y = 1.1;
    paint(trunk, palette.tronco, BABYLON);
    parts.push(trunk);

    const tiers = [
        { y: 3.2, height: 4.2, diameter: 3.6, color: palette.pino },
        { y: 5.2, height: 3.6, diameter: 2.8, color: palette.pinoClaro },
        { y: 7.0, height: 3.0, diameter: 1.9, color: palette.pino },
    ];
    for (const tier of tiers) {
        const cone = BABYLON.MeshBuilder.CreateCylinder('pine-tier', {
            height: tier.height, diameterTop: 0, diameterBottom: tier.diameter, tessellation: 7,
        }, scene);
        cone.position.y = tier.y;
        paint(cone, tier.color, BABYLON);
        parts.push(cone);
    }

    const pine = BABYLON.Mesh.MergeMeshes(parts, true);
    pine.name = 'pines';
    pine.convertToFlatShadedMesh();
    pine.material = vertexColorMaterial('pine-material', scene, BABYLON);
    return pine;
}

/** Una piedra: un icosaedro facetado, deformado con ruido para que cada cara tenga su inclinación. */
function boulderMesh(scene, palette, BABYLON) {
    const boulder = BABYLON.MeshBuilder.CreateIcoSphere('boulders', { radius: 1, subdivisions: 1, flat: true, updatable: true }, scene);
    const positions = boulder.getVerticesData(BABYLON.VertexBuffer.PositionKind);
    for (let i = 0; i < positions.length; i += 3) {
        // Depende solo de la posición: los vértices repetidos de caras vecinas se mueven igual y no se abren grietas.
        const k = 0.75 + valueNoise(positions[i] * 2 + 3, positions[i + 2] * 2 + positions[i + 1] * 1.7) * 0.5;
        positions[i] *= k;
        positions[i + 1] *= k;
        positions[i + 2] *= k;
    }
    boulder.updateVerticesData(BABYLON.VertexBuffer.PositionKind, positions);
    const normals = [];
    BABYLON.VertexData.ComputeNormals(positions, boulder.getIndices(), normals);
    boulder.updateVerticesData(BABYLON.VertexBuffer.NormalKind, normals);
    paint(boulder, palette.roca, BABYLON);
    const material = vertexColorMaterial('boulder-material', scene, BABYLON);
    const rockDetail = detailTexture('rock', scene, BABYLON, { uScale: 2 });
    material.diffuseTexture = rockDetail.luminance;
    material.bumpTexture = rockDetail.normal;
    const compensation = 1 / DETAIL_MEAN; // la máscara de gris oscurece: se compensa
    material.diffuseColor = new BABYLON.Color3(compensation, compensation, compensation);
    boulder.material = material;
    return boulder;
}

/** Pone una copia de la malla en cada sitio, con su escala y su giro, y recalcula la caja que envuelve a todas. */
function placeInstances(mesh, placements, BABYLON) {
    const matrices = new Float32Array(placements.length * 16);
    const scaling = new BABYLON.Vector3();
    const translation = new BABYLON.Vector3();
    const matrix = new BABYLON.Matrix();
    placements.forEach((p, index) => {
        scaling.set(p.scale[0], p.scale[1], p.scale[2]);
        translation.set(p.x, p.y, p.z);
        BABYLON.Matrix.ComposeToRef(scaling, BABYLON.Quaternion.RotationYawPitchRoll(p.rotation, 0, 0), translation, matrix);
        matrix.copyToArray(matrices, index * 16);
    });
    mesh.thinInstanceSetBuffer('matrix', matrices, 16, true);
    // Sin esto, Babylon recortaría todas las copias cuando el modelo original (en el origen) sale de la vista.
    mesh.thinInstanceRefreshBoundingInfo(false);
}

/** Da a todos los vértices de la malla el mismo color. */
function paint(mesh, color, BABYLON) {
    const count = mesh.getTotalVertices();
    const colors = new Float32Array(count * 4);
    for (let v = 0; v < count; v++) {
        colors[v * 4] = color.r;
        colors[v * 4 + 1] = color.g;
        colors[v * 4 + 2] = color.b;
        colors[v * 4 + 3] = 1;
    }
    mesh.setVerticesData(BABYLON.VertexBuffer.ColorKind, colors);
}

function vertexColorMaterial(name, scene, BABYLON) {
    const material = new BABYLON.StandardMaterial(name, scene);
    material.diffuseColor = new BABYLON.Color3(1, 1, 1); // el color lo ponen los vértices
    material.specularColor = new BABYLON.Color3(0, 0, 0);
    return material;
}
