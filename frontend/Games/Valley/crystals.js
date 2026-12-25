/**
 * Los cristales de las agujas: un modelo generado (assets/crystals.glb, de tools/valley-assets/crystals.js), un prisma
 * hexagonal largo con estrías y la punta cortada por una cara grande inclinada. Tres variantes repetidas con instancias
 * finas (un dibujo por variante). Su color va de un azul hondo en la base al turquesa, al dorado y a un blanco cálido en la
 * punta, con motitas de arcoíris que titilan dentro. Translúcidos.
 * No tienen luz propia (decisión del usuario, 2026-12-23): el degradado tiñe la luz del sol que reciben y las motitas son
 * destellos de esa luz; otras chispas suben por fuera. Antes llevaban emisión y un GlowLayer, que dibujaba los cristales en
 * su propia imagen y la sumaba encima de todo: el halo cruzaba las rocas y los pinos que los tapaban.
 *
 * Las motitas las dibuja un plugin del material: en cada píxel mira unos cuantos puntos a lo largo de la línea de vista,
 * hacia el interior, y en cada uno busca si hay una motita en esa celda del espacio (una por celda, en un sitio al azar
 * fijo). Como los puntos están a distintas profundidades, al mover la cámara se desplazan entre sí y parecen estar dentro
 * del cristal, no pintados en su superficie.
 */
import { modelMesh } from './rock-models.js';

/**
 * crystalList: [{ x, y, z, radius, height, rotation }], con (x, y, z) el centro de la base (que queda escondida en el
 * encaje de la roca) y `height` el alto total, punta incluida. crystalModels: las piezas de crystals.glb (parseGlb).
 * Devuelve una malla por variante.
 */
export function createCrystals(scene, palette, { crystalList, crystalModels }, BABYLON) {
    const material = new BABYLON.StandardMaterial('crystal-material', scene);
    // Gris claro y sin emisión: el color lo pone el plugin tiñendo la luz que llega; el brillo especular, del sol.
    material.diffuseColor = new BABYLON.Color3(0.75, 0.75, 0.75);
    material.specularColor = new BABYLON.Color3(0.9, 0.9, 0.9);
    material.specularPower = 48;
    // Casi opaco: con 0,78 se veían a través la cara de atrás y lo que hubiera detrás, y el color se lavaba.
    material.alpha = 0.9;
    const Motes = motesPluginClass(BABYLON);
    const sun = scene.getLightByName('sun-light');
    const motes = new Motes(material, palette, sun ? sun.direction.scale(-1).normalize() : new BABYLON.Vector3(0, 1, 0));

    const variants = Object.keys(crystalModels).sort();
    const meshes = [];
    variants.forEach((name, variant) => {
        const mine = crystalList.filter((_, index) => index % variants.length === variant);
        if (mine.length === 0) return;
        const model = crystalModels[name];
        const data = model.attributes.COLOR_0;
        // Datos del modelo: rojo, la altura dentro del cristal (el degradado y las motitas); verde, el tono de la franja
        // (las estrías, más claras u oscuras).
        const count = data.length / 4;
        const colors = new Float32Array(count * 4);
        const heights = new Float32Array(count);
        for (let v = 0; v < count; v++) {
            const tone = 0.78 + 0.22 * (data[4 * v + 1] / 255);
            colors.set([tone, tone, tone, 1], 4 * v);
            heights[v] = data[4 * v] / 255;
        }
        const mesh = modelMesh(name, model, colors, material, scene, BABYLON);
        mesh.setVerticesData('crystalHeight', heights, false, 1);
        // Radio del encaje en planta y el alto que pidió el reparto: el modelo, de radio 1, se estira un poco en vertical
        // (unas 15 veces el radio, casi lo que piden las agujas).
        const matrices = new Float32Array(mine.length * 16);
        mine.forEach((c, i) => BABYLON.Matrix.Compose(
            new BABYLON.Vector3(c.radius, c.height / model.extras.height, c.radius),
            BABYLON.Quaternion.RotationYawPitchRoll(c.rotation, 0, 0),
            new BABYLON.Vector3(c.x, c.y, c.z),
        ).copyToArray(matrices, i * 16));
        mesh.thinInstanceSetBuffer('matrix', matrices, 16, true);
        mesh.thinInstanceRefreshBoundingInfo(false);
        mesh.applyFog = false; // sin bruma: con ella pierden el color y el más lejano casi desaparece (probado el 2026-12-23)
        mesh.freezeWorldMatrix();
        meshes.push(mesh);
    });

    // El reloj de las motitas.
    let time = 0;
    scene.onBeforeRenderObservable.add(() => {
        time += scene.getEngine().getDeltaTime() / 1000;
        motes.time = time;
    });

    for (const crystal of crystalList) sparkles(scene, palette, crystal, BABYLON);
    return meshes;
}

