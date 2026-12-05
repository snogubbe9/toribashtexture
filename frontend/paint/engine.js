// GPU paint engine: projects brush stamps from the camera (3D) or the flat sheet (2D) into each part's texture.
// Layers are RGBA8 render targets per part, created only when a part is first painted.
import {
  WebGLRenderer, WebGLRenderTarget, Scene, PerspectiveCamera, OrthographicCamera, Mesh, BufferGeometry, BufferAttribute,
  RawShaderMaterial, MeshStandardMaterial, MeshBasicMaterial, LineSegments, LineBasicMaterial, DataTexture, Texture,
  HemisphereLight, DirectionalLight, PMREMGenerator, NeutralToneMapping, SRGBColorSpace, NoColorSpace, GLSL3,
  NoBlending, CustomBlending, AddEquation, MaxEquation, OneFactor, OneMinusSrcAlphaFactor, DoubleSide,
  NearestFilter, LinearFilter, LinearMipmapLinearFilter, RGBAFormat, UnsignedByteType, HalfFloatType,
  Box3, Vector2, Vector3, Vector4, Matrix3, Matrix4, Color, Raycaster, DynamicDrawUsage,
} from 'three';
import { GLTFLoader } from 'three/examples/jsm/loaders/GLTFLoader.js';
import { MeshoptDecoder } from 'three/examples/jsm/libs/meshopt_decoder.module.js';
import { RoomEnvironment } from 'three/examples/jsm/environments/RoomEnvironment.js';
import { buildRig } from '../poses.js';
import { ALL, isBodyPart } from '../parts.js';
import * as G from './shaders.js';
import { ops } from './ops.js';
import { grabCanvas } from '../shot.js';

const UNDO_BYTES = 320 * 1048576, UNDO_STEPS = 60;
const twinOf = (n) => (/(^|_)L_/.test(n) ? n.replace(/(^|_)L_/, '$1R_') : n.replace(/(^|_)R_/, '$1L_'));
const raw = (frag, uniforms, vert = G.FULL_VERT, extra = {}) => new RawShaderMaterial({
  glslVersion: GLSL3, vertexShader: vert, fragmentShader: frag, blending: NoBlending, depthTest: false, depthWrite: false,
  uniforms: Object.fromEntries(Object.entries(uniforms).map(([k, value]) => [k, { value }])), ...extra,
});
const rgb = (hex) => { const n = parseInt(hex.slice(1), 16); return new Vector3((n >> 16) / 255, ((n >> 8) & 255) / 255, (n & 255) / 255); };
// Layers hold sRGB bytes; decode them when the lit / flat material samples the composite.
const antTime = { value: 0 };
const decodeMap = (m) => {
  m.userData.sel = { uSel: { value: null }, uUseSel: { value: false }, uTime: antTime };
  m.onBeforeCompile = (s) => {
    Object.assign(s.uniforms, m.userData.sel);
    s.vertexShader = s.vertexShader.replace('void main() {', 'varying vec2 vSelUv;\nvoid main() {\n vSelUv = uv;');
    s.fragmentShader = s.fragmentShader.replace('void main() {', 'varying vec2 vSelUv; uniform sampler2D uSel; uniform bool uUseSel; uniform float uTime;\n' + G.ANTS + G.SMOOTH + '\nvoid main() {')
      .replace('#include <dithering_fragment>', '#include <dithering_fragment>\n if (uUseSel && antsEdge(uSel, vSelUv) > 0.) gl_FragColor = vec4(vec3(step(.5, fract((gl_FragCoord.x + gl_FragCoord.y) / 10. + uTime))), 1.);');
    s.fragmentShader = s.fragmentShader.replace('#include <map_fragment>',
      '#ifdef USE_MAP\n vec3 tc = smoothTex(map, vMapUv);\n diffuseColor.rgb *= mix(pow((tc + .055) / 1.055, vec3(2.4)), tc / 12.92, vec3(lessThanEqual(tc, vec3(.04045))));\n#endif');
  };
  return m;
};

export async function createEngine(canvas, { model = (document.documentElement.dataset.base || '') + '/models/tori.glb', res = 1024, wideJoints = true } = {}) {
  const e = new Engine(canvas, res); e.wideJoints = wideJoints;
  const gltf = await new GLTFLoader().setMeshoptDecoder(MeshoptDecoder).loadAsync(model);
  e.setModel(gltf.scene);
  return e;
}

