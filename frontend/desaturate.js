// Slightly desaturates a material's texture colour in the shader (1 = original, 0 = greyscale).
export const SATURATION = 0.82;

export function desaturate(material, amount = SATURATION) {
  material.onBeforeCompile = (shader) => {
    shader.uniforms.uSaturation = { value: amount };
    shader.fragmentShader = 'uniform float uSaturation;\n' + shader.fragmentShader.replace(
      '#include <map_fragment>',
      `#include <map_fragment>
      float tbLum = dot(diffuseColor.rgb, vec3(0.2126, 0.7152, 0.0722));
      diffuseColor.rgb = mix(vec3(tbLum), diffuseColor.rgb, uSaturation);`
    );
  };
  material.customProgramCacheKey = () => 'tb-desat';
  return material;
}
