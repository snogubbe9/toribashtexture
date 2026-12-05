// Spinning 3D heads in gallery cards.
// One shared WebGL renderer draws every visible card, then copies the frame into that card's 2D canvas
// (browsers cap WebGL contexts at ~16 per page, a gallery has 30+ cards).
import {
  WebGLRenderer, Scene, PerspectiveCamera, HemisphereLight, DirectionalLight, Box3, Vector3, Group,
  MeshPhysicalMaterial, Texture, SRGBColorSpace, NeutralToneMapping, PMREMGenerator,
  LinearMipmapLinearFilter, LinearFilter,
} from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { TGALoader } from 'three/examples/jsm/loaders/TGALoader.js';
import { MeshoptDecoder } from 'three/examples/jsm/libs/meshopt_decoder.module.js';
import { grade } from './colorgrade.js';
import { bytesToTexture } from './viewer-core.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';

const SPIN = (Math.PI * 2) / 14;   // one turn every 14 s
const MAX_TEX = 4096;              // full quality (originals are at most 2048 wide)
const reduceMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;

function webgl() {
  try { const c = document.createElement('canvas'); return !!c.getContext('webgl2'); } catch { return false; }
}

let shared = null;
async function setup() {
  if (shared) return shared;
  shared = (async () => {
    const renderer = new WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
    renderer.outputColorSpace = SRGBColorSpace;
    renderer.toneMapping = NeutralToneMapping;
    renderer.setClearColor(0x000000, 0);

    const scene = new Scene();
    scene.environment = new PMREMGenerator(renderer).fromScene(new RoomEnvironment(), 0.04).texture;
    scene.environmentIntensity = 0.45;
    scene.add(new HemisphereLight(0xffffff, 0x050506, 0.55));
    const key = new DirectionalLight(0xffffff, 1.7); key.position.set(140, 280, 240); scene.add(key);
    const rim = new DirectionalLight(0xdfe6ff, 0.45); rim.position.set(-220, 160, -220); scene.add(rim);

    const gltf = await new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).loadAsync((document.documentElement.dataset.base || '') + '/models/tori.glb');
    const headSrc = gltf.scene.getObjectByName('Head');
    const neckSrc = gltf.scene.getObjectByName('Neck');
    headSrc.updateWorldMatrix(true, false);
    neckSrc?.updateWorldMatrix(true, false);
    const box = new Box3().setFromObject(headSrc);
    const center = box.getCenter(new Vector3());
    const size = box.getSize(new Vector3()).length();

    // Pivot so the head spins around its own centre
    const pivot = new Group();
    pivot.position.copy(center);
    scene.add(pivot);
    const place = (src) => {
      const m = src.clone();
      m.geometry = src.geometry;
      m.matrixAutoUpdate = false;
      m.matrix.copy(src.matrixWorld);
      m.matrix.elements[12] -= center.x; m.matrix.elements[13] -= center.y; m.matrix.elements[14] -= center.z;
      pivot.add(m);
      return m;
    };
    const head = place(headSrc);
    const neck = neckSrc ? place(neckSrc) : null;
    const plain = new MeshPhysicalMaterial({ color: 0xffffff, roughness: 0.78, specularIntensity: 0.18, envMapIntensity: 0.6 });
    if (neck) neck.material = plain;

    const camera = new PerspectiveCamera(28, 1, size / 50, size * 20);
    camera.position.set(center.x, center.y + size * 0.08, center.z + size * 1.4);
    camera.lookAt(center.x, center.y - size * 0.06, center.z);

    return { renderer, scene, camera, pivot, head, plain, tga: new TGALoader(), aniso: renderer.capabilities.getMaxAnisotropy() };
  })();
  return shared;
}

