/**
 * Las agujas de roca con su cristal. La roca es un modelo generado (assets/spires.glb, de tools/valley-assets/): un
 * racimo de columnas fundidas con estratos, grietas y un talud en la base. Hay cuatro variantes y cada aguja usa una,
 * girada y a la escala que pide su radio; las copias de una variante son instancias finas (un dibujo por variante). El
 * cristal hexagonal sale de la cima de la columna central, que el modelo trae marcada (`anchor`). El brillo lo da un
 * GlowLayer que solo afecta a los cristales, y unas chispas suben a su alrededor.
 */
import { heightAt } from './terrain.js';
import { placeRocks, rockMaterial, rockMesh } from './rock-models.js';

/** spireModels: las piezas de spires.glb (parseGlb). */
export function createSpires(scene, palette, spireList, spireModels, BABYLON) {
    const variants = Object.keys(spireModels).sort();
    const material = rockMaterial('spire-rock-material', scene, BABYLON, { tileSize: 5 });
    const rocks = [];
    const crystalParts = [];
    const crystalTops = [];

    variants.forEach((name, variant) => {
        // Las agujas se reparten las variantes por turno: con seis agujas, las cuatro salen y ninguna más de dos veces.
        const mine = spireList.filter((_, index) => index % variants.length === variant);
        if (mine.length === 0) return;
        const model = spireModels[name];
        const { footprint, anchor } = model.extras;
        const mesh = rockMesh(name, model, palette, material, scene, BABYLON);
        const matrices = placeRocks(mesh, mine.map((spire) => {
            const scale = spire.radius / footprint; // ocupa a ras de suelo justo el radio que el reparto le reservó
            // La base va a la altura más baja del suelo bajo la aguja: el talud del modelo, enterrado, tapa la ladera.
            const ground = Math.min(...Array.from({ length: 8 }, (_, k) => heightAt(
                spire.x + Math.cos(k * Math.PI / 4) * spire.radius * 0.85,
                spire.z + Math.sin(k * Math.PI / 4) * spire.radius * 0.85,
            )));
            return { x: spire.x, y: ground - 0.5, z: spire.z, scale, rotation: spire.rotation };
        }), BABYLON);
        rocks.push(mesh);

        mine.forEach((spire, i) => {
            const top = BABYLON.Vector3.TransformCoordinates(new BABYLON.Vector3(...anchor), matrices[i]);
            // Metido algo más de medio radio en la roca, para que parezca crecer de ella.
            const crystalBase = top.y - spire.crystalRadius * 0.6;
            const prism = BABYLON.MeshBuilder.CreateCylinder('crystal-body', {
                height: spire.crystalHeight,
                diameter: spire.crystalRadius * 2,
                tessellation: 6,
            }, scene);
            prism.position.set(top.x, crystalBase + spire.crystalHeight / 2, top.z);
            const tip = BABYLON.MeshBuilder.CreateCylinder('crystal-tip', {
                height: spire.crystalRadius * 2.4,
                diameterTop: 0,
                diameterBottom: spire.crystalRadius * 2,
                tessellation: 6,
            }, scene);
            tip.position.set(top.x, crystalBase + spire.crystalHeight + spire.crystalRadius * 1.2, top.z);
            crystalParts.push(prism, tip);
            crystalTops.push({ x: top.x, z: top.z, base: crystalBase, height: spire.crystalHeight, radius: spire.crystalRadius });
        });
    });

    const crystals = BABYLON.Mesh.MergeMeshes(crystalParts, true, true);
    crystals.name = 'spire-crystals';
    crystals.convertToFlatShadedMesh();
    const crystalMaterial = new BABYLON.StandardMaterial('crystal-material', scene);
    // Emisión moderada: con más, la suma de luz, emisión y brillo satura a blanco y se pierden las facetas.
    crystalMaterial.diffuseColor = palette.cristal.scale(0.6);
    crystalMaterial.emissiveColor = palette.cristal.scale(0.35);
    crystalMaterial.specularColor = palette.cristal;
    crystalMaterial.specularPower = 48;
    crystalMaterial.alpha = 0.78;
    crystals.material = crystalMaterial;
    crystals.applyFog = false; // brillan a través de la bruma, como en la imagen: son una fuente de luz
    crystals.freezeWorldMatrix();

    const glow = new BABYLON.GlowLayer('crystal-glow', scene, { mainTextureSamples: 2, blurKernelSize: 48 });
    glow.intensity = 0.5;
    glow.addIncludedOnlyMesh(crystals);

    // Un pulso lento del brillo: el cristal "respira".
    let time = 0;
    scene.onBeforeRenderObservable.add(() => {
        time += scene.getEngine().getDeltaTime() / 1000;
        glow.intensity = 0.5 + 0.15 * Math.sin(time * 1.3);
    });

    for (const top of crystalTops) sparkles(scene, palette, top, BABYLON);

    return { rocks, crystals };
}

/** Chispas que suben despacio alrededor de un cristal y se apagan: partículas aditivas del color del cristal. */
function sparkles(scene, palette, top, BABYLON) {
    const system = new BABYLON.ParticleSystem('crystal-sparkles', 90, scene);
    system.particleTexture = sparkleTexture(scene, BABYLON);
    system.emitter = new BABYLON.Vector3(top.x, top.base + top.height * 0.5, top.z);
    system.minEmitBox = new BABYLON.Vector3(-top.radius * 1.6, -top.height * 0.5, -top.radius * 1.6);
    system.maxEmitBox = new BABYLON.Vector3(top.radius * 1.6, top.height * 0.5, top.radius * 1.6);
    system.color1 = palette.cristal.toColor4(1);
    system.color2 = palette.pastoLuz.toColor4(0.9);
    system.colorDead = palette.cristal.toColor4(0);
    system.minSize = 0.15;
    system.maxSize = 0.45;
    system.minLifeTime = 2;
    system.maxLifeTime = 4.5;
    system.emitRate = 22;
    system.blendMode = BABYLON.ParticleSystem.BLENDMODE_ADD;
    system.gravity = new BABYLON.Vector3(0, 0.25, 0);
    system.direction1 = new BABYLON.Vector3(-0.2, 0.4, -0.2);
    system.direction2 = new BABYLON.Vector3(0.2, 1, 0.2);
    system.minEmitPower = 0.2;
    system.maxEmitPower = 0.6;
    system.start();
    return system;
}

let sharedSparkleTexture = null;

/**
 * Un punto difuminado de 64 × 64, compartido por todas las chispas. Es una máscara (blanco con transparencia que cae hacia
 * el borde), no un color: el color de cada chispa lo ponen color1 y color2.
 */
function sparkleTexture(scene, BABYLON) {
    if (sharedSparkleTexture) return sharedSparkleTexture;
    const size = 64;
    const texture = new BABYLON.DynamicTexture('sparkle', { width: size, height: size }, scene, false);
    const context = texture.getContext();
    const image = context.createImageData(size, size);
    for (let y = 0; y < size; y++) {
        for (let x = 0; x < size; x++) {
            const d = Math.hypot(x - size / 2 + 0.5, y - size / 2 + 0.5) / (size / 2);
            const alpha = Math.max(0, 1 - d) ** 2.2;
            const o = (y * size + x) * 4;
            image.data[o] = image.data[o + 1] = image.data[o + 2] = 255;
            image.data[o + 3] = alpha * 255;
        }
    }
    context.putImageData(image, 0, 0);
    texture.update();
    texture.hasAlpha = true;
    sharedSparkleTexture = texture;
    return texture;
}