/** Los colores que recibe el shader, en el orden de bindForSubMesh. */
const COLOR_UNIFORMS = ['crystalDeep', 'crystalMid', 'crystalGold', 'crystalTip', 'moteGreen', 'moteViolet', 'sunLight'];

let MotesPlugin = null;

/** La clase del plugin de las chispas de dentro, creada al primer uso (MaterialPluginBase es de la global BABYLON). */
function motesPluginClass(BABYLON) {
    if (MotesPlugin) return MotesPlugin;
    MotesPlugin = class extends BABYLON.MaterialPluginBase {
        constructor(material, palette, sunToward) {
            super(material, 'ValleyCrystalMotes', 200, { VALLEY_MOTES: false });
            Object.assign(this, { palette, sunToward, time: 0 });
            this._enable(true);
        }

        getClassName() {
            return 'ValleyCrystalMotesPlugin';
        }

        prepareDefines(defines) {
            defines.VALLEY_MOTES = true;
        }

        getAttributes(attributes) {
            attributes.push('crystalHeight');
        }

        getUniforms() {
            return {
                ubo: [
                    { name: 'moteTime', size: 1, type: 'float' },
                    { name: 'crystalSun', size: 3, type: 'vec3' },
                    ...COLOR_UNIFORMS.map((name) => ({ name, size: 3, type: 'vec3' })),
                ],
                fragment: `#ifdef VALLEY_MOTES\nuniform float moteTime;\nuniform vec3 crystalSun;\n${COLOR_UNIFORMS.map((n) => `uniform vec3 ${n};`).join('\n')}\n#endif\n`,
            };
        }

        bindForSubMesh(uniformBuffer) {
            uniformBuffer.updateFloat('moteTime', this.time);
            uniformBuffer.updateVector3('crystalSun', this.sunToward);
            const p = this.palette;
            const values = [p.cristalHondo, p.cristal, p.cristalOro, p.cristalPunta, p.motaVerde, p.motaVioleta, p.sol];
            COLOR_UNIFORMS.forEach((name, i) => uniformBuffer.updateColor3(name, values[i]));
        }

        getCustomCode(shaderType) {
            if (shaderType === 'vertex') {
                return {
                    CUSTOM_VERTEX_DEFINITIONS: '#ifdef VALLEY_MOTES\nattribute float crystalHeight;\nvarying float vCrystalHeight;\n#endif\n',
                    CUSTOM_VERTEX_MAIN_END: '#ifdef VALLEY_MOTES\n    vCrystalHeight = crystalHeight;\n#endif\n',
                };
            }
            return {
                // Celdas (más altas que anchas: motitas algo alargadas, como las estrías) con una motita en un sitio fijo,
                // que titila a su ritmo. `plenty` es la parte de las celdas que la tienen: casi todas abajo, menos arriba.
                CUSTOM_FRAGMENT_DEFINITIONS: `
#ifdef VALLEY_MOTES
varying float vCrystalHeight;
float moteHash(vec3 p) {
    p = fract(p * 0.3183099 + 0.1);
    p *= 17.0;
    return fract(p.x * p.y * p.z * (p.x + p.y + p.z));
}
float moteAt(vec3 p, float plenty, out float tone) {
    vec3 cell = floor(p);
    vec3 spot = 0.2 + 0.6 * vec3(moteHash(cell), moteHash(cell + 19.19), moteHash(cell + 47.47));
    tone = moteHash(cell + 7.7);
    float present = step(1.0 - plenty, moteHash(cell + 3.3));
    float rate = 1.5 + 2.5 * moteHash(cell + 11.1);
    float twinkle = 0.5 + 0.5 * sin(moteTime * rate + tone * 6.2831); // de 0 a 1: negativa, la motita oscurecía (medias lunas oscuras)
    return present * twinkle * smoothstep(0.26, 0.05, length(fract(p) - spot));
}
#endif
`,
                // El cuerpo: la luz que llega (ya calculada) se tiñe con el degradado de la altura,
                // y se suma la del sol que lo atraviesa cuando está detrás (es translúcido): más cuanto más de frente se
                // mira al sol a través de él. Sin luz propia: con el sol a la espalda y en sombra, se oscurece. Las motitas: seis puntos hacia dentro,
                // los del fondo más apagados, de cuatro colores (arcoíris) algo mezclados con el del cristal a esa altura;
                // se aclaran según la luz que llega y son más opacas que el cristal, para que se vean por delante.
                CUSTOM_FRAGMENT_BEFORE_FOG: `
#ifdef VALLEY_MOTES
    float h = vCrystalHeight;
    vec3 crystalTint = mix(crystalDeep, crystalMid, smoothstep(0.15, 0.55, h));
    crystalTint = mix(crystalTint, crystalGold, smoothstep(0.5, 0.85, h));
    crystalTint = mix(crystalTint, crystalTip, smoothstep(0.86, 1.0, h));
    const vec3 luma = vec3(0.299, 0.587, 0.114);
    float lit = dot(color.rgb, luma);
    color.rgb = mix(color.rgb, crystalTint * lit, 0.8);
    float through = 0.15 + 0.85 * pow(max(dot(-viewDirectionW, crystalSun), 0.0), 3.0);
    color.rgb += crystalTint * sunLight * through * 0.5;
    lit = max(lit, through * 0.5);
    float plenty = mix(0.9, 0.3, smoothstep(0.1, 0.9, h));
    vec3 moteSum = vec3(0.0);
    float moteWeight = 0.0;
    float moteMax = 0.0;
    for (int i = 0; i < 6; i++) {
        float tone;
        vec3 inside = vPositionW - viewDirectionW * (0.3 + float(i) * 0.55);
        float mote = moteAt(inside / vec3(0.7, 1.1, 0.7), plenty, tone) * (1.0 - float(i) * 0.12);
        float pick = floor(tone * 4.0);
        vec3 hue = pick < 1.0 ? crystalMid : pick < 2.0 ? moteGreen : pick < 3.0 ? crystalGold : moteViolet;
        moteSum += mix(hue, crystalTint, 0.15) * mote;
        moteWeight += mote;
        moteMax = max(moteMax, mote);
    }
    // Hacia el color de la motita, no sumado: sumado, sobre una cara ya clara salían blancas.
    vec3 moteColor = moteSum / max(moteWeight, 0.001);
    color.rgb = mix(color.rgb, moteColor * (0.7 + 0.8 * lit), min(moteMax * 0.9, 1.0));
    color.a = max(color.a, moteMax);
#endif
`,
            };
        }
    };
    return MotesPlugin;
}

/** Chispas que suben despacio alrededor de un cristal y se apagan: partículas aditivas del color del cristal. */
function sparkles(scene, palette, crystal, BABYLON) {
    const system = new BABYLON.ParticleSystem('crystal-sparkles', 90, scene);
    system.particleTexture = sparkleTexture(scene, BABYLON);
    system.emitter = new BABYLON.Vector3(crystal.x, crystal.y + crystal.height * 0.5, crystal.z);
    system.minEmitBox = new BABYLON.Vector3(-crystal.radius * 1.6, -crystal.height * 0.4, -crystal.radius * 1.6);
    system.maxEmitBox = new BABYLON.Vector3(crystal.radius * 1.6, crystal.height * 0.5, crystal.radius * 1.6);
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
