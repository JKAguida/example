/**
 * Los cristales de las agujas: prismas hexagonales con la punta biselada como la de un cuarzo (un chaflán y después la
 * pirámide, rematada por una cara pequeña), translúcidos y con chispas que titilan dentro. Todos van en una sola malla.
 * El brillo de alrededor lo da un GlowLayer que solo afecta a los cristales, y otras chispas suben por fuera.
 *
 * Las chispas de dentro las dibuja un plugin del material: en cada píxel mira unos cuantos puntos a lo largo de la línea de
 * vista, hacia el interior, y en cada uno busca si hay una chispa en esa celda del espacio (una por celda, en un sitio al
 * azar fijo). Como los puntos están a distintas profundidades, al mover la cámara se desplazan entre sí y parecen estar
 * dentro del cristal, no pintados en su superficie.
 */

/**
 * crystalList: [{ x, y, z, radius, height, rotation }], con (x, y, z) el centro de la base (que queda escondida en el
 * encaje de la roca) y `height` el alto total, punta incluida.
 */
export function createCrystals(scene, palette, crystalList, BABYLON) {
    const parts = [];
    for (const crystal of crystalList) parts.push(...crystalParts(crystal, scene, BABYLON));
    const crystals = BABYLON.Mesh.MergeMeshes(parts, true, true);
    crystals.name = 'spire-crystals';
    crystals.convertToFlatShadedMesh(); // caras planas: las facetas del bisel se ven
    // A qué altura de su cristal está cada vértice (0 en la base, 1 en la punta): el degradado y las chispas lo usan.
    // Los cristales están lejos entre sí: cada vértice es del más cercano en planta.
    const positions = crystals.getVerticesData(BABYLON.VertexBuffer.PositionKind);
    const heights = new Float32Array(positions.length / 3);
    for (let v = 0; v < heights.length; v++) {
        const [x, y, z] = [positions[3 * v], positions[3 * v + 1], positions[3 * v + 2]];
        let nearest = crystalList[0];
        for (const c of crystalList) if (Math.hypot(c.x - x, c.z - z) < Math.hypot(nearest.x - x, nearest.z - z)) nearest = c;
        heights[v] = Math.min(Math.max((y - nearest.y) / nearest.height, 0), 1);
    }
    crystals.setVerticesData('crystalHeight', heights, false, 1);

    const material = new BABYLON.StandardMaterial('crystal-material', scene);
    // Emisión moderada: con más, la suma de luz, emisión y brillo satura a blanco y se pierden las facetas.
    material.diffuseColor = palette.cristal.scale(0.6);
    material.emissiveColor = palette.cristal.scale(0.35);
    material.specularColor = palette.cristal;
    material.specularPower = 48;
    material.alpha = 0.78;
    const Motes = motesPluginClass(BABYLON);
    const motes = new Motes(material, { colorA: palette.cristal, colorB: palette.pastoLuz });
    crystals.material = material;
    crystals.applyFog = false; // brillan a través de la bruma, como en la imagen: son una fuente de luz
    crystals.freezeWorldMatrix();

    const glow = new BABYLON.GlowLayer('crystal-glow', scene, { mainTextureSamples: 2, blurKernelSize: 48 });
    glow.intensity = 0.5;
    glow.addIncludedOnlyMesh(crystals);

    // Un pulso lento del brillo (el cristal "respira") y el reloj de las chispas de dentro.
    let time = 0;
    scene.onBeforeRenderObservable.add(() => {
        time += scene.getEngine().getDeltaTime() / 1000;
        glow.intensity = 0.5 + 0.15 * Math.sin(time * 1.3);
        motes.time = time;
    });

    for (const crystal of crystalList) sparkles(scene, palette, crystal, BABYLON);
    return crystals;
}

/**
 * Las piezas de un cristal: el cuerpo, el chaflán (estrecha el hexágono al 70 %) y la pirámide hasta una cara pequeña.
 * Con la misma teselación de 6, las aristas de las tres piezas coinciden.
 */
