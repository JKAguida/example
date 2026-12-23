/**
 * El atardecer: el cielo, el sol y la luz que da, y la niebla que difumina el fondo. El sol está bajo, al norte y algo al
 * oeste, detrás de las agujas, como en la imagen de referencia; la luz direccional sale del mismo punto que el sol que se
 * ve en el cielo.
 *
 * El cielo es un shader propio con el núcleo de Babylon (degradado, resplandor del sol, dos capas de nubes de ruido y las
 * primeras estrellas), con los colores
 * --valle-* de valley.css. Se descartó SkyMaterial (librería de materiales): su modelo físico deja el cielo gris azulado
 * oscuro lejos del sol cuando el sol está bajo, y la imagen es un atardecer anaranjado (decidido por el usuario el
 * 2026-12-23, ver docs/decisiones/frontend.md).
 */

/** Hacia dónde está el sol visto desde el valle (x oeste-este, y altura, z sur-norte). */
const SUN_DIRECTION = { x: -0.55, y: 0.1, z: 0.83 };

const VERTEX_SHADER = `
precision highp float;
attribute vec3 position;
uniform mat4 worldViewProjection;
varying vec3 vDirection;

void main(void) {
    // La caja del cielo está centrada en la cámara: la posición de cada vértice es la dirección en que se mira.
    vDirection = position;
    gl_Position = worldViewProjection * vec4(position, 1.0);
}
`;

const FRAGMENT_SHADER = `
precision highp float;
varying vec3 vDirection;
uniform vec3 sunDirection;
uniform vec3 colorBelow;
uniform vec3 colorHorizon;
uniform vec3 colorMiddle;
uniform vec3 colorTop;
uniform vec3 colorSun;
uniform vec3 colorCloud;
uniform vec3 colorCloudShadow;
uniform vec3 colorStar;
uniform float time;
uniform float linearOutput;

float hash(vec2 p) { return fract(sin(dot(p, vec2(127.1, 311.7))) * 43758.5453); }

float noise(vec2 p) {
    vec2 i = floor(p);
    vec2 f = fract(p);
    vec2 u = f * f * (3.0 - 2.0 * f);
    return mix(mix(hash(i), hash(i + vec2(1.0, 0.0)), u.x), mix(hash(i + vec2(0.0, 1.0)), hash(i + vec2(1.0, 1.0)), u.x), u.y);
}

float hash3(vec3 p) { return fract(sin(dot(p, vec3(127.1, 311.7, 74.7))) * 43758.5453); }

float fbm(vec2 p) {
    float sum = 0.0;
    float amplitude = 0.5;
    for (int i = 0; i < 5; i++) {
        sum += amplitude * noise(p);
        p *= 2.03;
        amplitude *= 0.5;
    }
    return sum;
}

void main(void) {
    vec3 d = normalize(vDirection);
    float h = d.y;

    // Degradado de abajo arriba: horizonte melocotón, franja anaranjada y violeta en lo alto. Bajo el horizonte, el
    // color de la niebla, para que las montañas lejanas se fundan con el cielo.
    vec3 color = mix(colorHorizon, colorMiddle, smoothstep(0.02, 0.25, h));
    color = mix(color, colorTop, smoothstep(0.2, 0.8, h));
    color = mix(colorBelow, color, smoothstep(-0.05, 0.02, h));

    // El sol: un halo amplio, uno más cerrado y el disco.
    float toSun = max(dot(d, normalize(sunDirection)), 0.0);
    color += colorSun * (pow(toSun, 6.0) * 0.35 + pow(toSun, 60.0) * 0.5);
    color = mix(color, colorSun * 1.35, smoothstep(0.9992, 0.9996, toSun));

    if (h > 0.0) {
        // Las primeras estrellas: una posible por celda de una rejilla sobre la dirección, solo en el violeta de arriba
        // y lejos del resplandor del sol, cada una con su brillo y su ritmo de titilar.
        vec3 grid = d * 260.0;
        vec3 cell = floor(grid);
        float star = hash3(cell);
        if (star > 0.993) {
            float size = 1.0 - smoothstep(0.08, 0.3, length(fract(grid) - 0.5));
            float twinkle = 0.65 + 0.35 * sin(time * (1.5 + fract(star * 977.0) * 3.0) + star * 4000.0);
            float night = smoothstep(0.2, 0.6, h) * (1.0 - smoothstep(0.0, 0.5, toSun));
            color += colorStar * size * twinkle * night * (0.5 + 1.0 * hash3(cell + 7.0));
        }

        // Nubes altas: velos estirados en una dirección, sobre un techo más alto (se aplanan menos hacia el horizonte),
        // encendidos por el sol cerca de él y rosados lejos.
        vec2 high = d.xz / (h + 0.05) * 0.5 + vec2(time * 0.0015, time * 0.0006);
        float veil = fbm(vec2(high.x * 0.25 + high.y * 0.2, high.y * 5.0 - high.x * 0.6));
        float veilCover = smoothstep(0.56, 0.8, veil) * smoothstep(0.03, 0.3, h) * (1.0 - smoothstep(0.75, 1.0, h));
        vec3 veilColor = mix(colorCloudShadow, colorCloud, 0.6) + colorSun * pow(toSun, 3.0) * 0.6;
        color = mix(color, veilColor, veilCover * 0.45);

        // Nubes bajas: ruido proyectado sobre un techo plano (por eso se aplanan hacia el horizonte), que se mueve despacio.
        vec2 uv = d.xz / (h + 0.12) * 1.3 + vec2(time * 0.004, 0.0);
        float cover = smoothstep(0.44, 0.7, fbm(uv)) * smoothstep(0.0, 0.1, h) * (1.0 - smoothstep(0.55, 0.95, h));
        vec3 cloud = mix(colorCloudShadow, colorCloud, smoothstep(0.35, 0.8, fbm(uv * 1.7 + 0.35)));
        cloud += colorSun * pow(toSun, 4.0) * 0.35; // las que están cerca del sol, encendidas
        // El borde fino de las nubes que tienen el sol detrás, plateado (donde la nube es delgada, pasa la luz).
        cloud += colorSun * cover * (1.0 - cover) * 2.5 * pow(toSun, 10.0);
        color = mix(color, cloud, cover * 0.9);
    }

    // Con postproceso (postprocess.js), Babylon espera que cada material entregue su color en espacio lineal y lo
    // devuelve a gamma al final; los materiales de Babylon lo hacen solos y este shader tiene que hacerlo a mano. Sin
    // esta conversión, el cielo pasaría dos veces a gamma y quedaría lavado.
    if (linearOutput > 0.5) color = pow(color, vec3(2.2));
    gl_FragColor = vec4(color, 1.0);
}
`;

