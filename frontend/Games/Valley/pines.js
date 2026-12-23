/**
 * Los pinos del valle, en dos niveles de detalle. Cerca de la cámara (quality.pineRadius), pinos generados (assets/
 * pines.glb, de tools/valley-assets/): tronco, ramas y tarjetas de agujas con transparencia recortada, tres variantes.
 * Más allá, el cono low-poly de siempre, que cuesta casi nada y a esa distancia, con la bruma, no se distingue. Cada nivel
 * son instancias finas (un dibujo por malla), y la lista de qué pino va en cuál se rehace al moverse la cámara
 * (pine-lod.js). Los dos niveles tienen la misma silueta, para que el cambio no salte a la vista.
 */
import { needleColors, trunkColors } from './model-colors.js';
import { lodMoved, splitTrees } from './pine-lod.js';
import { modelMesh } from './rock-models.js';

/**
 * pineModels: las piezas de pines.glb (parseGlb). Devuelve las mallas (para sombras y reflejos) y `update(position)`,
 * que el mundo llama en cada fotograma con la posición de la cámara.
 */
export function createPines(scene, palette, { treeList, pineModels, quality }, BABYLON) {
    // Una matriz por pino, la misma para los dos niveles: posición, giro y escala uniforme.
    const matrices = treeList.map((t) => BABYLON.Matrix.Compose(
        new BABYLON.Vector3(t.scale, t.scale, t.scale),
        BABYLON.Quaternion.RotationYawPitchRoll(t.rotation, 0, 0),
        new BABYLON.Vector3(t.x, t.y - 0.2, t.z),
    ));

    const cones = coneMesh(scene, palette, BABYLON);
    const variants = Object.keys(pineModels).filter((n) => n.endsWith('-trunk')).sort().map((n) => n.replace(/-trunk$/, ''));
    const trunkMaterial = new BABYLON.StandardMaterial('pine-trunk-material', scene);
    trunkMaterial.specularColor = new BABYLON.Color3(0, 0, 0);
    const needleMaterial = needlesMaterial(pineModels[`${variants[0]}-needles`], scene, BABYLON);
    const detailed = variants.map((name) => {
        const trunk = pineModels[`${name}-trunk`];
        const needles = pineModels[`${name}-needles`];
        return [
            modelMesh(`${name}-trunk`, trunk, trunkColors(trunk.attributes.COLOR_0, palette), trunkMaterial, scene, BABYLON),
            // El gris medio de la textura de agujas oscurece: los colores lo compensan (como en las rocas).
            modelMesh(`${name}-needles`, needles,
                needleColors(needles.attributes.COLOR_0, palette, 1 / needles.extras.needleMean), needleMaterial, scene, BABYLON),
        ];
    });

    let last = null;
    function update(position) {
        if (!lodMoved(last, position.x, position.z)) return;
        last = { x: position.x, z: position.z };
        const { near, far } = splitTrees(treeList, position.x, position.z, quality.pineRadius);
        place(cones, far);
        // Las variantes se reparten los pinos por turno (el índice del pino en la lista, no su distancia).
        detailed.forEach((meshes, variant) => {
            const mine = near.filter((index) => index % detailed.length === variant);
            for (const mesh of meshes) place(mesh, mine);
        });
    }

    function place(mesh, indices) {
        // Sin copias, Babylon dibujaría la malla original en el origen: se oculta.
        mesh.isVisible = indices.length > 0;
        if (indices.length === 0) return;
        const buffer = new Float32Array(indices.length * 16);
        indices.forEach((index, k) => matrices[index].copyToArray(buffer, k * 16));
        mesh.thinInstanceSetBuffer('matrix', buffer, 16, false);
        mesh.thinInstanceRefreshBoundingInfo(false);
    }

    return { meshes: [cones, ...detailed.flat()], update };
}

/**
 * El material del follaje: la textura de agujas (gris con transparencia, una máscara) con recorte, por las dos caras. El
 * color lo ponen los vértices. Sin iluminación de dos caras: las normales del modelo ya apuntan hacia fuera de la copa y
 * así el árbol se ilumina como un volumen.
 */
function needlesMaterial(model, scene, BABYLON) {
    const material = new BABYLON.StandardMaterial('pine-needles-material', scene);
    const url = URL.createObjectURL(new Blob([model.image], { type: 'image/png' }));
    // invertY false: las coordenadas de textura del .glb tienen el origen arriba, como la imagen.
    const texture = new BABYLON.Texture(url, scene, false, false, BABYLON.Texture.TRILINEAR_SAMPLINGMODE,
        () => URL.revokeObjectURL(url));
    texture.hasAlpha = true;
    texture.wrapU = texture.wrapV = BABYLON.Texture.CLAMP_ADDRESSMODE;
    material.diffuseTexture = texture;
    // Las dos cosas hacen falta: el recorte compara con el alfa final del material, que solo incluye el de la textura
    // con useAlphaFromDiffuseTexture (sin él, el fondo transparente de las tarjetas salía negro).
    material.useAlphaFromDiffuseTexture = true;
    material.transparencyMode = BABYLON.Material.MATERIAL_ALPHATEST;
    material.alphaCutOff = 0.45;
    material.backFaceCulling = false;
    material.specularColor = new BABYLON.Color3(0, 0, 0);
    return material;
}

/** El pino de lejos: tronco y tres conos de copa, cada parte con su color en los vértices, y caras planas. */
function coneMesh(scene, palette, BABYLON) {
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
    const material = new BABYLON.StandardMaterial('pine-material', scene);
    material.diffuseColor = new BABYLON.Color3(1, 1, 1); // el color lo ponen los vértices
    material.specularColor = new BABYLON.Color3(0, 0, 0);
    pine.material = material;
    return pine;
}

/** Da a todos los vértices de la malla el mismo color. */
function paint(mesh, color, BABYLON) {
    const count = mesh.getTotalVertices();
    const colors = new Float32Array(count * 4);
    for (let v = 0; v < count; v++) colors.set([color.r, color.g, color.b, 1], v * 4);
    mesh.setVerticesData(BABYLON.VertexBuffer.ColorKind, colors);
}
