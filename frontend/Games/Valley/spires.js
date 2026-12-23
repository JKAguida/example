/**
 * Las agujas de roca con su cristal: cada aguja es un racimo de pilares de piedra facetados, con un cristal hexagonal que
 * brilla saliendo del más alto. Todas las rocas van en una sola malla y todos los cristales en otra (dos dibujos en vez de
 * doce). El brillo lo da un GlowLayer que solo afecta a los cristales, y unas chispas suben a su alrededor.
 */
import { DETAIL_MEAN } from './detail-textures.js';
import { seededRandom, valueNoise } from './noise.js';
import { heightAt } from './terrain.js';
import { detailTexture } from './textures.js';

export function createSpires(scene, palette, spireList, BABYLON) {
    const rockParts = [];
    const crystalParts = [];
    const crystalTops = [];

    for (const spire of spireList) {
        const random = seededRandom(spire.seed);
        // La base se hunde un poco en el suelo, por si la ladera baja por un lado.
        const baseY = Math.min(...[0, 1, 2, 3].map((k) => heightAt(
            spire.x + Math.cos(k * Math.PI / 2) * spire.radius * 0.6,
            spire.z + Math.sin(k * Math.PI / 2) * spire.radius * 0.6,
        ))) - 2;

        let tallest = null;
        for (let p = 0; p < spire.pillars; p++) {
            // El primero es el central y el más alto; los demás, más bajos, alrededor.
            const central = p === 0;
            const angle = spire.rotation + (p / spire.pillars) * Math.PI * 2;
            const distance = central ? 0 : spire.radius * (0.35 + random() * 0.35);
            const height = spire.rockHeight * (central ? 1 : 0.35 + random() * 0.5);
            const width = spire.radius * (central ? 0.9 : 0.45 + random() * 0.3);
            const pillar = BABYLON.MeshBuilder.CreateCylinder(`rock-${p}`, {
                height,
                diameterBottom: width,
                diameterTop: width * (0.25 + random() * 0.25),
                tessellation: 6 + Math.floor(random() * 3),
                subdivisions: 4,
            }, scene);
            pillar.position.set(
                spire.x + Math.cos(angle) * distance,
                baseY + height / 2,
                spire.z + Math.sin(angle) * distance,
            );
            pillar.rotation.y = random() * Math.PI;
            pillar.rotation.z = central ? 0 : (random() - 0.5) * 0.18; // los de fuera, algo inclinados
            rockParts.push(pillar);
            if (central) tallest = { x: pillar.position.x, z: pillar.position.z, top: baseY + height, width };
        }

        // El cristal sale de la punta del pilar central, metido un tercio de su ancho para que parezca crecer de la roca.
        const crystalBase = tallest.top - tallest.width * 0.35;
        const prism = BABYLON.MeshBuilder.CreateCylinder('crystal-body', {
            height: spire.crystalHeight,
            diameter: spire.crystalRadius * 2,
            tessellation: 6,
        }, scene);
        prism.position.set(tallest.x, crystalBase + spire.crystalHeight / 2, tallest.z);
        const tip = BABYLON.MeshBuilder.CreateCylinder('crystal-tip', {
            height: spire.crystalRadius * 2.4,
            diameterTop: 0,
            diameterBottom: spire.crystalRadius * 2,
            tessellation: 6,
        }, scene);
        tip.position.set(tallest.x, crystalBase + spire.crystalHeight + spire.crystalRadius * 1.2, tallest.z);
        crystalParts.push(prism, tip);
        crystalTops.push({ x: tallest.x, z: tallest.z, base: crystalBase, height: spire.crystalHeight, radius: spire.crystalRadius });
    }

    const rocks = BABYLON.Mesh.MergeMeshes(rockParts, true, true);
    rocks.name = 'spire-rocks';
    roughen(rocks, BABYLON);
    rocks.convertToFlatShadedMesh(); // caras planas: la roca se ve tallada, low-poly
    const rockMaterial = new BABYLON.StandardMaterial('rock-material', scene);
    // La textura de roca da 2 vueltas al pilar y se repite 2 veces a lo alto: los estratos quedan horizontales.
    const rockDetail = detailTexture('rock', scene, BABYLON, { uScale: 2, vScale: 2 });
    rockMaterial.diffuseTexture = rockDetail.luminance;
    rockMaterial.bumpTexture = rockDetail.normal;
    rockMaterial.diffuseColor = palette.roca.scale(1 / DETAIL_MEAN); // compensa el gris medio de la máscara
    rockMaterial.specularColor = palette.rocaOscura.scale(0.15);
    rocks.material = rockMaterial;
    rocks.freezeWorldMatrix();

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

/**
 * Desplaza cada vértice un poco según un ruido de su posición: la roca deja de parecer un cilindro. Como el desplazamiento
 * depende solo de la posición, los vértices repetidos de una costura se mueven igual y no se abren grietas.
 */
function roughen(mesh, BABYLON) {
    const positions = mesh.getVerticesData(BABYLON.VertexBuffer.PositionKind);
    for (let i = 0; i < positions.length; i += 3) {
        const x = positions[i], y = positions[i + 1], z = positions[i + 2];
        positions[i] += (valueNoise(x * 0.4, y * 0.4 + 17) - 0.5) * 1.6;
        positions[i + 2] += (valueNoise(z * 0.4 + 31, y * 0.4) - 0.5) * 1.6;
        positions[i + 1] += (valueNoise(x * 0.3 + 5, z * 0.3) - 0.5) * 0.8;
    }
    mesh.updateVerticesData(BABYLON.VertexBuffer.PositionKind, positions);
    mesh.refreshBoundingInfo();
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
