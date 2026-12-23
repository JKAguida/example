/**
 * Cuánto trabajo pide el valle a la tarjeta gráfica, según el dispositivo. En el móvil se recortan las sombras, el
 * suavizado, el pasto, las flores y piedrecitas y los pinos detallados: el agua, las sombras y el pasto juntos son lo más
 * caro de la escena. Puro: se prueba en Node (tests/frontend/valley-grass.test.mjs).
 */
const DESKTOP = Object.freeze({
    shadowMapSize: 2048, // píxeles del mapa de sombras de cada cascada
    shadowCascades: 3, // cerca, medio y lejos: sombras nítidas cerca que aun así llegan lejos
    msaaSamples: 4, // suavizado de bordes del postproceso
    grassRadius: 32, // metros alrededor de la cámara con matas de pasto
    grassPerCell: 110, // candidatas por celda de 8 × 8 m (se queda una parte, según la densidad)
    pineRadius: 70, // metros alrededor de la cámara con pinos detallados; más allá, los conos
    flowersPerCell: 40, // candidatas a mata de flores por celda de 8 × 8 m (solo cuajan en sus manchas)
    pebblesPerCell: 24, // candidatas a grupo de piedrecitas (cuajan sobre todo en la orilla y al pie de las agujas)
    godRaySamples: 48, // pasos hacia el sol por píxel en los rayos de luz
});

const MOBILE = Object.freeze({
    shadowMapSize: 1024,
    shadowCascades: 2,
    msaaSamples: 1, // en su lugar, FXAA (más barato)
    grassRadius: 20,
    grassPerCell: 60,
    pineRadius: 40,
    flowersPerCell: 20,
    pebblesPerCell: 12,
    godRaySamples: 24,
});

/** Los ajustes para un dispositivo: { isMobile } lo da Babylon (engine.hostInformation.isMobile). */
export function qualityFor({ isMobile }) {
    return isMobile ? MOBILE : DESKTOP;
}
