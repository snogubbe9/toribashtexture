// Reusable 3D viewer: texture page, uploader preview and thumbnail rendering share this.
import {
  Raycaster, Vector2, DataTexture, RGBAFormat, UnsignedByteType,
  Texture, MeshPhysicalMaterial, PMREMGenerator, NeutralToneMapping, CanvasTexture, PlaneGeometry, MeshBasicMaterial, Mesh,
  WebGLRenderer, Scene, PerspectiveCamera, HemisphereLight, DirectionalLight, Clock,
  Box3, Vector3, Color, MeshStandardMaterial, SRGBColorSpace, LinearMipmapLinearFilter, LinearFilter,
} from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { TGALoader } from 'three/examples/jsm/loaders/TGALoader.js';
import { MeshoptDecoder } from 'three/examples/jsm/libs/meshopt_decoder.module.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { grade } from './colorgrade.js';
import { Background } from './backgrounds.js';
import { isBodyPart } from './parts.js';
import { buildRig, POSES, loadPosePref, savePosePref, JOINT_NAMES, jointForMesh, toReal, fromReal, loadCustomPoses, saveCustomPoses, encodePose, decodePose } from './poses.js';
import { label } from './parts.js';
import { grabCanvas } from './shot.js';

export const webglAvailable = () => {
  try { const c = document.createElement('canvas'); return !!(c.getContext('webgl2') || c.getContext('webgl')); } catch { return false; }
};

const MAT = { roughness: 0.78, metalness: 0, specularIntensity: 0.18, envMapIntensity: 0.6 };
const tga = new TGALoader();
let modelPromise = null;
const loadModel = (url) => (modelPromise ??= new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).loadAsync(url));

/** Turn image bytes (or a File/Blob) into a WebGL-ready texture. */
export async function bytesToTexture(data, ext, aniso = 8) {
  let t;
  if (ext === 'tga') {
    // TGALoader.parse returns raw pixel data (not a Texture) in current three.js
    const d = tga.parse(data instanceof Blob ? await data.arrayBuffer() : data);
    if (!d?.data || !d.width || !d.height) throw new Error('Unreadable TGA');
    t = new DataTexture(d.data, d.width, d.height, RGBAFormat, UnsignedByteType);
    t.flipY = d.flipY ?? true;
    t.generateMipmaps = true;
  } else {
    const blob = data instanceof Blob ? data : new Blob([data], { type: ext === 'jpg' || ext === 'jpeg' ? 'image/jpeg' : ext === 'webp' ? 'image/webp' : 'image/png' });
    const bmp = await createImageBitmap(blob, { imageOrientation: 'flipY' });
    t = new Texture(bmp);
    t.flipY = false;
  }
  t.colorSpace = SRGBColorSpace;
  t.anisotropy = aniso;
  t.minFilter = LinearMipmapLinearFilter; t.magFilter = LinearFilter;
  t.needsUpdate = true;
  return t;
}

/**
 * createViewer(root, { model, body, joint, background })
 * Returns { setTexture(part, tex|null), setColors(body, joint), setBackground(id), setMode(m), frame(), thumbnail(), dispose() }
 */