class Engine {
  constructor(canvas, res) {
    this.canvas = canvas; this.res = res;
    const r = this.r = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'high-performance' });
    r.outputColorSpace = SRGBColorSpace; r.toneMapping = NeutralToneMapping; r.autoClear = false;
    const gl = r.getContext();
    this.strokeType = gl.getExtension('EXT_color_buffer_float') || gl.getExtension('EXT_color_buffer_half_float') ? HalfFloatType : UnsignedByteType;
    this.maxRes = Math.min(4096, r.capabilities.maxTextureSize);

    this.scene = new Scene();
    this.scene.environment = new PMREMGenerator(r).fromScene(new RoomEnvironment(), 0.04).texture;
    this.scene.environmentIntensity = 0.4;
    this.scene.add(new HemisphereLight(0xffffff, 0x202024, 0.55));
    const key = new DirectionalLight(0xffffff, 1.2); key.position.set(140, 280, 240); this.scene.add(key);
    const rim = new DirectionalLight(0xdfe6ff, 0.6); rim.position.set(-220, 160, -220); this.scene.add(rim);
    this.cam = new PerspectiveCamera(32, 1, 1, 5000);

    // Fullscreen pass
    const tri = new BufferGeometry();
    tri.setAttribute('position', new BufferAttribute(new Float32Array([-1, -1, 0, 3, -1, 0, -1, 3, 0]), 3));
    this.fsMesh = new Mesh(tri); this.fsMesh.frustumCulled = false;
    this.fsScene = new Scene(); this.fsScene.add(this.fsMesh);
    this.ortho = new OrthographicCamera(-1, 1, 1, -1, 0, 1);
    this.m = {
      apply: raw(G.APPLY_FRAG, { uLayer: null, uStroke: null, uOffsets: null, uSel: null, uUseSel: false, uMono: false, uColor: new Vector3(), uDilate: true, uKeepAlpha: false, uMode: 0, uOpacity: 1, uBlur: 1 }),
      blend: raw(G.BLEND_FRAG, { uDst: null, uSrc: null, uMask: null, uClip: null, uClipMask: null, uUseMask: false, uUseClip: false, uUseClipMask: false, uOpacity: 1, uMode: 0 }),
      sel: raw(G.SEL_FRAG, { uA: null, uB: null, uOffsets: null, uHasA: false, uHasB: false, uDilate: false, uOp: 0, uRadius: 1 }),
      mask: raw(G.MASK_FRAG, { uSrc: null, uMask: null, uHas: false, uInvert: false, uLum: false }),
      mix: raw(G.MIX_FRAG, { uOld: null, uNew: null, uSel: null }),
      xf: raw(G.XF_FRAG, { uBase: null, uFloat: null, uInv: new Matrix3() }),
      adj: raw(G.ADJ_FRAG, { uSrc: null, uSel: null, uUseSel: false, uMode: 0, uV: new Vector4() }),
      grow: raw(G.GROW_FRAG, { uSrc: null, uFirst: true }),
      copy: raw(G.COPY_FRAG, { uSrc: null, uOff: new Vector2() }),
      scale: raw(G.SCALE_FRAG, { uSrc: null, uPremul: false }),
      fill: raw(G.WHITE_FRAG, { uColor: new Vector4() }),
      uvFill: raw(G.WHITE_FRAG, { uColor: new Vector4(1, 1, 1, 1), uModel: new Matrix4(), uNormal: new Matrix3() }, G.UV_VERT, { side: DoubleSide }),
      stamp: raw(G.STAMP_FRAG, {
        uModel: new Matrix4(), uNormal: new Matrix3(), uVP: new Matrix4(), uCam: new Vector3(), uView: new Vector2(), uFar: 1, uBias: 0, uPx: 0,
        uProject: true, uOcclude: true, uMono: false, uDepth: null, uCount: 0,
        uS: Array.from({ length: G.MAX_STAMPS }, () => new Vector4()), uD: Array.from({ length: G.MAX_STAMPS }, () => new Vector4()),
        uColor: new Vector3(), uHard: 0, uRound: 1, uUseTip: false, uTip: null, uSource: 0, uAlbedo: null, uCloneOff: new Vector2(),
        uStencilMode: 0, uStencil: null, uStencilPos: new Vector4(), uStencilAspect: 1,
      }, G.UV_VERT, {
        side: DoubleSide, blending: CustomBlending, blendEquation: AddEquation, blendEquationAlpha: AddEquation, blendSrc: OneFactor, blendDst: OneMinusSrcAlphaFactor,
        blendSrcAlpha: OneFactor, blendDstAlpha: OneMinusSrcAlphaFactor, transparent: true,
      }),
    };
    this.paintMesh = new Mesh(new BufferGeometry(), this.m.stamp); this.paintMesh.frustumCulled = false;
    this.paintScene = new Scene(); this.paintScene.add(this.paintMesh);

    // Unit sheet for the 2D view (x,y = u,v)
    const q = new BufferGeometry();
    q.setAttribute('position', new BufferAttribute(new Float32Array([0, 0, 0, 1, 0, 0, 1, 1, 0, 0, 1, 0]), 3));
    q.setAttribute('normal', new BufferAttribute(new Float32Array([0, 0, 1, 0, 0, 1, 0, 0, 1, 0, 0, 1]), 3));
    q.setAttribute('uv', new BufferAttribute(new Float32Array([0, 0, 1, 0, 1, 1, 0, 1]), 2));
    q.setIndex([0, 1, 2, 0, 2, 3]);
    this.sheetGeo = q;
    this.sheet = new Mesh(q, raw(G.QUAD_FRAG, { uMap: null, uHas: false, uColor: new Vector3(), uSel: null, uUseSel: false, uTime: 0 }, G.WORLD_VERT, { side: DoubleSide }));
    this.sheet.frustumCulled = false;
    this.scene2 = new Scene(); this.scene2.add(this.sheet);
    this.cam2 = new OrthographicCamera(-1, 1, 1, -1, -1, 1);
    this.lineMat = new LineBasicMaterial({ color: 0x7d8699, transparent: true, opacity: 0.55, depthTest: false, toneMapped: false });
    this.wire = null;

    this.panes = { '3d': null, '2d': null };
    this.view2 = { cx: 0.5, cy: 0.5, zoom: 300, rot: 0 };
    this.view3 = { theta: 0.35, phi: 1.45, dist: 400, target: new Vector3() };
    this.colors = { body: '#ffffff', joint: '#ffffff' };
    this.flat = false; this.showWire = true; this.selected = 'Head'; this.background = 0x26282d;
    this.layers = []; this.active = null; this.parts = {}; this.pools = {};
    this.undoStack = []; this.redoStack = []; this.undoBytes = 0; this.dirtyPx = new Set(); this.listeners = {};
    this.hasSel = false; this.xf = this.adj = this.clip = null;
    this.bufVer = 0; this.idVer = -1; this.stroke = null; this.raf = 0;
    this.addLayerRaw('Layer 1');
  }

  on(ev, fn) { (this.listeners[ev] ||= []).push(fn); }
  emit(ev, x) { for (const f of this.listeners[ev] || []) f(x); }

  setModel(root) {
    const { scene } = this;
    this.model = root; scene.add(root); root.updateMatrixWorld(true);
    const box = new Box3().setFromObject(root);
    this.size = box.getSize(new Vector3()); this.center = box.getCenter(new Vector3());
    this.radius = Math.max(this.size.x, this.size.y, this.size.z);
    this.rig = buildRig(root); root.updateMatrixWorld(true);
    this.cam.near = this.radius / 300; this.cam.far = this.radius * 12;
    this.m.stamp.uniforms.uFar.value = this.cam.far; this.m.stamp.uniforms.uBias.value = this.radius * 0.0035;
    const byName = {};
    root.traverse((o) => { if (o.isMesh) byName[o.name] = o; });
    const S = new Matrix4().makeTranslation(2 * this.center.x, 0, 0).multiply(new Matrix4().makeScale(-1, 1, 1));
    ALL.forEach((name, i) => {
      const mesh = byName[name]; if (!mesh) return;
      const g = mesh.geometry;
      if (!g.index) g.setIndex([...Array(g.attributes.position.count).keys()]);
      if (!g.attributes.normal) g.computeVertexNormals();
      const rest = mesh.matrixWorld.clone();
      const pg = new BufferGeometry();
      for (const k of ['position', 'normal', 'uv']) pg.setAttribute(k, g.attributes[k]);
      const idx = new BufferAttribute(new Uint32Array(g.index.count), 1); idx.setUsage(DynamicDrawUsage); pg.setIndex(idx);
      const p = this.parts[name] = {
        name, id: i + 1, mesh, geo: g, paintGeo: pg, index: g.index.array, uv: g.attributes.uv, rest, restInv: rest.clone().invert(),
        tex: {}, comp: null, offsets: null, proj: {}, islands: null, stroke: null, preview: null, dirty: null,
        lit: decodeMap(new MeshStandardMaterial({ roughness: 0.75, metalness: 0 })),
        flat: decodeMap(new MeshBasicMaterial({ toneMapped: false })),
        idMat: raw(G.ID_FRAG, { uId: i + 1, uFar: this.cam.far }, G.WORLD_VERT, { depthTest: true, depthWrite: true }),
        albedo: raw(G.ALBEDO_FRAG, { uMap: null, uHas: false, uColor: new Vector3() }, G.WORLD_VERT, { depthTest: true, depthWrite: true }),
      };
      mesh.frustumCulled = false;
      p.stretch = stretchOf(p); p.sel = null; p.restCenter = new Box3().setFromObject(mesh).getCenter(new Vector3());
      p.mirrorPre = S.clone().multiply(rest);   // rest position reflected across the body's centre plane
    });
    for (const p of Object.values(this.parts)) p.twin = this.parts[twinOf(p.name)] || p;
    this.view3.target.copy(this.center); this.view3.dist = this.radius * 2;
    this.applyMaterials(); this.select('Head');
  }

  // ---------------------------------------------------------------- render targets
  target(w, h = w, { type = UnsignedByteType, mips = false, linear = false, depth = false } = {}) {
    const key = `${w}x${h}:${type}:${mips}:${linear}:${depth}`;
    const free = this.pools[key]?.pop(); if (free) return free;
    const t = new WebGLRenderTarget(w, h, { type, format: RGBAFormat, depthBuffer: depth, generateMipmaps: mips,
      minFilter: mips ? LinearMipmapLinearFilter : linear ? LinearFilter : NearestFilter, magFilter: mips || linear ? LinearFilter : NearestFilter });
    t.texture.colorSpace = NoColorSpace; t.poolKey = key;
    if (mips) t.texture.anisotropy = this.r.capabilities.getMaxAnisotropy();
    return t;
  }
  release(t) {
    if (!t) return;
    const list = (this.pools[t.poolKey] ||= []);
    if (list.length < (t.width >= 2048 ? 3 : 6)) list.push(t); else t.dispose();
  }
  /** Draw a fullscreen material into a target, optionally only inside rect {x,y,w,h}. */
  pass(mat, target, rect = null) {
    if (rect) { target.scissorTest = true; target.scissor.set(rect.x, rect.y, rect.w, rect.h); } else target.scissorTest = false;
    this.fsMesh.material = mat;
    this.r.setRenderTarget(target); this.r.render(this.fsScene, this.ortho); this.r.setRenderTarget(null);
    target.scissorTest = false;
  }
  clear(target, color = null) {
    this.m.fill.uniforms.uColor.value.set(color ? color.x : 0, color ? color.y : 0, color ? color.z : 0, color ? 1 : 0);
    this.pass(this.m.fill, target);
  }
  copy(src, dst, rect = null, ox = 0, oy = 0) {
    this.m.copy.uniforms.uSrc.value = src.texture; this.m.copy.uniforms.uOff.value.set(ox, oy); this.pass(this.m.copy, dst, rect);
  }

  // ---------------------------------------------------------------- parts / layers
  baseColor(name) { return isBodyPart(name) ? this.colors.body : this.colors.joint; }
  /** Ball-shaped parts stretch their texture 2:1 sideways, so they get twice the width: texels end up square on the surface. */
  isWide(p) { return p.stretch > 1.5 && (p.name === 'Head' || this.wideJoints) && this.res * 2 <= this.r.capabilities.maxTextureSize; }
  W(p) { return this.isWide(p) ? this.res * 2 : this.res; }
  tt(p, opts) { return this.target(this.W(p), this.res, opts); }
  layerTex(p, id) {
    if (!p.tex[id]) { p.tex[id] = this.tt(p); this.clear(p.tex[id], id.endsWith('~m') ? new Vector3(1, 1, 1) : null); }   // masks start white
    return p.tex[id];
  }
  hasPaint(p) { return Object.keys(p.tex).length > 0; }
  paintedParts() { return Object.values(this.parts).filter((p) => this.hasPaint(p)); }
  newLayer(name) { return { id: 'l' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6), name, visible: true, opacity: 1, blend: 0, locked: false, keepAlpha: false, clip: false, mask: false, editMask: false }; }
  addLayerRaw(name, at = this.layers.length) { const l = this.newLayer(name); this.layers.splice(at, 0, l); this.active = l.id; return l; }
  /** Texture key painted on: the layer, or its mask while the mask is being edited */
  get key() { const l = this.layer; return l?.mask && l.editMask ? l.id + '~m' : this.active; }
  get layer() { return this.layers.find((l) => l.id === this.active); }

  applyMaterials() {
    for (const p of Object.values(this.parts)) {
      const map = p.comp ? p.comp.texture : null, m = this.flat ? p.flat : p.lit;
      if ((m.map === null) !== (map === null)) m.needsUpdate = true;
      m.map = map; m.color.copy(map ? new Color(1, 1, 1) : new Color(this.baseColor(p.name)));
      p.mesh.material = m;
      const u = p.albedo.uniforms; u.uMap.value = map; u.uHas.value = !!map; u.uColor.value.copy(rgb(this.baseColor(p.name)));
    }
    const s = this.parts[this.selected], su = this.sheet.material.uniforms;
    if (s) {
      su.uMap.value = s.comp?.texture || null; su.uHas.value = !!s.comp; su.uColor.value.copy(rgb(this.baseColor(s.name)));
    }
    this.selUniforms();
    this.draw();
  }

  /** Flatten a part's layers into its composite (what the model shows). */
  composite(p, rect = null) {
    if (!this.hasPaint(p) && !p.preview) {
      if (p.comp) { this.release(p.comp); p.comp = null; this.applyMaterials(); }
      return;
    }
    const fresh = !p.comp;
    if (fresh) { p.comp = this.tt(p, { mips: true }); rect = null; }
    const out = this.flatten(p, rect);
    this.copy(out, p.comp, rect);
    if (fresh) this.applyMaterials();
  }
  flatten(p, rect = null, transparent = false) {
    let [a, b] = ((this.scratch ||= {})[this.W(p)] ||= [this.tt(p), this.tt(p)]);
    this.clear(a, transparent ? null : rgb(this.baseColor(p.name)));
    const u = this.m.blend.uniforms, live = (k) => (k === this.key && p.preview ? p.preview : p.tex[k]);
    let base = null;
    for (const l of this.layers) {
      const t = live(l.id); if (!l.clip) base = l;
      if (!t || !l.visible || l.opacity <= 0) continue;
      const clip = l.clip && base ? base : null, ct = clip && live(clip.id);
      if (clip && (!clip.visible || !ct)) continue;
      const m = l.mask ? live(l.id + '~m') : null, cm = clip?.mask ? live(clip.id + '~m') : null;
      u.uDst.value = a.texture; u.uSrc.value = t.texture; u.uOpacity.value = l.opacity * (clip ? clip.opacity : 1); u.uMode.value = l.blend;
      u.uUseMask.value = !!m; u.uMask.value = m?.texture || null; u.uUseClip.value = !!ct; u.uClip.value = ct?.texture || null; u.uUseClipMask.value = !!cm; u.uClipMask.value = cm?.texture || null;
      this.pass(this.m.blend, b, rect); [a, b] = [b, a];
    }
    return a;
  }
  refreshAll() { for (const p of Object.values(this.parts)) this.composite(p); this.applyMaterials(); }

  /** Texel -> nearest painted texel offsets, so strokes bleed past UV island borders. */
  offsets(p) {
    if (p.offsets) return p.offsets.texture;
    const n = this.res; let a = this.tt(p), b = this.tt(p);
    this.clear(a);
    this.paintMesh.geometry = p.geo; this.paintMesh.material = this.m.uvFill;
    this.m.uvFill.uniforms.uColor.value.set(1, 1, 1, 1);
    this.r.setRenderTarget(a); this.r.render(this.paintScene, this.ortho); this.r.setRenderTarget(null);
    const u = this.m.grow.uniforms, steps = Math.max(4, n / 128);
    for (let i = 0; i <= steps; i++) { u.uSrc.value = a.texture; u.uFirst.value = i === 0; this.pass(this.m.grow, b); [a, b] = [b, a]; }
    this.release(b); p.offsets = a;
    return a.texture;
  }

  // ---------------------------------------------------------------- views
  setPanes(p3, p2) { this.panes['3d'] = p3; this.panes['2d'] = p2; this.touchView(); }
  resize(w, h) {
    this.w = w; this.h = h;
    this.r.setPixelRatio(Math.min(2, Math.max(1.5, window.devicePixelRatio || 1))); this.r.setSize(w, h, false); this.touchView();
  }
  touchView() { this.bufVer++; this.draw(); }
  updateCam() {
    const v = this.view3, p = this.panes['3d']; if (!p) return;
    v.phi = Math.min(Math.PI - 0.02, Math.max(0.02, v.phi)); v.dist = Math.min(this.radius * 6, Math.max(this.radius * 0.06, v.dist));
    const s = Math.sin(v.phi);
    this.cam.position.set(v.target.x + v.dist * s * Math.sin(v.theta), v.target.y + v.dist * Math.cos(v.phi), v.target.z + v.dist * s * Math.cos(v.theta));
    this.cam.lookAt(v.target); this.cam.aspect = p.w / p.h; this.cam.updateProjectionMatrix(); this.cam.updateMatrixWorld(true);
  }
  updateCam2() {
    const p = this.panes['2d'], v = this.view2; if (!p) return;
    const hw = p.w / 2 / v.zoom, hh = p.h / 2 / v.zoom, c = this.cam2;
    c.left = -hw; c.right = hw; c.bottom = -hh; c.top = hh; c.position.set(v.cx, v.cy, 0); c.rotation.z = v.rot; c.updateProjectionMatrix(); c.updateMatrixWorld(true);
  }
  orbit(dx, dy) { this.view3.theta -= dx * 0.008; this.view3.phi -= dy * 0.008; this.touchView(); }
  pan(dx, dy) {
    this.updateCam();
    const k = 2 * this.view3.dist * Math.tan(this.cam.fov * Math.PI / 360) / this.panes['3d'].h;
    const x = new Vector3().setFromMatrixColumn(this.cam.matrixWorld, 0), y = new Vector3().setFromMatrixColumn(this.cam.matrixWorld, 1);
    this.view3.target.addScaledVector(x, -dx * k).addScaledVector(y, dy * k); this.touchView();
  }
  dolly(f) { this.view3.dist *= f; this.touchView(); }
  // The 2D sheet can be turned: these convert between pane pixels (y up) and UV.
  uv2(x, y) { const v = this.view2, p = this.panes['2d'], a = (x - p.w / 2) / v.zoom, b = (y - p.h / 2) / v.zoom, c = Math.cos(v.rot), s = Math.sin(v.rot); return { u: v.cx + c * a - s * b, v: v.cy + s * a + c * b }; }
  px2(u, w) { const v = this.view2, p = this.panes['2d'], a = u - v.cx, b = w - v.cy, c = Math.cos(v.rot), s = Math.sin(v.rot); return { x: p.w / 2 + (c * a + s * b) * v.zoom, y: p.h / 2 + (-s * a + c * b) * v.zoom }; }
  pan2(dx, dy) { const v = this.view2, p = this.panes['2d']; if (!p) return; const q = this.uv2(p.w / 2 - dx, p.h / 2 + dy); v.cx = q.u; v.cy = q.v; this.touchView(); }
  rotate2(a) { this.view2.rot = Math.atan2(Math.sin(this.view2.rot - a), Math.cos(this.view2.rot - a)); this.touchView(); }
  zoom2(f, x, y) {
    const v = this.view2, p = this.panes['2d']; if (!p) return;
    const a = this.uv2(x, y); v.zoom = Math.min(20000, Math.max(60, v.zoom * f));
    const b = this.uv2(x, y); v.cx += a.u - b.u; v.cy += a.v - b.v; this.touchView();
  }
  fit2() { const p = this.panes['2d']; if (p) { Object.assign(this.view2, { cx: 0.5, cy: 0.5, zoom: Math.min(p.w, p.h) * 0.9, rot: 0 }); this.touchView(); } }
  look(theta, phi = Math.PI / 2) { this.view3.theta = theta; this.view3.phi = phi; this.touchView(); }
  frameAll() { this.model.updateMatrixWorld(true); this.view3.target.copy(new Box3().setFromObject(this.model).getCenter(new Vector3())); const p = this.panes['3d']; this.view3.dist = this.radius * 2 * Math.max(1, p ? p.h / p.w : 1); this.touchView(); }
  focus(name = this.selected) {
    const b = new Box3().setFromObject(this.parts[name].mesh);
    this.view3.target.copy(b.getCenter(new Vector3())); this.view3.dist = b.getSize(new Vector3()).length() * 2.1; this.touchView();
  }
  select(name) {
    if (!this.parts[name]) return;
    this.selected = name;
    if (this.wire) { this.scene2.remove(this.wire); this.wire.geometry.dispose(); }
    const p = this.parts[name], seen = new Set(), pts = [];
    const key = (i) => Math.round(p.uv.getX(i) * 8192) + ',' + Math.round(p.uv.getY(i) * 8192);
    for (let t = 0; t < p.index.length; t += 3) for (let k = 0; k < 3; k++) {
      const a = p.index[t + k], b = p.index[t + (k + 1) % 3], ka = key(a), kb = key(b), id = ka < kb ? ka + '|' + kb : kb + '|' + ka;
      if (seen.has(id)) continue; seen.add(id);
      pts.push(p.uv.getX(a), p.uv.getY(a), 0, p.uv.getX(b), p.uv.getY(b), 0);
    }
    const g = new BufferGeometry(); g.setAttribute('position', new BufferAttribute(new Float32Array(pts), 3));
    this.wire = new LineSegments(g, this.lineMat); this.wire.frustumCulled = false; this.scene2.add(this.wire); this.wirePts = pts;
    this.applyMaterials(); this.emit('select', name);
  }
  setPose(id) { this.rig?.setPose(id, false); this.rig?.update(1); this.model.updateMatrixWorld(true); this.touchView(); }
  setVisible(name, on) { this.parts[name].mesh.visible = on; this.touchView(); }

  draw() { if (!this.raf) this.raf = requestAnimationFrame(() => { this.raf = 0; this.frame(); }); }
  frame() {
    if (!this.w || !this.model) return;
    this.flushStroke();
    const r = this.r;
    if (this.hasSel) { antTime.value = this.sheet.material.uniforms.uTime.value = (performance.now() / 700) % 1; clearTimeout(this.antTimer); this.antTimer = setTimeout(() => this.draw(), 110); }
    r.setRenderTarget(null); r.setScissorTest(true);
    for (const [k, p] of Object.entries(this.panes)) {
      if (!p || p.w < 2 || p.h < 2) continue;
      const y = this.h - p.y - p.h;
      r.setViewport(p.x, y, p.w, p.h); r.setScissor(p.x, y, p.w, p.h);
      r.setClearColor(k === '3d' ? this.background : 0x1b1c20, 1); r.clear();
      if (k === '3d') { this.updateCam(); r.render(this.scene, this.cam); }
      else {
        this.updateCam2(); this.wire.visible = this.showWire;
        const t = this.sheet.material.uniforms.uMap.value;
        if (t) t.magFilter = LinearFilter;
        r.render(this.scene2, this.cam2);
      }
    }
    r.setScissorTest(false); r.setViewport(0, 0, this.w, this.h);
  }

  /** Transparent picture of the 3D view, trimmed to the model. */
  screenshot() {
    const p = this.panes['3d'], r = this.r; if (!p) return null;
    this.flushStroke();
    const ants = Object.values(this.parts).flatMap((x) => [x.lit, x.flat]).map((m) => m.userData.sel.uUseSel), was = ants.map((u) => u.value);
    ants.forEach((u) => { u.value = false; });
    const max = Math.min(3200, r.capabilities.maxTextureSize);
    try {
      r.setRenderTarget(null); r.setScissorTest(false);
      r.setPixelRatio(Math.min(Math.max(2, 2400 / Math.max(p.w, p.h)), max / Math.max(p.w, p.h))); r.setSize(p.w, p.h, false);
      r.setViewport(0, 0, p.w, p.h); r.setClearColor(0, 0); r.clear(); this.updateCam(); r.render(this.scene, this.cam);
      return grabCanvas(r.domElement, true);
    } finally { ants.forEach((u, i) => { u.value = was[i]; }); this.resize(this.w, this.h); this.frame(); }
  }

  /** Screen-space part-id + depth buffer, read back for hit tests and occlusion. */
  idBuffer() {
    if (this.idVer === this.bufVer) return this.ids;
    const p = this.panes['3d']; if (!p) return null;
    const w = Math.max(1, Math.round(p.w)), h = Math.max(1, Math.round(p.h));
    if (!this.idT || this.idT.width !== w || this.idT.height !== h) { this.idT?.dispose(); this.idT = this.target(w, h, { depth: true }); this.idPx = new Uint8Array(w * h * 4); }
    this.updateCam();
    this.sceneTo(this.idT, 'idMat', 0);
    this.r.readRenderTargetPixels(this.idT, 0, 0, w, h, this.idPx);
    this.idVer = this.bufVer; for (const x of Object.values(this.parts)) x.proj = {};
    return this.ids = { w, h, px: this.idPx };
  }
  sceneTo(t, matKey, alpha) {
    const keep = {}; const env = this.scene.environment;
    for (const p of Object.values(this.parts)) { keep[p.name] = p.mesh.material; p.mesh.material = p[matKey]; }
    this.r.setRenderTarget(t); this.r.setClearColor(0, alpha); this.r.clear(); this.r.render(this.scene, this.cam); this.r.setRenderTarget(null);
    for (const p of Object.values(this.parts)) p.mesh.material = keep[p.name];
    this.scene.environment = env;
  }
  /** Part under a 3D-pane point (y up), or null. */
  hit(x, y) {
    const b = this.idBuffer(); if (!b) return null;
    const X = Math.floor(x), Y = Math.floor(y); if (X < 0 || Y < 0 || X >= b.w || Y >= b.h) return null;
    const id = b.px[(Y * b.w + X) * 4 + 3];
    return id ? this.parts[ALL[id - 1]] : null;
  }
  albedoBuffer(pane) {
    const p = this.panes[pane], w = Math.max(1, Math.round(p.w)), h = Math.max(1, Math.round(p.h));
    const t = this.target(w, h, { linear: true, depth: true });
    if (pane === '3d') { this.updateCam(); this.sceneTo(t, 'albedo', 0); } else {
      this.updateCam2(); const vis = this.wire.visible; this.wire.visible = false;
      this.r.setRenderTarget(t); this.r.setClearColor(0, 0); this.r.clear(); this.r.render(this.scene2, this.cam2); this.r.setRenderTarget(null);
      this.wire.visible = vis;
    }
    return t;
  }
  pick(pane, x, y) {
    const t = this.albedoBuffer(pane), px = new Uint8Array(4);
    this.r.readRenderTargetPixels(t, Math.floor(x), Math.floor(y), 1, 1, px); this.release(t);
    return px[3] ? '#' + [0, 1, 2].map((i) => px[i].toString(16).padStart(2, '0')).join('') : null;
  }

  // ---------------------------------------------------------------- strokes
  /** s: { tool, color, opacity, hardness, roundness, tip, blur, through, only, symmetry, stencil, cloneFrom, start } */
  beginStroke(pane, s) {
    const l = this.layer;
    if (this.xf || this.adj) { this.emit('notice', 'Finish the transform or adjustment first.'); return false; }
    if (!s.select && (!l || l.locked || !l.visible)) { this.emit('notice', !l ? 'Pick a layer first.' : l.locked ? 'This layer is locked.' : 'This layer is hidden.'); return false; }
    if (pane === '3d') this.idBuffer(); else this.updateCam2();
    this.stroke = { pane, s, queue: [], parts: new Set(), albedo: null, sym: pane === '3d' ? this.symElements(s.symmetry) : [] };
    if (s.tool === 'clone') this.stroke.albedo = this.albedoBuffer(pane);
    const u = this.m.stamp.uniforms, p = this.panes[pane], threeD = pane === '3d';
    u.uView.value.set(Math.round(p.w), Math.round(p.h)); u.uProject.value = threeD; u.uOcclude.value = threeD && !s.through;
    if (threeD) {
      u.uVP.value.multiplyMatrices(this.cam.projectionMatrix, this.cam.matrixWorldInverse); u.uCam.value.copy(this.cam.position);
      u.uDepth.value = this.idT.texture; u.uPx.value = 2 * Math.tan(this.cam.fov * Math.PI / 360) / p.h;
    } else u.uVP.value.multiplyMatrices(this.cam2.projectionMatrix, this.cam2.matrixWorldInverse);
    u.uColor.value.copy(rgb(s.color)); u.uHard.value = s.hardness; u.uRound.value = s.roundness; u.uUseTip.value = !!s.tip; u.uTip.value = s.tip || null;
    u.uSource.value = s.tool === 'clone' ? 1 : s.tool === 'smudge' ? 2 : 0;
    if (s.tool === 'clone') u.uCloneOff.value.set(s.cloneFrom.x - s.start.x, s.cloneFrom.y - s.start.y);
    const st = s.stencil && s.stencil.pane === pane ? s.stencil : null;
    u.uStencilMode.value = st ? (st.mode === 'color' ? 1 : 2) : 0;
    if (st) { u.uStencil.value = st.tex; u.uStencilPos.value.set(st.x, st.y, st.half, st.angle); u.uStencilAspect.value = st.aspect; }
    // One colour: keep edge coverage and build-up apart (see STAMP_FRAG)
    const mono = u.uSource.value === 0 && u.uStencilMode.value !== 1;
    this.stroke.mono = u.uMono.value = mono; this.m.stamp.blendEquation = mono ? MaxEquation : AddEquation;
    return true;
  }
  addStamps(list) { if (this.stroke) { this.stroke.queue.push(...list); this.draw(); } }
  flushStroke() {
    const k = this.stroke; if (!k || !k.queue.length) return;
    const step = k.s.tool === 'smudge' ? 1 : G.MAX_STAMPS;
    const list = k.queue; k.queue = [];
    for (let i = 0; i < list.length; i += step) {
      if (k.s.tool === 'smudge') {
        this.updateTouched(); this.release(k.albedo); k.albedo = this.albedoBuffer(k.pane);
      }
      this.m.stamp.uniforms.uAlbedo.value = k.albedo?.texture || null;
      this.drawBatch(list.slice(i, i + step));
    }
    this.updateTouched();
  }
  drawBatch(st) {
    const k = this.stroke, u = this.m.stamp.uniforms;
    let x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
    u.uCount.value = st.length;
    st.forEach((s, i) => {
      u.uS.value[i].set(s.x, s.y, s.r, s.angle); u.uD.value[i].set(s.dx || 0, s.dy || 0, s.flow, 0);
      const R = s.r * 1.42; x0 = Math.min(x0, s.x - R); x1 = Math.max(x1, s.x + R); y0 = Math.min(y0, s.y - R); y1 = Math.max(y1, s.y + R);
    });
    if (k.pane === '2d') {
      const p = this.parts[this.selected], n = this.res, w = this.W(p);
      const q = [[x0, y0], [x1, y0], [x0, y1], [x1, y1]].map(([X, Y]) => this.uv2(X, Y)), us = q.map((c) => c.u), vs = q.map((c) => c.v);
      const rect = clampRect(Math.min(...us) * w, Math.min(...vs) * n, Math.max(...us) * w, Math.max(...vs) * n, w, n); if (!rect) return;
      this.stampInto(p, this.sheetGeo, new Matrix4(), rect);
      // On the sheet, left/right and up/down symmetry flip across the middle of the texture.
      const sy = k.s.symmetry;
      if (sy) for (const [fx, fy] of [[sy.lr, false], [false, sy.ud], [sy.lr && sy.ud, sy.lr && sy.ud]]) {
        if (!fx && !fy) continue;
        const M = new Matrix4().makeTranslation(fx ? 1 : 0, fy ? 1 : 0, 0).multiply(new Matrix4().makeScale(fx ? -1 : 1, fy ? -1 : 1, 1));
        this.stampInto(p, this.sheetGeo, M, { x: fx ? w - rect.x - rect.w : rect.x, y: fy ? n - rect.y - rect.h : rect.y, w: rect.w, h: rect.h });
      }
      return;
    }
    const seen = k.s.seen || this.visibleIn(x0, y0, x1, y1, k.s.through);
    for (const p of Object.values(this.parts)) {
      if (!p.mesh.visible) continue;
      const only = k.s.only;
      if (seen.has(p.name) && (!only || only === p.name)) this.stampPart(p, null, x0, y0, x1, y1);
      for (const el of k.sym) { const src = el.twin ? p.twin : p; if (seen.has(src.name) && (!only || only === src.name)) this.stampPart(p, el, x0, y0, x1, y1); }
    }
  }
  visibleIn(x0, y0, x1, y1, through) {
    const out = new Set(), b = this.ids;
    if (through) { for (const n of Object.keys(this.parts)) if (this.parts[n].mesh.visible) out.add(n); return out; }
    const s = Math.max(1, Math.min(3, Math.floor((x1 - x0) / 12)));
    for (let y = Math.max(0, Math.floor(y0)); y <= Math.min(b.h - 1, y1); y += s) for (let x = Math.max(0, Math.floor(x0)); x <= Math.min(b.w - 1, x1); x += s) {
      const id = b.px[(y * b.w + x) * 4 + 3]; if (id) out.add(ALL[id - 1]);
    }
    return out;
  }
  /** Vertices projected to pane pixels, cached until the camera or pose changes. */
  projected(p, el) {
    const key = el ? el.key + (this.stroke.s.symmetry.axis || '') + this.stroke.s.symmetry.radial + this.stroke.s.symmetry.fb + this.stroke.s.symmetry.ud : 'n'; if (p.proj[key]) return p.proj[key];
    const M = el ? this.symMatrix(p, el) : p.mesh.matrixWorld, vp = new Matrix4().multiplyMatrices(this.m.stamp.uniforms.uVP.value, M).elements, pos = p.geo.attributes.position, n = pos.count;
    const xy = new Float32Array(n * 2), w = this.ids.w, h = this.ids.h;
    let x0 = 1e9, y0 = 1e9, x1 = -1e9, y1 = -1e9;
    for (let i = 0; i < n; i++) {
      const X = pos.getX(i), Y = pos.getY(i), Z = pos.getZ(i);
      const cw = vp[3] * X + vp[7] * Y + vp[11] * Z + vp[15];
      const sx = cw <= 0 ? NaN : ((vp[0] * X + vp[4] * Y + vp[8] * Z + vp[12]) / cw * 0.5 + 0.5) * w;
      const sy = cw <= 0 ? NaN : ((vp[1] * X + vp[5] * Y + vp[9] * Z + vp[13]) / cw * 0.5 + 0.5) * h;
      xy[i * 2] = sx; xy[i * 2 + 1] = sy;
      if (cw <= 0) { x0 = y0 = -1e9; x1 = y1 = 1e9; } else { x0 = Math.min(x0, sx); x1 = Math.max(x1, sx); y0 = Math.min(y0, sy); y1 = Math.max(y1, sy); }
    }
    return p.proj[key] = { xy, M: M.clone(), N: new Matrix3().getNormalMatrix(M), x0, y0, x1, y1 };
  }
  stampPart(p, el, x0, y0, x1, y1) {
    const j = this.projected(p, el);
    if (j.x1 < x0 || j.x0 > x1 || j.y1 < y0 || j.y0 > y1) return;
    const idx = p.index, xy = j.xy, out = p.paintGeo.index.array;
    let n = 0, u0 = 1e9, v0 = 1e9, u1 = -1e9, v1 = -1e9;
    for (let t = 0; t < idx.length; t += 3) {
      const a = idx[t], b = idx[t + 1], c = idx[t + 2];
      const ax = xy[a * 2], bx = xy[b * 2], cx = xy[c * 2], ay = xy[a * 2 + 1], by = xy[b * 2 + 1], cy = xy[c * 2 + 1];
      if (Math.max(ax, bx, cx) < x0 || Math.min(ax, bx, cx) > x1 || Math.max(ay, by, cy) < y0 || Math.min(ay, by, cy) > y1) continue;   // NaN (behind camera) never skips
      out[n++] = a; out[n++] = b; out[n++] = c;
      for (const i of [a, b, c]) { const U = p.uv.getX(i), V = p.uv.getY(i); if (U < u0) u0 = U; if (U > u1) u1 = U; if (V < v0) v0 = V; if (V > v1) v1 = V; }
    }
    if (!n) return;
    const g = p.paintGeo; g.setDrawRange(0, n); g.index.clearUpdateRanges(); g.index.addUpdateRange(0, n); g.index.needsUpdate = true;
    const s = this.res, w = this.W(p), rect = clampRect(u0 * w, v0 * s, u1 * w, v1 * s, w, s); if (!rect) return;
    this.stampInto(p, g, j.M, rect, j.N);
  }
  stampInto(p, geo, M, rect, N = null) {
    if (this.hasSel && !p.sel && !this.stroke.s.select) return;   // nothing selected on this part
    this.openPart(p);
    const u = this.m.stamp.uniforms; u.uModel.value.copy(M); if (N) u.uNormal.value.copy(N); else u.uNormal.value.identity();
    this.paintMesh.geometry = geo; this.paintMesh.material = this.m.stamp;
    this.r.setRenderTarget(p.stroke); this.r.render(this.paintScene, this.ortho); this.r.setRenderTarget(null);
    const pad = Math.max(4, this.res / 128) + 1;
    const r = clampRect(rect.x - pad, rect.y - pad, rect.x + rect.w + pad, rect.y + rect.h + pad, this.W(p), this.res);
    p.dirty = union(p.dirty, r); p.live = union(p.live, r);
    this.stroke.parts.add(p);
  }
  openPart(p) {
    if (p.stroke) return;
    if (this.stroke.s.select) { p.stroke = this.tt(p, { type: this.strokeType }); this.clear(p.stroke); p.dirty = p.live = null; return; }
    p.fresh = !p.tex[this.key];
    const l = this.layerTex(p, this.key);
    p.stroke = this.tt(p, { type: this.strokeType }); this.clear(p.stroke);
    p.preview = this.tt(p); this.copy(l, p.preview); p.dirty = p.live = null;
  }
  updateTouched() {
    const k = this.stroke; if (!k || k.s.select) return;
    for (const p of k.parts) {
      if (!p.live) continue;
      const u = this.m.apply.uniforms, s = k.s;
      u.uLayer.value = p.tex[this.key].texture; u.uStroke.value = p.stroke.texture;
      u.uUseSel.value = !!p.sel; u.uSel.value = p.sel?.texture || null; u.uMono.value = k.mono; u.uColor.value.copy(rgb(s.color));
      u.uDilate.value = k.pane === '3d'; u.uOffsets.value = this.offsets(p);
      u.uMode.value = { eraser: 1, blur: 2, dodge: 3, burn: 4, desaturate: 5, saturate: 6 }[s.tool] || 0;
      u.uOpacity.value = s.opacity; u.uBlur.value = s.blur || 1; u.uKeepAlpha.value = this.layer.keepAlpha;
      this.pass(this.m.apply, p.preview, p.live);
      this.composite(p, p.live); p.live = null;
    }
  }
  endStroke(label = 'Stroke') {
    this.flushStroke();
    const k = this.stroke; if (!k) return;
    this.stroke = null; this.release(k.albedo);
    if (k.s.select) {
      const fresh = {}; for (const p of k.parts) fresh[p.name] = p.stroke;
      this.selCombine(label, fresh, k.s.selOp | 0, k.pane === '3d');
      for (const p of k.parts) { this.release(p.stroke); p.stroke = p.dirty = p.live = null; }
      return;
    }
    const cmds = [], key = this.key;
    for (const p of k.parts) {
      const old = p.tex[key];
      cmds.push({ p, layer: key, rect: p.dirty, px: this.grab(old, p.dirty), fresh: p.fresh, tex: old });
      this.copy(p.preview, old, p.dirty);   // layer targets keep their identity: undo snapshots point at them
      this.release(p.preview); this.release(p.stroke);
      p.preview = p.stroke = p.dirty = p.live = null; this.dirtyPx.add(p.name + '|' + key);
    }
    if (cmds.length) this.pushPixels(label, cmds);
  }
  cancelStroke() {
    const k = this.stroke; if (!k) return;
    this.stroke = null; this.release(k.albedo);
    for (const p of k.parts) {
      this.release(p.stroke); this.release(p.preview); p.preview = p.stroke = p.dirty = p.live = null;
      if (k.s.select) continue;
      if (p.fresh) { this.release(p.tex[this.key]); delete p.tex[this.key]; }
      this.composite(p);
    }
    this.draw();
  }

  // ---------------------------------------------------------------- whole-part edits
  /** Replace a part's layer with the result of draw(target); undoable. */
  edit(label, jobs) {
    const cmds = [], id = this.key;
    for (const { p, draw, layer = id, free = false } of jobs) {
      if (this.hasSel && !free && !p.sel) continue;
      const fresh = !p.tex[layer], old = this.layerTex(p, layer), next = this.tt(p), full = { x: 0, y: 0, w: this.W(p), h: this.res };
      draw(next, old);
      if (this.hasSel && !free) { const t = this.tt(p), u = this.m.mix.uniforms; u.uOld.value = old.texture; u.uNew.value = next.texture; u.uSel.value = p.sel.texture; this.pass(this.m.mix, t); this.copy(t, next); this.release(t); }
      cmds.push({ p, layer, rect: full, px: this.grab(old, full), fresh, tex: old });
      this.copy(next, old); this.release(next); this.dirtyPx.add(p.name + '|' + layer); this.composite(p);
    }
    if (cmds.length) this.pushPixels(label, cmds);
    this.draw();
  }
  /** mask: optional target limiting the fill (similar colours) */
  fill(p, hex, opacity = 1, tri = -1, mask = null) {
    const c = rgb(hex), l = this.layer; if (!l || l.locked) return this.emit('notice', 'This layer is locked.');
    const stroke = this.tt(p, { type: this.strokeType });
    if (mask) { const u = this.m.mask.uniforms, solid = this.tt(p); this.clear(solid, c); u.uSrc.value = solid.texture; u.uMask.value = mask.texture; u.uHas.value = true; u.uInvert.value = false; this.pass(this.m.mask, stroke); this.release(solid); }
    else if (tri < 0) this.clear(stroke, c);
    else {
      this.clear(stroke);
      const isl = this.islands(p), want = isl[tri], out = p.paintGeo.index.array; let n = 0;
      for (let t = 0; t < isl.length; t++) if (isl[t] === want) for (let i = 0; i < 3; i++) out[n++] = p.index[t * 3 + i];
      const g = p.paintGeo; g.setDrawRange(0, n); g.index.clearUpdateRanges(); g.index.addUpdateRange(0, n); g.index.needsUpdate = true;
      this.m.uvFill.uniforms.uColor.value.set(c.x, c.y, c.z, 1); this.paintMesh.geometry = g; this.paintMesh.material = this.m.uvFill;
      this.r.setRenderTarget(stroke); this.r.render(this.paintScene, this.ortho); this.r.setRenderTarget(null);
    }
    this.edit('Fill', [{ p, draw: (next, old) => {
      const u = this.m.apply.uniforms;
      u.uLayer.value = old.texture; u.uStroke.value = stroke.texture; u.uOffsets.value = this.offsets(p); u.uDilate.value = tri >= 0;
      u.uUseSel.value = false; u.uMono.value = false; u.uMode.value = 0; u.uOpacity.value = opacity; u.uKeepAlpha.value = l.keepAlpha; this.pass(this.m.apply, next);
    } }]);
    this.release(stroke);
  }
  clearPart(p) { if (p.tex[this.key]) this.edit('Clear part', [{ p, draw: (n) => this.clear(n, this.key.endsWith('~m') ? new Vector3(1, 1, 1) : null) }]); }
  clearLayer() { this.edit('Clear layer', Object.values(this.parts).filter((p) => p.tex[this.key]).map((p) => ({ p, draw: (n) => this.clear(n, this.key.endsWith('~m') ? new Vector3(1, 1, 1) : null) }))); }
  /** items: [{ part, tex }] straight-alpha textures (v up) */
  placeImages(items, label = 'Import') {
    this.edit(label, items.map(({ part, tex }) => ({ p: this.parts[part], layer: this.active, free: true, draw: (n) => {
      this.m.scale.uniforms.uSrc.value = tex; this.m.scale.uniforms.uPremul.value = true; this.pass(this.m.scale, n);
    } })));
  }
  /** Connected triangle groups (UV islands), one id per triangle. */
  islands(p) {
    if (p.islands) return p.islands;
    const n = p.uv.count, parent = Int32Array.from({ length: n }, (_, i) => i), find = (a) => { while (parent[a] !== a) a = parent[a] = parent[parent[a]]; return a; };
    const at = new Map();
    for (let i = 0; i < n; i++) { const k = Math.round(p.uv.getX(i) * 4096) + ',' + Math.round(p.uv.getY(i) * 4096); if (at.has(k)) parent[find(i)] = find(at.get(k)); else at.set(k, i); }
    for (let t = 0; t < p.index.length; t += 3) { parent[find(p.index[t])] = find(p.index[t + 1]); parent[find(p.index[t + 2])] = find(p.index[t + 1]); }
    return p.islands = Int32Array.from({ length: p.index.length / 3 }, (_, t) => find(p.index[t * 3]));
  }
  /** Triangle under the pointer: { part, tri } */
  triAt(pane, x, y) {
    if (pane === '3d') {
      const p = this.hit(x, y); if (!p) return null;
      const ray = new Raycaster(), v = this.panes['3d'];
      ray.setFromCamera(new Vector2(x / v.w * 2 - 1, y / v.h * 2 - 1), this.cam);
      const h = ray.intersectObject(p.mesh, false)[0];
      return h ? { part: p, tri: h.faceIndex, uv: h.uv } : { part: p, tri: -1 };
    }
    const p = this.parts[this.selected], { u, v: w } = this.uv2(x, y);
    for (let t = 0; t < p.index.length; t += 3) {
      const [a, b, c] = [0, 1, 2].map((i) => [p.uv.getX(p.index[t + i]), p.uv.getY(p.index[t + i])]);
      const d = (q, r) => (q[0] - u) * (r[1] - w) - (q[1] - w) * (r[0] - u), d1 = d(a, b), d2 = d(b, c), d3 = d(c, a);
      if ((d1 >= 0 && d2 >= 0 && d3 >= 0) || (d1 <= 0 && d2 <= 0 && d3 <= 0)) return { part: p, tri: t / 3 };
    }
    return u >= 0 && w >= 0 && u <= 1 && w <= 1 ? { part: p, tri: -1 } : null;
  }

  // ---------------------------------------------------------------- undo
  grab(src, rect) { const t = new WebGLRenderTarget(rect.w, rect.h, { depthBuffer: false, minFilter: NearestFilter, magFilter: NearestFilter }); this.copy(src, t, null, rect.x, rect.y); return t; }
  swapPixels(cmds, undo) {
    for (const c of cmds) {
      const { p, layer, rect } = c, t = p.tex[layer] = c.tex, now = this.grab(t, rect);
      this.copy(c.px, t, rect, -rect.x, -rect.y); c.px.dispose(); c.px = now;
      if (undo && c.fresh) delete p.tex[layer];   // this stroke created the texture; later snapshots still point at the same object
      this.dirtyPx.add(p.name + '|' + layer); this.composite(p);
    }
    this.draw();
  }
  pushPixels(label, cmds) {
    this.push({ label, bytes: cmds.reduce((a, c) => a + c.rect.w * c.rect.h * 4, 0), undo: () => this.swapPixels(cmds, true), redo: () => this.swapPixels(cmds, false),
      drop: (undone) => cmds.forEach((c) => { c.px.dispose(); if (undone && c.fresh) c.tex.dispose(); }) });
  }
  push(cmd) {
    for (const c of this.redoStack) c.drop?.(true); this.redoStack = [];
    this.undoStack.push(cmd); this.undoBytes = this.undoStack.reduce((a, c) => a + (c.bytes || 0), 0);
    while (this.undoStack.length > 1 && (this.undoStack.length > UNDO_STEPS || this.undoBytes > UNDO_BYTES)) { const c = this.undoStack.shift(); this.undoBytes -= c.bytes || 0; c.drop?.(false); }
    this.emit('change');
  }
  undo() { if (this.stroke || this.xf || this.adj) return; const c = this.undoStack.pop(); if (!c) return; c.undo(); this.redoStack.push(c); this.emit('change'); }
  redo() { if (this.stroke || this.xf || this.adj) return; const c = this.redoStack.pop(); if (!c) return; c.redo(); this.undoStack.push(c); this.emit('change'); }
  resetHistory() { for (const c of this.undoStack) c.drop?.(false); for (const c of this.redoStack) c.drop?.(true); this.undoStack = []; this.redoStack = []; this.undoBytes = 0; }

  // ---------------------------------------------------------------- layer operations
  structural(label, fn) {
    const snap = () => ({ layers: this.layers.map((l) => ({ ...l })), active: this.active, tex: Object.fromEntries(Object.values(this.parts).map((p) => [p.name, { ...p.tex }])) });
    const put = (s) => {
      this.layers = s.layers.map((l) => ({ ...l })); this.active = s.active;
      for (const p of Object.values(this.parts)) p.tex = { ...s.tex[p.name] };
      this.allDirty(); this.refreshAll();
    };
    const before = snap(); fn(); const after = snap();
    const only = (a, b) => { const keep = new Set(Object.values(b.tex).flatMap((t) => Object.values(t))); return Object.values(a.tex).flatMap((t) => Object.values(t)).filter((t) => !keep.has(t)); };
    const gone = only(before, after), made = only(after, before);
    // Textures no longer referenced by the document are freed only when the command itself is forgotten.
    this.push({ label, bytes: gone.reduce((n, t) => n + t.width * t.height * 4, 0), undo: () => put(before), redo: () => put(after), drop: (undone) => (undone ? made : gone).forEach((t) => t.dispose()) });
    this.allDirty(); this.refreshAll();
  }
  allDirty() { for (const p of Object.values(this.parts)) for (const id of Object.keys(p.tex)) this.dirtyPx.add(p.name + '|' + id); }
  addLayer(name) { this.structural('Add layer', () => this.addLayerRaw(name || 'Layer ' + (this.layers.length + 1), this.layers.findIndex((l) => l.id === this.active) + 1)); }
  deleteLayer(id = this.active) {
    if (this.layers.length < 2) return;
    this.structural('Delete layer', () => {
      const i = this.layers.findIndex((l) => l.id === id);
      for (const p of Object.values(this.parts)) { delete p.tex[id]; delete p.tex[id + '~m']; }
      this.layers.splice(i, 1); this.active = this.layers[Math.max(0, i - 1)].id;
    });
  }
  duplicateLayer() {
    this.structural('Duplicate layer', () => {
      const i = this.layers.findIndex((l) => l.id === this.active), src = this.layers[i], l = { ...src, id: this.newLayer('').id, name: src.name + ' copy' };
      for (const p of Object.values(this.parts)) for (const x of ['', '~m']) if (p.tex[src.id + x]) { const t = this.tt(p); this.copy(p.tex[src.id + x], t); p.tex[l.id + x] = t; }
      this.layers.splice(i + 1, 0, l); this.active = l.id;
    });
  }
  mergeDown() {
    const i = this.layers.findIndex((l) => l.id === this.active); if (i < 1) return;
    this.structural('Merge down', () => {
      const top = this.layers[i], low = this.layers[i - 1], u = this.m.blend.uniforms;
      for (const p of Object.values(this.parts)) {
        if (!p.tex[top.id]) continue;
        const t = this.tt(p), empty = p.tex[low.id] ? null : this.tt(p); if (empty) this.clear(empty);
        u.uDst.value = (p.tex[low.id] || empty).texture; u.uSrc.value = p.tex[top.id].texture; u.uOpacity.value = top.visible ? top.opacity : 0; u.uMode.value = top.blend;
        const tm = top.mask && p.tex[top.id + '~m']; u.uUseMask.value = !!tm; u.uMask.value = tm?.texture || null;
        u.uUseClip.value = top.clip && !low.clip; u.uClip.value = u.uDst.value; u.uUseClipMask.value = false;
        this.pass(this.m.blend, t); this.release(empty); p.tex[low.id] = t; delete p.tex[top.id]; delete p.tex[top.id + '~m'];
      }
      this.layers.splice(i, 1); this.active = low.id;
    });
  }
  moveLayer(id, dir) {
    const i = this.layers.findIndex((l) => l.id === id), j = i + dir; if (j < 0 || j >= this.layers.length) return;
    this.structural('Reorder layers', () => { const [l] = this.layers.splice(i, 1); this.layers.splice(j, 0, l); });
  }
  /** Drop layer id at position index (0 = bottom) */
  dropLayer(id, index) { const i = this.layers.findIndex((l) => l.id === id); if (i < 0 || index === i) return; this.structural('Reorder layers', () => { const [l] = this.layers.splice(i, 1); this.layers.splice(index, 0, l); }); }
  setLayer(id, props, from = {}) { const l = this.layers.find((x) => x.id === id); Object.assign(l, from); this.structural('Layer settings', () => Object.assign(l, props)); }
  /** Live slider feedback without an undo step. */
  previewLayer(id, props) { Object.assign(this.layers.find((x) => x.id === id), props); for (const p of this.paintedParts()) this.composite(p); this.draw(); }

  // ---------------------------------------------------------------- pixels in / out
  readLayer(p, id) { const t = p.tex[id], px = new Uint8Array(t.width * t.height * 4); this.r.readRenderTargetPixels(t, 0, 0, t.width, t.height, px); return px; }
  writeLayer(p, id, px, w, h = w) {
    const tex = new DataTexture(px, w, h, RGBAFormat, UnsignedByteType); tex.minFilter = tex.magFilter = LinearFilter; tex.needsUpdate = true;
    p.tex[id] ||= this.tt(p);
    this.m.scale.uniforms.uSrc.value = tex; this.m.scale.uniforms.uPremul.value = false; this.pass(this.m.scale, p.tex[id]); tex.dispose();
  }
  /** Flattened opaque RGBA pixels of a part, bottom row first. */
  flat8(name, size, h = size) {
    const p = this.parts[name], px = new Uint8Array(size * h * 4), t = this.target(size, h, { linear: true });
    if (p.comp) { this.m.scale.uniforms.uSrc.value = p.comp.texture; this.m.scale.uniforms.uPremul.value = false; this.pass(this.m.scale, t); }
    else this.clear(t, rgb(this.baseColor(name)));
    this.r.readRenderTargetPixels(t, 0, 0, size, h, px); this.release(t);
    return px;
  }
  imageTexture(img) { const t = new Texture(img); t.colorSpace = NoColorSpace; t.flipY = true; t.premultiplyAlpha = false; t.minFilter = LinearMipmapLinearFilter; t.generateMipmaps = true; t.needsUpdate = true; return t; }
  dataTexture(d) { const t = new DataTexture(d.data, d.width, d.height, RGBAFormat, UnsignedByteType); t.flipY = d.flipY ?? true; t.minFilter = t.magFilter = LinearFilter; t.needsUpdate = true; return t; }

  setRes(n) {
    if (n === this.res) return;
    this.cancelStroke(); this.endTransform(false); this.endAdjust(false); this.resetHistory(); this.dropSel();
    this.res = n;
    for (const p of Object.values(this.parts)) for (const [id, t] of Object.entries(p.tex)) {   // one at a time: full paintings are big
      const px = this.readLayer(p, id), w = t.width, h = t.height; t.dispose(); delete p.tex[id];
      this.writeLayer(p, id, px, w, h); this.dirtyPx.add(p.name + '|' + id);
    }
    for (const p of Object.values(this.parts)) {
      p.comp?.dispose(); p.comp = null; p.offsets?.dispose(); p.offsets = null;
    }
    Object.values(this.scratch || {}).flat().forEach((t) => t.dispose()); this.scratch = null;
    for (const l of Object.values(this.pools)) l.forEach((t) => t.dispose()); this.pools = {};
    this.refreshAll(); this.emit('change');
  }
  dropSel() { for (const p of Object.values(this.parts)) { p.sel?.dispose(); p.sel = null; } this.hasSel = false; this.selUniforms(); this.emit('selection'); }
  reset() {
    this.cancelStroke(); this.endTransform(false); this.endAdjust(false); this.resetHistory(); this.dropSel();
    for (const p of Object.values(this.parts)) { for (const t of Object.values(p.tex)) t.dispose(); p.tex = {}; this.composite(p); }
    this.layers = []; this.addLayerRaw('Layer 1'); this.dirtyPx.clear(); this.refreshAll();
  }
}

