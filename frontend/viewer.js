// 3D texture viewer. Built with esbuild into public/assets/js/viewer.js (npm run build).
import {
  Texture,
  WebGLRenderer, Scene, PerspectiveCamera, HemisphereLight, DirectionalLight, AmbientLight,
  Box3, Vector3, Color, MeshStandardMaterial, SRGBColorSpace, LinearMipmapLinearFilter, LinearFilter,
} from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { TGALoader } from 'three/examples/jsm/loaders/TGALoader.js';
import { MeshoptDecoder } from 'three/examples/jsm/libs/meshopt_decoder.module.js';

const isBodyPart = (name) => name === 'Head' || name.startsWith('BP_');

function webglAvailable() {
  try { const c = document.createElement('canvas'); return !!(c.getContext('webgl2') || c.getContext('webgl')); }
  catch { return false; }
}

async function mount(root) {
  const cfg = JSON.parse(root.querySelector('[data-viewer-config]').textContent);
  const status = root.querySelector('[data-status]');
  if (!webglAvailable()) { if (status) status.textContent = '3D preview needs WebGL — showing the thumbnail.'; return; }

  const renderer = new WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
  renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, 2));
  renderer.outputColorSpace = SRGBColorSpace;
  root.prepend(renderer.domElement);

  const scene = new Scene();
  const camera = new PerspectiveCamera(35, 1, 1, 5000);
  scene.add(new HemisphereLight(0xffffff, 0x30343c, 1.4));
  scene.add(new AmbientLight(0xffffff, 0.35));
  const key = new DirectionalLight(0xffffff, 1.6); key.position.set(120, 260, 220); scene.add(key);
  const rim = new DirectionalLight(0xb8c4ff, 0.6); rim.position.set(-200, 150, -200); scene.add(rim);

  const controls = new OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.08;
  controls.autoRotate = !matchMedia('(prefers-reduced-motion: reduce)').matches;
  controls.autoRotateSpeed = 1.6;
  controls.enablePan = false;

  // Model
  const loader = new GLTFLoader().setMeshoptDecoder(MeshoptDecoder);
  const gltf = await loader.loadAsync(cfg.model);
  const model = gltf.scene;
  scene.add(model);

  // Frame the camera on the model
  const box = new Box3().setFromObject(model);
  const size = box.getSize(new Vector3());
  const center = box.getCenter(new Vector3());
  const radius = Math.max(size.x, size.y, size.z);
  let home = new Vector3(center.x + radius * 0.35, center.y + radius * 0.1, center.z + radius * 1.9);
  // Head-only packs: start close on the head (zoom out to see the whole body)
  const keys = Object.keys(cfg.parts || {});
  const headObj = keys.length === 1 && keys[0] === 'Head' ? model.getObjectByName('Head') : null;
  if (headObj) {
    const hb = new Box3().setFromObject(headObj);
    const hs = hb.getSize(new Vector3()).length();
    center.copy(hb.getCenter(new Vector3()));
    home = new Vector3(center.x + hs * 0.25, center.y + hs * 0.2, center.z + hs * 1.6);
    // like the thumbnails: show the head (and neck) only
    model.traverse((o) => { if (o.isMesh && o.name !== 'Head' && o.name !== 'Neck') o.visible = false; });
    controls.minDistance = hs * 0.6;
    controls.maxDistance = hs * 5;
  }
  controls.target.copy(center);
  if (!headObj) { controls.minDistance = radius * 0.25; controls.maxDistance = radius * 4; }
  camera.position.copy(home);
  camera.near = radius / 200; camera.far = radius * 20; camera.updateProjectionMatrix();

  // Textures arrive encrypted (AES-CTR, 16-byte IV prefix) and are decrypted in memory.
  const tgaLoader = new TGALoader();
  const maxAniso = renderer.capabilities.getMaxAnisotropy();
  const keyBytes = Uint8Array.from(atob(cfg.key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const aesKey = await crypto.subtle.importKey('raw', keyBytes, 'AES-CTR', false, ['decrypt']);
  const mime = { png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', webp: 'image/webp' };
  const loadTex = async (part, ext) => {
    try {
      const res = await fetch(cfg.base + encodeURIComponent(part) + '?t=' + encodeURIComponent(cfg.token), { credentials: 'same-origin', cache: 'no-store' });
      if (!res.ok) return null;
      const buf = new Uint8Array(await res.arrayBuffer());
      const plain = await crypto.subtle.decrypt({ name: 'AES-CTR', counter: buf.slice(0, 16), length: 128 }, aesKey, buf.slice(16));
      let t;
      if (ext === 'tga') {
        t = tgaLoader.parse(plain);
      } else {
        const bmp = await createImageBitmap(new Blob([plain], { type: mime[ext] || 'image/png' }), { imageOrientation: 'flipY' });
        t = new Texture(bmp);
        t.flipY = false;
      }
      t.colorSpace = SRGBColorSpace;
      t.anisotropy = Math.min(8, maxAniso);
      t.minFilter = LinearMipmapLinearFilter; t.magFilter = LinearFilter;
      t.needsUpdate = true;
      return t;
    } catch { return null; }
  };

  const meshes = [];
  model.traverse((o) => { if (o.isMesh) meshes.push(o); });
  const bodyColor = new Color(cfg.body || '#ffffff');
  const jointColor = new Color(cfg.joint || '#ffffff');
  const parts = cfg.parts || {};
  await Promise.all(meshes.map(async (m) => {
    const name = m.name || m.parent?.name || '';
    const tex = parts[name] ? await loadTex(name, parts[name]) : null;
    const base = (isBodyPart(name) ? bodyColor : jointColor).clone();
    m.userData.textured = new MeshStandardMaterial({ map: tex, color: tex ? 0xffffff : base, roughness: 0.62, metalness: 0 });
    m.userData.colors = new MeshStandardMaterial({ color: base, roughness: 0.62, metalness: 0 });
    m.userData.wire = new MeshStandardMaterial({ color: 0x9aa3b5, wireframe: true });
    m.material = m.userData.textured;
  }));

  // Resize
  const resize = () => {
    const w = root.clientWidth, h = root.clientHeight;
    renderer.setSize(w, h, false);
    camera.aspect = w / h; camera.updateProjectionMatrix();
  };
  new ResizeObserver(resize).observe(root);
  resize();

  // Render only while visible
  let visible = true, raf = 0;
  const loop = () => { controls.update(); renderer.render(scene, camera); raf = visible ? requestAnimationFrame(loop) : 0; };
  new IntersectionObserver(([e]) => { visible = e.isIntersecting; if (visible && !raf) loop(); }).observe(root);
  loop();
  root.classList.add('ready');

  // Controls UI
  root.querySelectorAll('[data-mode]').forEach((btn) => btn.addEventListener('click', () => {
    const mode = btn.dataset.mode;
    root.querySelectorAll('[data-mode]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
    meshes.forEach((m) => { m.material = mode === 'colors' ? m.userData.colors : mode === 'wireframe' ? m.userData.wire : m.userData.textured; });
  }));
  const spin = root.querySelector('[data-act="spin"]');
  spin?.setAttribute('aria-pressed', String(controls.autoRotate));
  spin?.addEventListener('click', () => { controls.autoRotate = !controls.autoRotate; spin.setAttribute('aria-pressed', String(controls.autoRotate)); });
  root.querySelector('[data-act="reset"]')?.addEventListener('click', () => { camera.position.copy(home); controls.target.copy(center); controls.update(); });
  root.querySelector('[data-act="full"]')?.addEventListener('click', () => {
    if (document.fullscreenElement) document.exitFullscreen(); else root.requestFullscreen?.();
  });
  // Stop auto-rotate once the user grabs the model
  controls.addEventListener('start', () => { if (controls.autoRotate) { controls.autoRotate = false; spin?.setAttribute('aria-pressed', 'false'); } });
}

document.querySelectorAll('[data-viewer]').forEach((root) => {
  mount(root).catch((err) => {
    console.error(err);
    const s = root.querySelector('[data-status]');
    if (s) s.textContent = 'Could not load the 3D preview.';
  });
});
