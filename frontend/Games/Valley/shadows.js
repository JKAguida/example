/**
 * Las sombras del sol. Con el sol rasante del atardecer son largas y es lo que más volumen da al valle. Sombras en
 * cascada (CascadedShadowGenerator): varios mapas, uno por tramo de distancia, para que sean nítidas cerca de la cámara y
 * aun así lleguen lejos. Los cristales no proyectan sombra: brillan, y una sombra opaca de algo translúcido se vería mal.
 */
export function createShadows(scene, sunLight, { casters, receivers }, quality, BABYLON) {
    const shadows = new BABYLON.CascadedShadowGenerator(quality.shadowMapSize, sunLight);
    shadows.numCascades = quality.shadowCascades;
    shadows.shadowMaxZ = 260; // más allá, la niebla tapa casi todo: no merece la pena sombrear
    shadows.lambda = 0.85; // reparte las cascadas dando más resolución a lo cercano
    shadows.stabilizeCascades = true; // sin parpadeo de bordes al mover la cámara
    shadows.usePercentageCloserFiltering = true; // bordes suaves
    shadows.filteringQuality = BABYLON.ShadowGenerator.QUALITY_MEDIUM;
    shadows.bias = 0.004; // sin "acné" (rayas de sombra sobre la propia superficie)...
    shadows.normalBias = 0.03; // ...sobre todo en las laderas, casi paralelas al sol
    shadows.darkness = 0.35; // 0 sería negro: la luz del cielo rellena las sombras
    shadows.depthClamp = true;

    for (const mesh of casters) shadows.addShadowCaster(mesh, false);
    for (const mesh of receivers) mesh.receiveShadows = true;
    return shadows;
}