Object.assign(Engine.prototype, ops);

/** How much wider than tall a texel is on the surface (area-weighted) */
function stretchOf(p) {
  const pos = p.geo.attributes.position, q = [0, 1, 2].map(() => new Vector3()); let su = 0, sv = 0;
  for (let t = 0; t < p.index.length; t += 3) {
    q.forEach((v, k) => v.fromBufferAttribute(pos, p.index[t + k]));
    const e1 = q[1].sub(q[0]), e2 = q[2].sub(q[0]), U = [0, 1, 2].map((k) => [p.uv.getX(p.index[t + k]), p.uv.getY(p.index[t + k])]);
    const a = U[1][0] - U[0][0], b = U[1][1] - U[0][1], c = U[2][0] - U[0][0], d = U[2][1] - U[0][1], det = a * d - c * b; if (Math.abs(det) < 1e-9) continue;
    const area = e1.clone().cross(e2).length();
    su += area * e1.clone().multiplyScalar(d).addScaledVector(e2, -b).length() / Math.abs(det); sv += area * e2.clone().multiplyScalar(a).addScaledVector(e1, -c).length() / Math.abs(det);
  }
  return sv ? su / sv : 1;
}
function clampRect(x0, y0, x1, y1, n, m = n) {
  const a = Math.max(0, Math.floor(x0)), b = Math.max(0, Math.floor(y0)), c = Math.min(n, Math.ceil(x1) + 1), d = Math.min(m, Math.ceil(y1) + 1);
  return c > a && d > b ? { x: a, y: b, w: c - a, h: d - b } : null;
}
function union(a, b) {
  if (!a) return b && { ...b }; if (!b) return a;
  const x = Math.min(a.x, b.x), y = Math.min(a.y, b.y);
  return { x, y, w: Math.max(a.x + a.w, b.x + b.w) - x, h: Math.max(a.y + a.h, b.y + b.h) - y };
}
