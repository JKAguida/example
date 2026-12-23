/**
 * El acabado de la imagen (DefaultRenderingPipeline del núcleo de Babylon): un bloom suave en el sol y los cristales, un
 * poco más de contraste, grano fino y una viñeta del color terroso de la paleta. Va atado a la cámara: si la cámara cambia
 * (entrega 3), hay que darle la nueva.
 *
 * Sin mapeo de tonos: se probaron ACES y el neutro de Khronos y los dos apagaban el naranja del cielo y el resplandor del
 * sol, que es lo que define la imagen de referencia (ver docs/decisiones/frontend.md).
 *
 * La gradación de color usa las curvas del procesado de imagen (ColorCurves): las sombras tiran al violeta del cielo alto y
 * las luces al cálido del sol, como en un atardecer. Los tonos salen de la paleta (hueDegrees), no se escriben aquí.
 */

/**
 * Cuánto tiñe cada parte de la imagen (0 a 100, la escala de ColorCurves) y algo más de saturación en los medios. Probado en
 * el navegador con la cámara quieta: con 35/20 el cambio no pasaba de 3 niveles; con 100 el pasto en sombra caía a la mitad;
 * subir más la exposición de las sombras (40) lavaba las rocas. Teñir hacia un violeta oscuro también oscurece: el primer
 * plano queda más sombrío, como en la imagen de referencia.
 */
export const COLOR_GRADING = Object.freeze({
    shadowsDensity: 60,
    shadowsExposure: 20,
    highlightsDensity: 45,
    midtonesSaturation: 10,
});

/** El tono de un color en grados (0 rojo, 120 verde, 240 azul), lo que piden las curvas de color. Puro. */
export function hueDegrees({ r, g, b }) {
    const max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min;
    if (d === 0) return 0;
    let h;
    if (max === r) h = ((g - b) / d) % 6;
    else if (max === g) h = (b - r) / d + 2;
    else h = (r - g) / d + 4;
    return (h * 60 + 360) % 360;
}

export function createPostProcess(scene, camera, palette, quality, BABYLON) {
    // true: trabaja en HDR (valores por encima de 1), que es lo que permite al bloom y al mapeo de tonos hacer su trabajo.
    const pipeline = new BABYLON.DefaultRenderingPipeline('valley-pipeline', true, scene, [camera]);
    pipeline.samples = quality.msaaSamples;
    pipeline.fxaaEnabled = quality.msaaSamples === 1; // en el móvil, FXAA en vez de MSAA

    pipeline.bloomEnabled = true;
    pipeline.bloomThreshold = 0.8; // solo lo muy luminoso: el sol, los cristales, el agua al contraluz
    pipeline.bloomWeight = 0.3;
    pipeline.bloomKernel = 64;
    pipeline.bloomScale = 0.5;

    pipeline.imageProcessingEnabled = true;
    const image = pipeline.imageProcessing;
    image.toneMappingEnabled = false;
    image.exposure = 1;
    image.contrast = 1.05;
    image.vignetteEnabled = true;
    image.vignetteWeight = 1;
    image.vignetteColor = palette.sueloLuz.toColor4(0);
    image.vignetteBlendMode = BABYLON.ImageProcessingConfiguration.VIGNETTEMODE_MULTIPLY;

    const curves = new BABYLON.ColorCurves();
    curves.shadowsHue = hueDegrees(palette.cieloAlto);
    curves.shadowsDensity = COLOR_GRADING.shadowsDensity;
    curves.shadowsExposure = COLOR_GRADING.shadowsExposure;
    curves.highlightsHue = hueDegrees(palette.sol);
    curves.highlightsDensity = COLOR_GRADING.highlightsDensity;
    curves.midtonesSaturation = COLOR_GRADING.midtonesSaturation;
    image.colorCurves = curves;
    image.colorCurvesEnabled = true;

    pipeline.grainEnabled = true;
    pipeline.grain.intensity = 5;
    pipeline.grain.animated = true;
    return pipeline;
}
