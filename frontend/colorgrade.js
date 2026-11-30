// Viewer colour preferences (saturation + RGB balance), shared by the texture viewer and gallery heads.
// One set of uniforms feeds every material, so moving a slider updates all models instantly.
// Saved per visitor in localStorage.
import { Vector3 } from 'three';

const KEY = 'tb-colour';
export const DEFAULTS = { s: 82, r: 100, g: 100, b: 100 };   // percent

const uniforms = { uSaturation: { value: 0.82 }, uTint: { value: new Vector3(1, 1, 1) } };

export function loadPrefs() {
  try { return { ...DEFAULTS, ...JSON.parse(localStorage.getItem(KEY) || '{}') }; } catch { return { ...DEFAULTS }; }
}
export function savePrefs(p) {
  try { localStorage.setItem(KEY, JSON.stringify(p)); } catch { /* private mode etc. */ }
}
export function applyPrefs(p) {
  uniforms.uSaturation.value = p.s / 100;
  uniforms.uTint.value.set(p.r / 100, p.g / 100, p.b / 100);
}
applyPrefs(loadPrefs());

/** Hook a material into the shared colour grading. */
export function grade(material) {
  material.onBeforeCompile = (shader) => {
    shader.uniforms.uSaturation = uniforms.uSaturation;
    shader.uniforms.uTint = uniforms.uTint;
    shader.fragmentShader = 'uniform float uSaturation;\nuniform vec3 uTint;\n' + shader.fragmentShader.replace(
      '#include <map_fragment>',
      `#include <map_fragment>
      float tbLum = dot(diffuseColor.rgb, vec3(0.2126, 0.7152, 0.0722));
      diffuseColor.rgb = max(mix(vec3(tbLum), diffuseColor.rgb, uSaturation), 0.0) * uTint;`
    );
  };
  material.customProgramCacheKey = () => 'tb-grade';
  return material;
}

/** Wire up the slider panel inside a viewer (if present). onChange re-renders. */
export function mountPanel(root, onChange) {
  const panel = root.querySelector('[data-colour-panel]');
  const toggle = root.querySelector('[data-act="adjust"]');
  if (!panel || !toggle) return;
  let prefs = loadPrefs();
  const inputs = [...panel.querySelectorAll('input[type=range]')];
  const sync = () => inputs.forEach((i) => {
    i.value = prefs[i.name];
    i.closest('.slider').querySelector('output').textContent = prefs[i.name] + '%';
  });
  sync();
  inputs.forEach((i) => i.addEventListener('input', () => {
    prefs = { ...prefs, [i.name]: Number(i.value) };
    i.closest('.slider').querySelector('output').textContent = i.value + '%';
    applyPrefs(prefs); savePrefs(prefs); onChange?.();
  }));
  panel.querySelector('[data-reset]')?.addEventListener('click', () => {
    prefs = { ...DEFAULTS }; sync(); applyPrefs(prefs); savePrefs(prefs); onChange?.();
  });
  toggle.addEventListener('click', () => {
    const open = panel.hidden;
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
  });
}