function crystalParts({ x, y, z, radius, height, rotation }, scene, BABYLON) {
    const chamfer = radius * 0.35;
    const point = radius * 1.1;
    const body = height - chamfer - point;
    const pieces = [
        { height: body, bottom: radius, top: radius, at: body / 2 },
        { height: chamfer, bottom: radius, top: radius * 0.7, at: body + chamfer / 2 },
        { height: point, bottom: radius * 0.7, top: radius * 0.12, at: body + chamfer + point / 2 },
    ];
    return pieces.map((piece) => {
        const mesh = BABYLON.MeshBuilder.CreateCylinder('crystal-part', {
            height: piece.height, diameterBottom: piece.bottom * 2, diameterTop: piece.top * 2, tessellation: 6,
        }, scene);
        mesh.position.set(x, y + piece.at, z);
        mesh.rotation.y = rotation;
        return mesh;
    });
}

let MotesPlugin = null;

/** La clase del plugin de las chispas de dentro, creada al primer uso (MaterialPluginBase es de la global BABYLON). */
function motesPluginClass(BABYLON) {
    if (MotesPlugin) return MotesPlugin;
    MotesPlugin = class extends BABYLON.MaterialPluginBase {
        constructor(material, { colorA, colorB }) {
            super(material, 'ValleyCrystalMotes', 200, { VALLEY_MOTES: false });
            Object.assign(this, { colorA, colorB, time: 0 });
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
                    { name: 'moteColorA', size: 3, type: 'vec3' },
                    { name: 'moteColorB', size: 3, type: 'vec3' },
                ],
                fragment: '#ifdef VALLEY_MOTES\nuniform float moteTime;\nuniform vec3 moteColorA;\nuniform vec3 moteColorB;\n#endif\n',
            };
        }

        bindForSubMesh(uniformBuffer) {
            uniformBuffer.updateFloat('moteTime', this.time);
            uniformBuffer.updateColor3('moteColorA', this.colorA);
            uniformBuffer.updateColor3('moteColorB', this.colorB);
        }

        getCustomCode(shaderType) {
            if (shaderType === 'vertex') {
                return {
                    CUSTOM_VERTEX_DEFINITIONS: '#ifdef VALLEY_MOTES\nattribute float crystalHeight;\nvarying float vCrystalHeight;\n#endif\n',
                    CUSTOM_VERTEX_MAIN_END: '#ifdef VALLEY_MOTES\n    vCrystalHeight = crystalHeight;\n#endif\n',
                };
            }
            return {
                // Celdas de 0,8 m con una chispa de unos 20 cm en un sitio fijo, que titila a su ritmo. `plenty` es la
                // parte de las celdas que tienen chispa: casi todas abajo, pocas arriba (como en la imagen).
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
    float twinkle = 0.45 + 0.55 * sin(moteTime * rate + tone * 6.2831);
    return present * twinkle * smoothstep(0.26, 0.05, length(fract(p) - spot));
}
#endif
`,
                // El cuerpo: del color del cristal abajo a un blanco cálido arriba, y algo más luminoso donde la cara mira a
                // la cámara (el "corazón" del cristal). Las chispas: seis puntos hacia dentro, los del fondo más apagados, y
                // más opacas que el cristal, para que se vean por delante.
                CUSTOM_FRAGMENT_BEFORE_FOG: `
#ifdef VALLEY_MOTES
    float crystalUp = smoothstep(0.2, 0.95, vCrystalHeight);
    vec3 crystalTint = mix(moteColorA, mix(moteColorB, vec3(1.0), 0.45), crystalUp);
    float crystalCore = pow(max(dot(normalW, viewDirectionW), 0.0), 2.0);
    color.rgb = mix(color.rgb, crystalTint, 0.35) + crystalTint * crystalCore * 0.25;
    float plenty = mix(0.75, 0.15, smoothstep(0.1, 0.85, vCrystalHeight));
    vec3 moteSum = vec3(0.0);
    float moteMax = 0.0;
    for (int i = 0; i < 6; i++) {
        float tone;
        vec3 inside = vPositionW - viewDirectionW * (0.3 + float(i) * 0.55);
        float mote = moteAt(inside / 0.8, plenty, tone) * (1.0 - float(i) * 0.12);
        moteSum += mix(moteColorA, moteColorB, tone) * mote;
        moteMax = max(moteMax, mote);
    }
    color.rgb += moteSum * 1.1;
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
