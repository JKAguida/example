/**
 * Los pinos y las piedras sueltas. Cada uno se modela una vez y se repite con instancias "finas" (thin instances): una sola
 * malla y una matriz por copia, así cientos de pinos cuestan un único dibujo. Las piedras son modelos generados
 * (assets/boulders.glb, de tools/valley-assets/): seis variantes, un dibujo por variante.
 */
import { placeRocks, rockMaterial, rockMesh } from './rock-models.js';

/** boulderModels: las piezas de boulders.glb (parseGlb). */
export function createVegetation(scene, palette, { treeList, boulderList, boulderModels }, BABYLON) {
    const pine = pineMesh(scene, palette, BABYLON);
    placeInstances(pine, treeList.map((t) => ({
        x: t.x, y: t.y - 0.2, z: t.z, scale: [t.scale, t.scale, t.scale], rotation: t.rotation,
    })), BABYLON);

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

    return { pine, boulders };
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
