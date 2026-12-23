/**
 * El acabado de la imagen (DefaultRenderingPipeline del núcleo de Babylon): un bloom suave en el sol y los cristales, un
 * poco más de contraste, grano fino y una viñeta del color terroso de la paleta. Va atado a la cámara: si la cámara cambia
 * (entrega 3), hay que darle la nueva.
 *
 * Sin mapeo de tonos: se probaron ACES y el neutro de Khronos y los dos apagaban el naranja del cielo y el resplandor del
 * sol, que es lo que define la imagen de referencia (ver docs/decisiones/frontend.md).
 */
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

    pipeline.grainEnabled = true;
    pipeline.grain.intensity = 5;
    pipeline.grain.animated = true;
    return pipeline;
}