export function createSky(scene, palette, BABYLON) {
    const sun = new BABYLON.Vector3(SUN_DIRECTION.x, SUN_DIRECTION.y, SUN_DIRECTION.z).normalize();

    BABYLON.Effect.ShadersStore.valleySkyVertexShader = VERTEX_SHADER;
    BABYLON.Effect.ShadersStore.valleySkyFragmentShader = FRAGMENT_SHADER;
    const skyMaterial = new BABYLON.ShaderMaterial('sky-material', scene, { vertex: 'valleySky', fragment: 'valleySky' }, {
        attributes: ['position'],
        uniforms: ['worldViewProjection', 'sunDirection', 'colorBelow', 'colorHorizon', 'colorMiddle', 'colorTop',
            'colorSun', 'colorCloud', 'colorCloudShadow', 'colorStar', 'time', 'linearOutput'],
    });
    skyMaterial.backFaceCulling = false; // se ve desde dentro de la caja
    skyMaterial.setVector3('sunDirection', sun);
    skyMaterial.setColor3('colorBelow', palette.niebla);
    skyMaterial.setColor3('colorHorizon', palette.cieloHorizonte);
    skyMaterial.setColor3('colorMiddle', palette.cieloMedio);
    skyMaterial.setColor3('colorTop', palette.cieloAlto);
    skyMaterial.setColor3('colorSun', palette.sol);
    skyMaterial.setColor3('colorCloud', palette.nube);
    skyMaterial.setColor3('colorCloudShadow', palette.nubeSombra);
    skyMaterial.setColor3('colorStar', palette.estrella);

    let time = 0;
    scene.onBeforeRenderObservable.add(() => {
        time += scene.getEngine().getDeltaTime() / 1000;
        skyMaterial.setFloat('time', time);
        // applyByPostProcess es true cuando hay un pipeline con procesado de imagen: se mira en cada fotograma, así el
        // cielo acierta tanto con postproceso como sin él.
        skyMaterial.setFloat('linearOutput', scene.imageProcessingConfiguration.applyByPostProcess ? 1 : 0);
    });

    const sky = BABYLON.MeshBuilder.CreateBox('sky', { size: 1000 }, scene);
    sky.material = skyMaterial;
    sky.infiniteDistance = true; // siempre a la misma distancia de la cámara: nunca se llega al borde
    sky.applyFog = false;
    sky.isPickable = false;

    // Luz del cielo: cálida desde arriba y terrosa desde abajo, para que las caras en sombra no queden negras.
    const ambient = new BABYLON.HemisphericLight('sky-light', new BABYLON.Vector3(0, 1, 0), scene);
    ambient.diffuse = palette.cielo;
    ambient.groundColor = palette.sueloLuz;
    ambient.specular = new BABYLON.Color3(0, 0, 0);
    ambient.intensity = 0.75;

    // El sol: luz cálida y rasante que llega desde donde se ve el sol.
    const sunLight = new BABYLON.DirectionalLight('sun-light', sun.scale(-1), scene);
    sunLight.diffuse = palette.sol;
    sunLight.specular = palette.sol;
    sunLight.intensity = 1.3;

    // Niebla exponencial del color de la bruma del atardecer: lo lejano se funde con el horizonte.
    scene.fogMode = BABYLON.Scene.FOGMODE_EXP2;
    scene.fogDensity = 0.0042;
    scene.fogColor = palette.niebla;
    scene.clearColor = palette.niebla.toColor4(1);

    return { sky, sunLight };
}