async function loadHeadTexture(info, tga, aniso) {
  const keyBytes = Uint8Array.from(atob(info.key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const key = await crypto.subtle.importKey('raw', keyBytes, 'AES-CTR', false, ['decrypt']);
  const res = await fetch(info.base + 'Head?t=' + encodeURIComponent(info.token), { credentials: 'same-origin', cache: 'no-store' });
  if (!res.ok) throw new Error('tex ' + res.status);
  const buf = new Uint8Array(await res.arrayBuffer());
  const plain = await crypto.subtle.decrypt({ name: 'AES-CTR', counter: buf.slice(0, 16), length: 128 }, key, buf.slice(16));
  let t;
  if (info.ext === 'tga') {
    t = await bytesToTexture(plain, 'tga', aniso);
  } else {
    const blob = new Blob([plain], { type: info.ext === 'jpg' || info.ext === 'jpeg' ? 'image/jpeg' : info.ext === 'webp' ? 'image/webp' : 'image/png' });
    const probe = await createImageBitmap(blob);
    const scale = Math.min(1, MAX_TEX / Math.max(probe.width, probe.height));
    const bmp = scale < 1
      ? await createImageBitmap(blob, { imageOrientation: 'flipY', resizeWidth: Math.round(probe.width * scale), resizeHeight: Math.round(probe.height * scale), resizeQuality: 'high' })
      : await createImageBitmap(blob, { imageOrientation: 'flipY' });
    probe.close();
    t = new Texture(bmp);
    t.flipY = false;
  }
  t.colorSpace = SRGBColorSpace;
  t.minFilter = LinearMipmapLinearFilter; t.magFilter = LinearFilter;
  t.anisotropy = aniso;
  t.needsUpdate = true;
  return grade(new MeshPhysicalMaterial({ map: t, roughness: 0.78, specularIntensity: 0.18, envMapIntensity: 0.6 }));
}

// ---------------------------------------------------------------- cards
const cards = new Map();   // element -> state
let running = false;
let last = performance.now();

function frame(now) {
  const dt = Math.min(0.1, (now - last) / 1000);
  last = now;
  const visible = [...cards.values()].filter((c) => c.visible && c.material);
  if (!visible.length || !shared) { running = false; return; }
  shared.then(({ renderer, scene, camera, pivot, head }) => {
    // supersampled: 2x the screen's pixel density (at least 3x CSS pixels, max 4x), then scaled down smoothly
    const dpr = Math.min(4, Math.max(3, (window.devicePixelRatio || 1) * 2));
    for (const c of visible) {
      const w = c.canvas.clientWidth, h = c.canvas.clientHeight;
      if (!w || !h) continue;
      const pw = Math.round(w * dpr), ph = Math.round(h * dpr);
      if (c.canvas.width !== pw || c.canvas.height !== ph) { c.canvas.width = pw; c.canvas.height = ph; }
      if (renderer.domElement.width !== pw || renderer.domElement.height !== ph) renderer.setSize(pw, ph, false);
      camera.aspect = w / h; camera.updateProjectionMatrix();
      if (!reduceMotion) c.angle += dt * SPIN * (c.hover ? 3 : 1);
      pivot.rotation.y = c.angle;
      head.material = c.material;
      renderer.render(scene, camera);
      c.ctx.imageSmoothingQuality = 'high';
      c.ctx.clearRect(0, 0, pw, ph);
      c.ctx.drawImage(renderer.domElement, 0, 0);
    }
  });
  requestAnimationFrame(frame);
}
function kick() { if (!running) { running = true; last = performance.now(); requestAnimationFrame(frame); } }

const io = new IntersectionObserver((entries) => {
  for (const e of entries) {
    const c = cards.get(e.target);
    if (!c) continue;
    c.visible = e.isIntersecting;
    if (c.visible && !c.loading) start(c);
  }
  kick();
}, { rootMargin: '200px 0px' });

// Free GPU memory for cards far outside the viewport (full-size textures add up)
const far = new IntersectionObserver((entries) => {
  for (const e of entries) {
    const c = cards.get(e.target);
    if (!c || e.isIntersecting || !c.material) continue;
    c.material.map?.dispose(); c.material.dispose();
    c.material = null; c.loading = false;
    c.el.classList.remove('is-3d');
  }
}, { rootMargin: '1600px 0px' });

async function start(c) {
  c.loading = true;
  try {
    const s = await setup();
    c.material = await loadHeadTexture(c.info, s.tga, s.aniso);
    c.el.classList.add('is-3d');
    kick();
  } catch (err) {
    console.warn('3D preview failed, keeping thumbnail', err);
  }
}

function register(el) {
  if (cards.has(el)) return;
  let info;
  try { info = JSON.parse(el.dataset.head3d); } catch { return; }
  const canvas = document.createElement('canvas');
  canvas.className = 'card-3d';
  canvas.setAttribute('aria-hidden', 'true');
  el.append(canvas);
  const card = el.closest('.card');
  const c = { el, info, canvas, ctx: canvas.getContext('2d'), angle: 0, visible: false, loading: false, material: null, hover: false };
  card?.addEventListener('mouseenter', () => { c.hover = true; });
  card?.addEventListener('mouseleave', () => { c.hover = false; });
  cards.set(el, c);
  io.observe(el);
  far.observe(el);
}

if (webgl() && window.crypto?.subtle) {
  const scan = (root) => root.querySelectorAll?.('[data-head3d]').forEach(register);
  scan(document);
  new MutationObserver((muts) => muts.forEach((m) => m.addedNodes.forEach((n) => { if (n.nodeType === 1) { if (n.matches('[data-head3d]')) register(n); scan(n); } })))
    .observe(document.body, { childList: true, subtree: true });
}
