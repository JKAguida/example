/**
 * Los rayos de luz del sol: un postproceso propio sobre la imagen ya terminada (después del de postprocess.js). Desde cada
 * píxel se dan pasos hacia el sol en la pantalla y se suma lo muy brillante y cálido que se encuentra cerca de él (el cielo
 * encendido); lo que tapa el sol (agujas, pinos, colinas) es oscuro en la imagen y corta los rayos solo. Sin volver a
 * dibujar la escena, que es lo que hace VolumetricLightScatteringPostProcess (descartado: una pasada más de toda la
 * escena, cara en el móvil). Decidido por el usuario el 2026-12-23; ver docs/decisiones/frontend.md ("Atmósfera del valle").
 *
 * Precio aceptado: con el sol fuera de la pantalla los rayos se apagan, y algo brillante que no sea el cielo podría soltar
 * rayos; por eso solo cuenta lo cálido (no el cian de los cristales) y lo cercano al sol en la pantalla (no el agua).
 * Mirando de frente al sol, el cristal que tiene delante queda deslumbrado: se probó no sumar rayos sobre lo azulado y solo
 * salvaba su base (el cuerpo ya sale casi blanco por el bloom), una mancha peor que el deslumbramiento.
 */

/** Los números del efecto. */
export const GOD_RAYS = Object.freeze({
    reach: 1.0, // qué parte del camino hasta el sol recorren los pasos de cada píxel
    decay: 0.975, // cuánto pesa cada paso respecto al anterior (los rayos se apagan al alejarse del sol)
    weight: 1.6, // la intensidad (probada en el navegador: con 1,1 no se notaban; con 2,6 el resplandor se tragaba el cristal
    // que tiene el sol cerca en la vista inicial; con 5 tapaba el cielo)
    threshold: 0.86, // el brillo a partir del cual algo suelta rayos (la imagen ya está entre 0 y 1)
    radius: 0.35, // hasta dónde del sol, en alturas de pantalla, puede estar lo que suelta rayos
});

/** El texto GLSL de un número, siempre con punto decimal (GLSL no mezcla enteros y decimales: 1 / 48.0 no compila). */
const f = (n) => (Number.isInteger(n) ? `${n}.0` : `${n}`);

export const FRAGMENT_SHADER = (samples) => `
precision highp float;
varying vec2 vUV;
uniform sampler2D textureSampler;
uniform vec2 sunScreen;
uniform float sunVisible;
uniform float aspect;
uniform vec3 rayColor;

void main(void) {
    vec4 base = texture2D(textureSampler, vUV);
    if (sunVisible <= 0.0) {
        gl_FragColor = base;
        return;
    }
    vec2 step = (vUV - sunScreen) * (${f(GOD_RAYS.reach)} / ${f(samples)});
    vec2 uv = vUV;
    float weight = 1.0;
    float sum = 0.0;
    for (int i = 0; i < ${samples}; i++) {
        uv -= step;
        vec3 c = texture2D(textureSampler, uv).rgb;
        float bright = smoothstep(${f(GOD_RAYS.threshold)}, 1.0, dot(c, vec3(0.299, 0.587, 0.114)));
        float warm = smoothstep(0.0, 0.15, c.r - c.b); // el cielo encendido, no el cian de los cristales
        float near = 1.0 - smoothstep(0.0, ${f(GOD_RAYS.radius)}, length((uv - sunScreen) * vec2(aspect, 1.0)));
        sum += bright * warm * near * weight;
        weight *= ${f(GOD_RAYS.decay)};
    }
    vec3 rays = rayColor * (sum / ${f(samples)}) * ${f(GOD_RAYS.weight)} * sunVisible;
    gl_FragColor = vec4(base.rgb + rays, base.a);
}
`;

/**
 * Cuánto se ven los rayos según dónde cae el sol en la pantalla (uv de 0 a 1, puede salirse) y si está delante de la
 * cámara: del todo con el sol dentro, apagándose hasta un cuarto de pantalla fuera, nada con el sol detrás. Puro: se
 * prueba en Node (tests/frontend/valley-atmosphere.test.mjs).
 */
export function sunVisibility({ x, y }, inFront) {
    if (!inFront) return 0;
    const outside = Math.max(0, -x, x - 1, -y, y - 1);
    const t = Math.min(outside / 0.25, 1);
    return 1 - t * t * (3 - 2 * t);
}

/** Pone el postproceso en la cámara (después del pipeline, que ya tiene que estar creado). */
export function createGodRays(scene, camera, palette, quality, sunDirection, BABYLON) {
    BABYLON.Effect.ShadersStore.valleyGodRaysFragmentShader = FRAGMENT_SHADER(quality.godRaySamples);
    const rays = new BABYLON.PostProcess('valley-god-rays', 'valleyGodRays', ['sunScreen', 'sunVisible', 'aspect', 'rayColor'],
        null, 1, camera, BABYLON.Texture.BILINEAR_SAMPLINGMODE, scene.getEngine());

    const sun = sunDirection.normalizeToNew();
    const far = new BABYLON.Vector3();
    const screen = { x: 0.5, y: 0.5 };
    rays.onApply = (effect) => {
        const engine = scene.getEngine();
        const width = engine.getRenderWidth(), height = engine.getRenderHeight();
        // El sol, lejos en su dirección desde la cámara, proyectado a la pantalla (Babylon da y desde arriba; vUV, desde abajo).
        camera.globalPosition.addToRef(sun.scale(1000), far);
        const projected = BABYLON.Vector3.Project(far, BABYLON.Matrix.IdentityReadOnly, scene.getTransformMatrix(),
            camera.viewport.toGlobal(width, height));
        screen.x = projected.x / width;
        screen.y = 1 - projected.y / height;
        const inFront = BABYLON.Vector3.Dot(camera.getForwardRay(1).direction, sun) > 0;
        effect.setFloat2('sunScreen', screen.x, screen.y);
        effect.setFloat('sunVisible', sunVisibility(screen, inFront));
        effect.setFloat('aspect', width / height);
        effect.setColor3('rayColor', palette.sol);
    };
    return rays;
}