export async function createViewer(root, opts = {}) {
  const renderer = new WebGLRenderer({ antialias: true, alpha: true, powerPreference: 'high-performance' });
  const quality = () => Math.min(3, Math.max(2, (window.devicePixelRatio || 1) * 1.5));
  renderer.setPixelRatio(quality());
  renderer.outputColorSpace = SRGBColorSpace;
  renderer.toneMapping = NeutralToneMapping;
  renderer.autoClear = false;
  root.prepend(renderer.domElement);
  const aniso = renderer.capabilities.getMaxAnisotropy();

  const scene = new Scene();
  const camera = new PerspectiveCamera(32, 1, 1, 5000);
  scene.environment = new PMREMGenerator(renderer).fromScene(new RoomEnvironment(), 0.04).texture;
  scene.environmentIntensity = 0.45;
  scene.add(new HemisphereLight(0xffffff, 0x050506, 0.55));
  const key = new DirectionalLight(0xffffff, 1.7); key.position.set(140, 280, 240); scene.add(key);
  const rim = new DirectionalLight(0xdfe6ff, 0.45); rim.position.set(-220, 160, -220); scene.add(rim);

  const bg = new Background();
  let bgOn = !!opts.background;
  if (bgOn) bg.set(opts.background);

  const controls = new OrbitControls(camera, renderer.domElement);
  controls.enableDamping = true;
  controls.dampingFactor = 0.08;
  controls.autoRotate = opts.autoRotate ?? !matchMedia('(prefers-reduced-motion: reduce)').matches;
  controls.autoRotateSpeed = 1.6;
  controls.enablePan = false;

  const gltf = await loadModel(opts.model || (document.documentElement.dataset.base || '') + '/models/tori.glb');
  const model = gltf.scene.clone(true);
  scene.add(model);
  const box = new Box3().setFromObject(model);
  const rig = buildRig(model);
  const size = box.getSize(new Vector3());
  const center = box.getCenter(new Vector3());
  const radius = Math.max(size.x, size.y, size.z);
  camera.near = radius / 200; camera.far = radius * 20; camera.updateProjectionMatrix();

  // Soft contact shadow
  const sc = document.createElement('canvas'); sc.width = sc.height = 256;
  const g = sc.getContext('2d'); const grd = g.createRadialGradient(128, 128, 0, 128, 128, 128);
  grd.addColorStop(0, 'rgba(0,0,0,0.45)'); grd.addColorStop(1, 'rgba(0,0,0,0)');
  g.fillStyle = grd; g.fillRect(0, 0, 256, 256);
  const shadow = new Mesh(new PlaneGeometry(size.x * 0.9, size.z * 4), new MeshBasicMaterial({ map: new CanvasTexture(sc), transparent: true, depthWrite: false }));
  shadow.rotation.x = -Math.PI / 2; shadow.position.set(center.x, box.min.y + 0.5, center.z);
  scene.add(shadow);

  // Materials per mesh
  const meshes = {};
  const body = new Color(opts.body || '#ffffff');
  const joint = new Color(opts.joint || '#ffffff');
  const textures = {};
  let mode = 'textured';
  model.traverse((o) => {
    if (!o.isMesh) return;
    o.material = o.material.clone();
    o.userData.textured = grade(new MeshPhysicalMaterial({ ...MAT }));
    o.userData.colors = grade(new MeshPhysicalMaterial({ ...MAT }));
    o.userData.wire = new MeshStandardMaterial({ color: 0x9aa3b5, wireframe: true });
    meshes[o.name] = o;
  });
  const paint = () => {
    for (const [name, m] of Object.entries(meshes)) {
      const base = isBodyPart(name) ? body : joint;
      const tex = textures[name] || null;
      m.userData.textured.map = tex;
      m.userData.textured.color.copy(tex ? new Color(0xffffff) : base);
      m.userData.textured.needsUpdate = true;
      m.userData.colors.color.copy(base);
      m.material = mode === 'colors' ? m.userData.colors : mode === 'wireframe' ? m.userData.wire : m.userData.textured;
    }
  };

  // Camera framing: head-only packs get a close-up of just the head and neck
  let home = new Vector3(), target = new Vector3();
  const frame = () => {
    const parts = Object.keys(textures);
    const headOnly = parts.length === 1 && parts[0] === 'Head';
    for (const [name, m] of Object.entries(meshes)) m.visible = !headOnly || name === 'Head' || name === 'Neck';
    shadow.visible = !headOnly;
    if (headOnly) {
      const hb = new Box3().setFromObject(meshes.Head);
      const hs = hb.getSize(new Vector3()).length();
      target.copy(hb.getCenter(new Vector3()));
      home.set(target.x + hs * 0.25, target.y + hs * 0.2, target.z + hs * 1.6);
      controls.minDistance = hs * 0.6; controls.maxDistance = hs * 5;
    } else {
      target.copy(center);
      home.set(center.x + radius * 0.35, center.y + radius * 0.1, center.z + radius * 1.9);
      controls.minDistance = radius * 0.25; controls.maxDistance = radius * 4;
    }
    controls.target.copy(target);
    camera.position.copy(home);
    controls.update();
  };

  // Resize + render loop (only while visible)
  const resize = () => {
    const w = root.clientWidth, h = root.clientHeight;
    if (!w || !h) return;
    renderer.setPixelRatio(quality());
    renderer.setSize(w, h, false);
    camera.aspect = w / h; camera.updateProjectionMatrix();
  };
  const ro = new ResizeObserver(resize); ro.observe(root); resize();
  const clock = new Clock();
  let visible = true, raf = 0, alive = true;
  let last = performance.now();
  const loop = () => {
    if (!alive) return;
    const now = performance.now(); const dt = Math.min(0.1, (now - last) / 1000); last = now;
    rig?.update(dt);
    controls.update();
    renderer.clear();
    if (bgOn) bg.render(renderer, clock.getElapsedTime());
    renderer.render(scene, camera);
    raf = visible ? requestAnimationFrame(loop) : 0;
  };
  const io = new IntersectionObserver(([e]) => { visible = e.isIntersecting; if (visible && !raf) loop(); });
  io.observe(root);

  paint(); frame(); loop();
  root.classList.add('ready');

  // Click (not drag) on the model -> pick the joint that moves that part
  const ray = new Raycaster(); const ndc = new Vector2();
  let pickHandler = null, downAt = null;
  renderer.domElement.addEventListener('pointerdown', (e) => { downAt = [e.clientX, e.clientY]; });
  renderer.domElement.addEventListener('pointerup', (e) => {
    if (!pickHandler || !downAt || Math.hypot(e.clientX - downAt[0], e.clientY - downAt[1]) > 5) return;
    const r = renderer.domElement.getBoundingClientRect();
    ndc.set(((e.clientX - r.left) / r.width) * 2 - 1, -((e.clientY - r.top) / r.height) * 2 + 1);
    ray.setFromCamera(ndc, camera);
    const hit = ray.intersectObjects(Object.values(meshes).filter((m) => m.visible), false)[0];
    if (hit) pickHandler(jointForMesh(hit.object.name));
  });
  let lit = null;
  const highlight = (joint) => {
    for (const n of [lit, joint]) {
      const m = n && meshes[n]; if (!m) continue;
      const on = n === joint;
      for (const mat of [m.userData.textured, m.userData.colors]) { mat.emissive.set(on ? 0xd71e28 : 0x000000); mat.emissiveIntensity = on ? 0.55 : 1; }
    }
    lit = joint;
  };

  const api = {
    renderer, controls, aniso, rig,
    onPick(fn) { pickHandler = fn; },
    highlight,
    async setTexture(part, tex) {
      if (textures[part] && textures[part] !== tex) textures[part].dispose();
      if (tex) textures[part] = tex; else delete textures[part];
      paint();
    },
    setPose(id, animate = true) { rig?.setPose(id, animate); },
    get headOnly() { const k = Object.keys(textures); return k.length === 1 && k[0] === 'Head'; },
    setColors(b, j) { body.set(b || '#ffffff'); joint.set(j || '#ffffff'); paint(); },
    setBackground(id) { bgOn = !!id; if (id) bg.set(id); root.classList.toggle('has-bg', bgOn); },
    setMode(m) { mode = m; paint(); },
    frame,
    reset() { camera.position.copy(home); controls.target.copy(target); controls.update(); },
    /**
     * Picture of the set alone as a canvas: current angle and pose, always transparent
     * (no background, no floor shadow) and trimmed to the model.
     */
    screenshot() {
      const w = root.clientWidth, h = root.clientHeight, hadShadow = shadow.visible, hadLit = lit;
      const max = Math.min(3200, renderer.capabilities.maxTextureSize);
      renderer.setPixelRatio(Math.min(Math.max(2, 2400 / Math.max(w, h)), max / Math.max(w, h)));
      renderer.setSize(w, h, false);
      shadow.visible = false;
      if (hadLit) highlight(null);                       // no pose-editor highlight in the picture
      try {
        controls.update();
        renderer.setClearColor(0x000000, 0);
        renderer.clear();
        renderer.render(scene, camera);
        return grabCanvas(renderer.domElement, true);
      } finally {
        shadow.visible = hadShadow;
        if (hadLit) highlight(hadLit);
        resize();
        renderer.clear(); if (bgOn) bg.render(renderer, clock.getElapsedTime()); renderer.render(scene, camera);
      }
    },
    /** Transparent 1024x1024 PNG like the existing thumbnails: head close-up if there's a head texture, else full body. */
    async thumbnail(px = 1024) {
      const r = new WebGLRenderer({ antialias: true, alpha: true, preserveDrawingBuffer: true });
      r.setPixelRatio(1); r.setSize(px, px, false);
      r.outputColorSpace = SRGBColorSpace; r.toneMapping = NeutralToneMapping;
      const cam = new PerspectiveCamera(28, 1, camera.near, camera.far);
      const vis = {};
      for (const [n, m] of Object.entries(meshes)) { vis[n] = m.visible; m.material = m.userData.textured; }
      const hadShadow = shadow.visible;
      if (textures.Head) {
        for (const [n, m] of Object.entries(meshes)) m.visible = n === 'Head' || n === 'Neck';
        shadow.visible = false;
        const hb = new Box3().setFromObject(meshes.Head); const hc = hb.getCenter(new Vector3()); const hs = hb.getSize(new Vector3()).length();
        cam.position.set(hc.x, hc.y + hs * 0.08, hc.z + hs * 1.45); cam.lookAt(hc.x, hc.y - hs * 0.06, hc.z);
      } else {
        cam.position.set(center.x + radius * 0.3, center.y + radius * 0.1, center.z + radius * 2.1); cam.lookAt(center);
      }
      // the environment map belongs to the main renderer's GL context, so build one for this renderer
      const mainEnv = scene.environment;
      const env = new PMREMGenerator(r).fromScene(new RoomEnvironment(), 0.04).texture;
      scene.environment = env;
      r.render(scene, cam);
      scene.environment = mainEnv;
      env.dispose();
      const blob = await new Promise((res) => r.domElement.toBlob(res, 'image/png'));
      r.dispose();
      for (const [n, m] of Object.entries(meshes)) m.visible = vis[n];
      shadow.visible = hadShadow;
      paint();
      return blob;
    },
    dispose() { alive = false; cancelAnimationFrame(raf); ro.disconnect(); io.disconnect(); renderer.dispose(); },
    bytesToTexture: (data, ext) => bytesToTexture(data, ext, aniso),
  };
  api.setBackground(bgOn ? bg.id : '');
  return api;
}

