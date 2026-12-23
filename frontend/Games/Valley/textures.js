/**
 * Pasa los píxeles calculados por los módulos puros (detail-textures.js, terrain-mix.js) a texturas de Babylon. Los píxeles
 * de cada textura de detalle se calculan una sola vez; cada uso (terreno, agujas, piedras) recibe su propia textura de
 * Babylon, porque cada uno la repite a una escala distinta y la escala va en la textura.
 */
import { detailTexturePixels } from './detail-textures.js';

/** Una textura dinámica de size × size con esos píxeles RGBA, que se repite al salirse de [0, 1]. */
export function textureFromPixels(name, pixels, size, scene, BABYLON, { mipmaps = true, repeat = true } = {}) {
    const texture = new BABYLON.DynamicTexture(name, { width: size, height: size }, scene, mipmaps);
    const context = texture.getContext();
    const image = context.createImageData(size, size);
    image.data.set(pixels);
    context.putImageData(image, 0, 0);
    texture.update();
    const mode = repeat ? BABYLON.Texture.WRAP_ADDRESSMODE : BABYLON.Texture.CLAMP_ADDRESSMODE;
    texture.wrapU = mode;
    texture.wrapV = mode;
    // Mirada rasante (el suelo a lo lejos): sin filtrado anisótropo, el detalle se emborrona en una mancha.
    texture.anisotropicFilteringLevel = 8;
    return texture;
}

const pixelCache = new Map();

/**
 * La máscara de luminosidad y el mapa de normales de un tipo ('grass', 'rock' o 'sand'), repetidos uScale veces a lo
 * ancho y vScale a lo alto de las coordenadas de textura de la malla.
 */
export function detailTexture(kind, scene, BABYLON, { uScale = 1, vScale = uScale } = {}) {
    if (!pixelCache.has(kind)) pixelCache.set(kind, detailTexturePixels(kind));
    const { size, luminance, normal } = pixelCache.get(kind);
    const result = {
        luminance: textureFromPixels(`${kind}-detail`, luminance, size, scene, BABYLON),
        normal: textureFromPixels(`${kind}-normal`, normal, size, scene, BABYLON),
    };
    for (const texture of Object.values(result)) {
        texture.uScale = uScale;
        texture.vScale = vScale;
    }
    return result;
}
