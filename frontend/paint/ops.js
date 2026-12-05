// Engine operations on top of strokes: selections, clipboard, transform, adjustments, merging, symmetry helpers.
import { WebGLRenderTarget, DataTexture, RGBAFormat, UnsignedByteType, LinearFilter, NearestFilter, Matrix3, Matrix4, Vector3, Vector4 } from 'three';

export const SYM_OFF = { lr: false, fb: false, ud: false, radial: 1, axis: 'y' };

export const ops = {
  // ---------------------------------------------------------------- symmetry
  /**
   * Every extra copy of a stroke, as { twin, local } where local is a rest-space transform about the part's own centre.
   * lr mirrors across the whole body (left arm <-> right arm); fb / ud / radial work around each part.
   */
  symElements(s) {
    if (!s) return [];
    const locals = [null];
    const mul = (make) => { for (const l of [...locals]) locals.push((m) => (l ? make().multiply(l(m)) : make())); };
    if (s.fb) mul(() => new Matrix4().makeScale(1, 1, -1));
    if (s.ud) mul(() => new Matrix4().makeScale(1, -1, 1));
    const n = Math.min(16, Math.max(1, s.radial | 0));
    if (n > 1) {
      const base = [...locals], ax = new Vector3(s.axis === 'x' ? 1 : 0, s.axis === 'y' ? 1 : 0, s.axis === 'z' ? 1 : 0);
      for (let i = 1; i < n; i++) for (const l of base) locals.push((m) => { const r = new Matrix4().makeRotationAxis(ax, i * 2 * Math.PI / n); return l ? r.multiply(l(m)) : r; });
    }
    const out = [];
    for (const twin of s.lr ? [false, true] : [false]) locals.forEach((l, i) => { if (twin || l) out.push({ key: (twin ? 't' : 'n') + i, twin, local: l }); });
    return out;
  },
  symMatrix(p, el) {
    const m = el.twin ? p.twin : p, c = m.restCenter;
    const pre = el.twin ? p.mirrorPre.clone() : p.rest.clone();
    if (el.local) pre.premultiply(new Matrix4().makeTranslation(c.x, c.y, c.z).multiply(el.local()).multiply(new Matrix4().makeTranslation(-c.x, -c.y, -c.z)));
    return m.mesh.matrixWorld.clone().multiply(m.restInv).multiply(pre);
  },
  /** World point under a 3D-pane pixel (from the depth buffer). */
  worldAt(x, y) {
    const b = this.idBuffer(), X = Math.floor(x), Y = Math.floor(y); if (!b || X < 0 || Y < 0 || X >= b.w || Y >= b.h) return null;
    const i = (Y * b.w + X) * 4; if (!b.px[i + 3]) return null;
    const z = (b.px[i] / 255 + b.px[i + 1] / 65025 + b.px[i + 2] / 16581375) * this.cam.far;   // view depth
    const t = Math.tan(this.cam.fov * Math.PI / 360);
    return new Vector3((x / b.w * 2 - 1) * t * this.cam.aspect * z, (y / b.h * 2 - 1) * t * z, -z).applyMatrix4(this.cam.matrixWorld);
  },
  /** Where the symmetric copies of a pointer position land on screen. */
  symPoints(x, y, sym) {
    const els = this.symElements(sym); if (!els.length) return [];
    const p = this.hit(x, y), w = p && this.worldAt(x, y); if (!w) return [];
    const b = this.ids, out = [];
    for (const el of els) {
      const t = el.twin ? p.twin : p;   // the copy on part t samples part p at symMatrix(t)
      const q = w.clone().applyMatrix4(this.symMatrix(t, el).invert()).applyMatrix4(t.mesh.matrixWorld).project(this.cam);
      if (q.z < 1) out.push({ x: (q.x + 1) / 2 * b.w, y: (q.y + 1) / 2 * b.h });
    }
    return out;
  },

  // ---------------------------------------------------------------- selections (one mask per part, alpha = amount)
  selSnap() { return { on: this.hasSel, map: Object.fromEntries(Object.values(this.parts).filter((p) => p.sel).map((p) => [p.name, p.sel])) }; },
  selPut(s) { this.hasSel = s.on; for (const p of Object.values(this.parts)) p.sel = s.map[p.name] || null; this.selUniforms(); this.emit('selection'); this.draw(); },
  selChange(label, fn) {
    const before = this.selSnap(), map = fn(before.map);
    const after = map ? { on: true, map } : { on: false, map: {} };
    const used = (a, b) => { const keep = new Set(Object.values(b.map)); return Object.values(a.map).filter((t) => !keep.has(t)); };
    const gone = used(before, after), made = used(after, before);
    this.push({ label, bytes: gone.reduce((n, t) => n + t.width * t.height * 4, 0), undo: () => this.selPut(before), redo: () => this.selPut(after), drop: (undone) => (undone ? made : gone).forEach((t) => t.dispose()) });
    this.selPut(after);
  },
  selUniforms() {
    for (const p of Object.values(this.parts)) for (const m of [p.lit, p.flat]) { m.userData.sel.uSel.value = p.sel?.texture || null; m.userData.sel.uUseSel.value = !!p.sel; }
    const s = this.parts[this.selected], u = this.sheet.material.uniforms; u.uSel.value = s?.sel?.texture || null; u.uUseSel.value = !!s?.sel;
  },
  /** op: 0 new, 1 add, 2 subtract, 3 intersect. add = { partName: stroke target or texture holder, dilate } */
  selCombine(label, fresh, op, dilate) {
    this.selChange(label, (old) => {
      const map = {};
      for (const p of Object.values(this.parts)) {
        const a = old[p.name], b = fresh[p.name];
        if (!b) { if (a && (op === 1 || op === 2)) map[p.name] = a; continue; }
        if (!a && (op === 2 || op === 3)) continue;
        map[p.name] = this.selPass({ op, a, b, dilate, p });
      }
      return Object.keys(map).length || op ? (Object.keys(map).length ? map : null) : null;
    });
  },
  selPass({ op, a = null, b = null, dilate = false, p = null, radius = 1 }) {
    const t = this.tt(p), u = this.m.sel.uniforms;
    u.uA.value = a?.texture || null; u.uB.value = b?.texture || null; u.uHasA.value = !!a; u.uHasB.value = !!b; u.uOp.value = op; u.uRadius.value = radius;
    u.uDilate.value = !!dilate; u.uOffsets.value = dilate ? this.offsets(p) : null;
    this.pass(this.m.sel, t); return t;
  },
  selectAll(names = Object.keys(this.parts).filter((n) => this.parts[n].mesh.visible)) {
    this.selChange('Select all', () => Object.fromEntries(names.map((n) => { const t = this.tt(this.parts[n]); this.clear(t, new Vector3(1, 1, 1)); return [n, t]; })));
  },
  deselect() { if (this.hasSel) this.selChange('Deselect', () => null); },
  invertSel() {
    if (!this.hasSel) return this.selectAll();
    this.selChange('Invert selection', (old) => Object.fromEntries(Object.values(this.parts).filter((p) => p.mesh.visible).map((p) => [p.name, this.selPass({ op: 4, a: old[p.name], p })])));
  },
  /** kind: 'feather' | 'grow' | 'shrink' */
  modifySel(kind, px) {
    if (!this.hasSel) return;
    this.selChange(kind[0].toUpperCase() + kind.slice(1) + ' selection', (old) => Object.fromEntries(Object.keys(old).map((n) => {
      let t = old[n]; const op = { feather: 5, grow: 6, shrink: 7 }[kind], steps = kind === 'feather' ? 2 : Math.ceil(px / 4);
      for (let i = 0, left = px; i < steps; i++, left -= 4) { const nt = this.selPass({ op, a: t, p: this.parts[n], radius: kind === 'feather' ? Math.max(.5, px / 4) : Math.min(4, left) }); if (t !== old[n]) this.release(t); t = nt; }
      return [n, t];
    })));
  },
  maskTarget(mask, p) {
    const w = this.W(p), n = this.res, px = new Uint8Array(w * n * 4); for (let i = 0; i < w * n; i++) if (mask[i]) px.fill(255, i * 4, i * 4 + 4);
    const tex = new DataTexture(px, w, n, RGBAFormat, UnsignedByteType); tex.minFilter = tex.magFilter = NearestFilter; tex.needsUpdate = true;
    const t = this.tt(p); this.m.copy.uniforms.uSrc.value = tex; this.m.copy.uniforms.uOff.value.set(0, 0); this.pass(this.m.copy, t); tex.dispose(); return t;
  },
  selectMask(p, mask, op, label = 'Select') { const t = this.maskTarget(mask, p); this.selCombine(label, { [p.name]: t }, op, false); this.release(t); },
  /** UV position under a pane point: { part, u, v } */
  uvAt(pane, x, y) {
    if (pane === '2d') {
      const { u, v: w } = this.uv2(x, y);
      return u >= 0 && w >= 0 && u < 1 && w < 1 ? { part: this.parts[this.selected], u, v: w } : null;
    }
    const h = this.triAt('3d', x, y); return h && h.uv ? { part: h.part, u: Math.min(.9999, Math.max(0, h.uv.x)), v: Math.min(.9999, Math.max(0, h.uv.y)) } : null;
  },
  /** Texels of similar colour (flattened image), tolerance 0..1 */
  similar(p, u, v, tol, contiguous) {
    const h = this.res, n = this.W(p), N = n * h, px = this.flat8(p.name, n, h), out = new Uint8Array(N), s = Math.floor(v * h) * n + Math.floor(u * n), T = tol * 255;
    const r = px[s * 4], g = px[s * 4 + 1], b = px[s * 4 + 2], like = (i) => Math.max(Math.abs(px[i * 4] - r), Math.abs(px[i * 4 + 1] - g), Math.abs(px[i * 4 + 2] - b)) <= T;
    if (!contiguous) { for (let i = 0; i < N; i++) if (like(i)) out[i] = 1; return out; }
    const stack = new Int32Array(N); let top = 0; stack[top++] = s; out[s] = 1;
    while (top) {
      const i = stack[--top], x = i % n;
      for (const j of [x > 0 ? i - 1 : -1, x < n - 1 ? i + 1 : -1, i - n, i + n]) if (j >= 0 && j < N && !out[j] && like(j)) { out[j] = 1; stack[top++] = j; }
    }
    return out;
  },
  islandMask(p, tri) {
    const isl = this.islands(p), want = isl[tri], out = p.paintGeo.index.array; let k = 0;
    for (let t = 0; t < isl.length; t++) if (isl[t] === want) for (let i = 0; i < 3; i++) out[k++] = p.index[t * 3 + i];
    const g = p.paintGeo, t = this.tt(p); this.clear(t);
    g.setDrawRange(0, k); g.index.clearUpdateRanges(); g.index.addUpdateRange(0, k); g.index.needsUpdate = true;
    this.m.uvFill.uniforms.uColor.value.set(1, 1, 1, 1); this.paintMesh.geometry = g; this.paintMesh.material = this.m.uvFill;
    this.r.setRenderTarget(t); this.r.render(this.paintScene, this.ortho); this.r.setRenderTarget(null); return t;
  },
  selectIsland(p, tri, op) { const t = this.islandMask(p, tri); this.selCombine('Select island', { [p.name]: t }, op, true); this.release(t); },
  selectPart(p, op) { const t = this.tt(p); this.clear(t, new Vector3(1, 1, 1)); this.selCombine('Select part', { [p.name]: t }, op, false); this.release(t); },

  /** Project a pane-sized canvas through the camera. s as in beginStroke; label for undo. */
  projectCanvas(pane, canvas, s, label) {
    const p = this.panes[pane], tex = this.imageTexture(canvas);
    const st = { tex, pane, x: p.w / 2, y: p.h / 2, half: p.w / 2, aspect: p.h / p.w, angle: 0, mode: s.canvasMode || 'mask' };
    let seen = null;
    if (pane === '3d' && !s.through) {   // only parts that are really under the drawn pixels
      const b = this.idBuffer(), c = document.createElement('canvas'); c.width = b.w; c.height = b.h;
      const x = c.getContext('2d', { willReadFrequently: true }); x.drawImage(canvas, 0, 0, b.w, b.h);
      const d = x.getImageData(0, 0, b.w, b.h).data, names = Object.keys(this.parts).reduce((m, n) => { m[this.parts[n].id] = n; return m; }, {}); seen = new Set();
      for (let y = 0; y < b.h; y++) for (let X = 0; X < b.w; X++) if (d[((b.h - 1 - y) * b.w + X) * 4 + 3] > 4) { const id = b.px[(y * b.w + X) * 4 + 3]; if (id) seen.add(names[id]); }
    }
    const done = this.beginStroke(pane, { seen, opacity: 1, hardness: .95, roundness: 1, tip: null, ...s, stencil: st });
    if (done) { this.addStamps([{ x: p.w / 2, y: p.h / 2, r: (p.w + p.h) * 2, angle: 0, flow: 1 }]); this.endStroke(label); }
    tex.dispose(); return done;
  },

  // ---------------------------------------------------------------- clipboard
  /** Copies of the active layer's pixels inside the selection */
  lift(p, key = this.key) {
    const t = this.tt(p), u = this.m.mask.uniforms;
    u.uSrc.value = p.tex[key].texture; u.uMask.value = p.sel?.texture || null; u.uHas.value = !!p.sel; u.uInvert.value = false; this.pass(this.m.mask, t); return t;
  },
  copySel() {
    const list = Object.values(this.parts).filter((p) => p.tex[this.active] && (!this.hasSel || p.sel));
    if (!list.length) { this.emit('notice', 'Nothing to copy on this layer.'); return false; }
    for (const t of Object.values(this.clip || {})) t.dispose();
    this.clip = {}; for (const p of list) this.clip[p.name] = this.lift(p, this.active);
    return true;
  },
  cutSel() { if (this.copySel()) this.clearSel('Cut'); },
  clearSel(label = 'Clear') {
    const l = this.layer; if (!l || l.locked) return this.emit('notice', 'This layer is locked.');
    this.edit(label, Object.values(this.parts).filter((p) => p.tex[this.key] && (!this.hasSel || p.sel)).map((p) => ({ p, draw: (n) => this.clear(n, this.layer.editMask ? new Vector3(1, 1, 1) : null) })));
  },
  paste() {
    if (!this.clip) return;
    this.structural('Paste', () => {
      const l = this.addLayerRaw('Pasted', this.layers.findIndex((x) => x.id === this.active) + 1);
      for (const [n, t] of Object.entries(this.clip)) { const c = this.tt(this.parts[n]); this.m.scale.uniforms.uSrc.value = t.texture; this.m.scale.uniforms.uPremul.value = false; this.pass(this.m.scale, c); this.parts[n].tex[l.id] = c; }
    });
  },

  // ---------------------------------------------------------------- free transform (one part, on its sheet)
  beginTransform() {
    const p = this.parts[this.selected], l = this.layer; if (this.xf || this.adj) return false;
    if (!l || l.locked) { this.emit('notice', 'This layer is locked.'); return false; }
    if (!p.tex[this.active] || (this.hasSel && !p.sel)) { this.emit('notice', 'Nothing to transform on this part and layer.'); return false; }
    l.editMask = false;
    const n = this.res, w = this.W(p), float = this.lift(p), px = new Uint8Array(w * n * 4); this.r.readRenderTargetPixels(float, 0, 0, w, n, px);
    let x0 = w, y0 = n, x1 = -1, y1 = -1;
    for (let y = 0; y < n; y++) for (let x = 0; x < w; x++) if (px[(y * w + x) * 4 + 3] > 3) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; }
    if (x1 < 0) { this.release(float); this.emit('notice', 'Nothing to transform here.'); return false; }
    const linear = this.tt(p, { linear: true }); this.copy(float, linear); this.release(float);
    const base = this.tt(p), u = this.m.mask.uniforms;
    u.uSrc.value = p.tex[this.active].texture; u.uMask.value = p.sel?.texture || null; u.uHas.value = !!p.sel; u.uInvert.value = true;
    if (p.sel) this.pass(this.m.mask, base); else this.clear(base);
    p.preview = this.tt(p);
    this.xf = { p, float: linear, base, box: [x0 / w, y0 / n, (x1 + 1) / w, (y1 + 1) / n], cx: (x0 + x1 + 1) / 2 / w, cy: (y0 + y1 + 1) / 2 / n, tx: 0, ty: 0, sx: 1, sy: 1, rot: 0 };
    this.updateTransform(); return true;
  },
  /** Forward matrix: uv -> uv */
  xfMatrix() {
    const x = this.xf, c = Math.cos(x.rot), s = Math.sin(x.rot);
    const a = c * x.sx, b = -s * x.sy, d = s * x.sx, e = c * x.sy;
    return new Matrix3().set(a, b, x.cx + x.tx - a * x.cx - b * x.cy, d, e, x.cy + x.ty - d * x.cx - e * x.cy, 0, 0, 1);
  },
  updateTransform(props = {}) {
    const x = this.xf; Object.assign(x, props);
    const u = this.m.xf.uniforms; u.uBase.value = x.base.texture; u.uFloat.value = x.float.texture; u.uInv.value.copy(this.xfMatrix()).invert();
    this.pass(this.m.xf, x.p.preview); this.composite(x.p); this.draw();
  },
  endTransform(apply) {
    const x = this.xf; if (!x) return; this.xf = null;
    const { p } = x, next = p.preview; p.preview = null;
    if (apply) { const sel = p.sel, had = this.hasSel; this.hasSel = false; p.sel = null; this.edit('Transform', [{ p, draw: (n) => this.copy(next, n) }]); p.sel = sel; this.hasSel = had; }
    this.release(next); this.release(x.float); this.release(x.base); this.composite(p); this.draw();
  },

  // ---------------------------------------------------------------- adjustments with live preview
  beginAdjust(onlyPart) {
    const l = this.layer; if (this.adj || this.xf) return false;
    if (!l || l.locked) { this.emit('notice', 'This layer is locked.'); return false; }
    l.editMask = false;
    const list = Object.values(this.parts).filter((p) => p.tex[this.active] && (!this.hasSel || p.sel) && (!onlyPart || p.name === this.selected));
    if (!list.length) { this.emit('notice', 'Nothing on this layer to adjust.'); return false; }
    for (const p of list) p.preview = this.tt(p);
    this.adj = { list, mode: 0, v: [0, 0, 0, 0] }; return true;
  },
  drawAdjust(src, out, mode, v, p) {
    const u = this.m.adj.uniforms; u.uSrc.value = src.texture; u.uMode.value = mode; u.uV.value.set(...v); u.uSel.value = p.sel?.texture || null; u.uUseSel.value = !!p.sel; this.pass(this.m.adj, out);
  },
  updateAdjust(mode, v) {
    const a = this.adj; if (!a) return; a.mode = mode; a.v = v;
    for (const p of a.list) { this.drawAdjust(p.tex[this.active], p.preview, mode, v, p); this.composite(p); }
    this.draw();
  },
  endAdjust(apply, label = 'Adjust') {
    const a = this.adj; if (!a) return; this.adj = null;
    const keep = a.list.map((p) => { const t = p.preview; p.preview = null; return [p, t]; });
    if (apply) { const had = this.hasSel; this.hasSel = false; const sels = keep.map(([p]) => { const s = p.sel; p.sel = null; return s; }); this.edit(label, keep.map(([p, t]) => ({ p, draw: (n) => this.copy(t, n) }))); keep.forEach(([p], i) => { p.sel = sels[i]; }); this.hasSel = had; }
    for (const [p, t] of keep) { this.release(t); this.composite(p); }
    this.draw();
  },

  // ---------------------------------------------------------------- merging / masks
  /** Merge visible layers (or all, dropping hidden ones) into one. */
  mergeAll(flatten) {
    const vis = this.layers.filter((l) => l.visible); if (vis.length < 1 || (this.layers.length < 2)) return;
    this.structural(flatten ? 'Flatten image' : 'Merge visible', () => {
      const l = { ...this.newLayer(flatten ? 'Flattened' : 'Merged') }, ids = new Set(vis.map((x) => x.id));
      for (const p of Object.values(this.parts)) {
        if (!vis.some((x) => p.tex[x.id])) continue;
        const t = this.tt(p); this.copy(this.flatten(p, null, true), t);
        for (const x of flatten ? this.layers : vis) { delete p.tex[x.id]; delete p.tex[x.id + '~m']; }
        p.tex[l.id] = t;
      }
      if (flatten) this.layers = [l];
      else { const at = this.layers.findIndex((x) => ids.has(x.id)); this.layers = this.layers.filter((x) => !ids.has(x.id)); this.layers.splice(Math.min(at, this.layers.length), 0, l); }
      this.active = l.id;
    });
  },
  stampVisible() {
    this.structural('Stamp visible', () => {
      const made = {}; for (const p of Object.values(this.parts)) if (this.hasPaint(p)) { const t = this.tt(p); this.copy(this.flatten(p, null, true), t); made[p.name] = t; }
      const l = this.addLayerRaw('Stamp', this.layers.length); for (const [n, t] of Object.entries(made)) this.parts[n].tex[l.id] = t;
    });
  },
  /** from: 'white' (show all) or 'selection' */
  addMask(from = this.hasSel ? 'selection' : 'white') {
    const id = this.active; if (this.layer.mask) return;
    this.structural('Add layer mask', () => {
      const l = this.layer; l.mask = true; l.editMask = true;
      if (from === 'selection') for (const p of Object.values(this.parts)) {
        if (!p.tex[id] && !p.sel) continue;
        const t = this.tt(p); p.sel ? this.copy(p.sel, t) : this.clear(t, new Vector3(0, 0, 0)); p.tex[id + '~m'] = t;
      }
    });
  },
  removeMask(apply) {
    const id = this.active, l = this.layer; if (!l.mask) return;
    this.structural(apply ? 'Apply mask' : 'Delete mask', () => {
      const x = this.layer; x.mask = false; x.editMask = false;
      for (const p of Object.values(this.parts)) {
        const m = p.tex[id + '~m']; if (!m) continue;
        if (apply && p.tex[id]) { const t = this.tt(p), u = this.m.mask.uniforms; u.uSrc.value = p.tex[id].texture; u.uMask.value = m.texture; u.uHas.value = true; u.uInvert.value = false; u.uLum.value = true; this.pass(this.m.mask, t); u.uLum.value = false; p.tex[id] = t; }
        delete p.tex[id + '~m'];
      }
    });
  },
  /** Small RGBA preview of a layer on the selected part, bottom row first. */
  thumb(key, size = 32) {
    const p = this.parts[this.selected]; if (!p?.tex[key]) return null;
    const t = this.target(size, size, { linear: true }), px = new Uint8Array(size * size * 4);
    this.m.scale.uniforms.uSrc.value = p.tex[key].texture; this.m.scale.uniforms.uPremul.value = false; this.pass(this.m.scale, t);
    this.r.readRenderTargetPixels(t, 0, 0, size, size, px); this.release(t); return px;
  },
};