/** Wire the standard viewer buttons (modes, spin, reset, fullscreen) inside root. */
export function wireControls(root, v) {
  root.querySelectorAll('[data-mode]').forEach((btn) => btn.addEventListener('click', () => {
    root.querySelectorAll('[data-mode]').forEach((b) => b.setAttribute('aria-pressed', String(b === btn)));
    v.setMode(btn.dataset.mode);
  }));
  const spin = root.querySelector('[data-act="spin"]');
  spin?.setAttribute('aria-pressed', String(v.controls.autoRotate));
  spin?.addEventListener('click', () => { v.controls.autoRotate = !v.controls.autoRotate; spin.setAttribute('aria-pressed', String(v.controls.autoRotate)); });
  root.querySelector('[data-act="reset"]')?.addEventListener('click', () => v.reset());
  root.querySelector('[data-act="full"]')?.addEventListener('click', () => { document.fullscreenElement ? document.exitFullscreen() : root.requestFullscreen?.(); });
  v.controls.addEventListener('start', () => { if (v.controls.autoRotate) { v.controls.autoRotate = false; spin?.setAttribute('aria-pressed', 'false'); } });
}

/** Pose bar under the viewer ([data-pose-bar]) with presets, saved custom poses and a pose editor. */
export function mountPoses(bar, v) {
  if (!bar || !v.rig) return;
  const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  let custom = loadCustomPoses();
  let current = loadPosePref();
  // A shared pose link (#pose=...) opens straight in the editor
  const shared = location.hash.startsWith('#pose=') ? decodePose(location.hash.slice(6)) : null;

  const editor = document.createElement('div');
  editor.className = 'pose-editor'; editor.hidden = true;
  bar.after(editor);
  let sel = 'L_Shoulder', mirror = true;

  const applyCurrent = (animate) => {
    const c = custom.find((p) => p.id === current);
    if (c) v.rig.setJoints(c.joints, animate);
    else if (POSES[current]) v.setPose(current, animate);
    else { current = 'tpose'; v.setPose('tpose', animate); }
  };

  const drawBar = () => {
    bar.hidden = v.headOnly;
    bar.innerHTML = '<span class="pose-label">Pose</span>'
      + Object.entries(POSES).map(([id, p]) => `<button type="button" data-pose="${id}" aria-pressed="${id === current}">${p.name}</button>`).join('')
      + custom.map((p) => `<button type="button" class="pose-mine" data-pose="${esc(p.id)}" aria-pressed="${p.id === current}" title="Your pose">${esc(p.name)}</button>`).join('')
      + `<button type="button" class="pose-edit" data-edit aria-expanded="${!editor.hidden}">${editor.hidden ? 'Create pose' : 'Close editor'}</button>`;
  };

  const drawEditor = () => {
    const real = v.rig.getJoints()[sel] || [0, 0, 0];
    const val = fromReal(sel, real);
    const group = (side) => JOINT_NAMES.filter((j) => (side === 'C' ? !/^[LR]_/.test(j) : j.startsWith(side + '_')));
    const opt = (j) => `<option value="${j}" ${j === sel ? 'selected' : ''}>${label(j).replace(' (joint)', '')}</option>`;
    editor.innerHTML = `
      <div class="pe-row">
        <label class="pe-joint">Joint <select data-joint>
          <optgroup label="Spine & head">${group('C').map(opt).join('')}</optgroup>
          <optgroup label="Left">${group('L').map(opt).join('')}</optgroup>
          <optgroup label="Right">${group('R').map(opt).join('')}</optgroup>
        </select></label>
        <span class="pe-hint">…or click a joint on the model</span>
      </div>
      ${['Bend', 'Twist', 'Swing'].map((n, i) => `
        <label class="slider pe-slider"><span>${n}</span><input type="range" min="-180" max="180" step="1" value="${Math.round(val[i])}" data-axis="${i}"><output>${Math.round(val[i])}°</output></label>`).join('')}
      <div class="pe-row pe-actions">
        <label class="check"><input type="checkbox" data-mirror ${mirror ? 'checked' : ''}> Mirror left / right</label>
        <button type="button" class="btn btn-line btn-sm" data-reset-joint>Reset joint</button>
        <button type="button" class="btn btn-line btn-sm" data-reset-all>Reset all</button>
      </div>
      <div class="pe-row pe-save">
        <input type="text" maxlength="24" placeholder="Name your pose" data-pose-name aria-label="Pose name">
        <button type="button" class="btn btn-red btn-sm" data-save>Save pose</button>
        <button type="button" class="btn btn-line btn-sm" data-share>Copy link</button>
        ${custom.some((p) => p.id === current) ? '<button type="button" class="btn btn-line btn-sm" data-delete>Delete this pose</button>' : ''}
      </div>`;
    v.highlight(sel);
  };

  const openEditor = (open) => {
    editor.hidden = !open;
    v.onPick(open ? (j) => { if (j) { sel = j; drawEditor(); } } : null);
    if (open) drawEditor(); else v.highlight(null);
    drawBar();
  };

  const setAxis = (j, vals) => {
    v.rig.setJoint(j, toReal(j, vals));
    const twin = j.startsWith('L_') ? 'R_' + j.slice(2) : j.startsWith('R_') ? 'L_' + j.slice(2) : null;
    if (mirror && twin) v.rig.setJoint(twin, toReal(twin, vals));
  };

  bar.addEventListener('click', (e) => {
    if (e.target.closest('[data-edit]')) { openEditor(editor.hidden); return; }
    const b = e.target.closest('[data-pose]'); if (!b) return;
    current = b.dataset.pose; savePosePref(current); applyCurrent(true);
    drawBar(); if (!editor.hidden) setTimeout(drawEditor, 500);
  });

  editor.addEventListener('input', (e) => {
    const t = e.target;
    if (t.matches('[data-axis]')) {
      const vals = [...editor.querySelectorAll('[data-axis]')].map((x) => Number(x.value));
      t.nextElementSibling.textContent = t.value + '°';
      setAxis(sel, vals);
    }
  });
  editor.addEventListener('change', (e) => {
    if (e.target.matches('[data-joint]')) { sel = e.target.value; drawEditor(); }
    if (e.target.matches('[data-mirror]')) mirror = e.target.checked;
  });
  editor.addEventListener('click', async (e) => {
    const t = e.target.closest('button'); if (!t) return;
    if (t.matches('[data-reset-joint]')) { setAxis(sel, [0, 0, 0]); drawEditor(); }
    if (t.matches('[data-reset-all]')) { v.rig.setJoints({}, true); setTimeout(drawEditor, 500); }
    if (t.matches('[data-save]')) {
      const input = editor.querySelector('[data-pose-name]');
      const name = (input.value.trim() || 'My pose').slice(0, 24);
      const existing = custom.find((p) => p.name.toLowerCase() === name.toLowerCase());
      const entry = { id: existing?.id || 'c' + Date.now().toString(36), name, joints: v.rig.getJoints() };
      custom = existing ? custom.map((p) => (p === existing ? entry : p)) : [...custom, entry];
      saveCustomPoses(custom); current = entry.id; savePosePref(current);
      drawBar(); drawEditor(); flash(t, 'Saved');
    }
    if (t.matches('[data-share]')) {
      const url = location.origin + location.pathname + '#pose=' + encodePose(v.rig.getJoints());
      try { await navigator.clipboard.writeText(url); flash(t, 'Link copied'); } catch { prompt('Copy this link:', url); }
    }
    if (t.matches('[data-delete]')) {
      custom = custom.filter((p) => p.id !== current); saveCustomPoses(custom);
      current = 'tpose'; savePosePref(current); applyCurrent(true); drawBar(); drawEditor();
    }
  });
  const flash = (btn, msg) => { const old = btn.textContent; btn.textContent = msg; setTimeout(() => { btn.textContent = old; }, 1400); };

  drawBar();
  if (shared) { v.rig.setJoints(shared, false); current = ''; openEditor(true); }
  else applyCurrent(false);
  return { refresh: () => { bar.hidden = v.headOnly; if (v.headOnly && !editor.hidden) openEditor(false); } };
}
