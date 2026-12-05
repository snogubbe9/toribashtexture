// Paint Studio: draw straight onto the tori in 3D, or on a part's flat sheet in 2D.
import { CanvasTexture, LinearFilter, LinearMipmapLinearFilter, NoColorSpace } from 'three';
import { TGALoader } from 'three/examples/jsm/loaders/TGALoader.js';
import { createEngine } from './paint/engine.js';
import { BLEND_MODES, BLEND_GROUPS } from './paint/shaders.js';
import { zip, tga, png, toCanvas, download, deflate, inflate, packProject, unpackProject, idb } from './paint/io.js';
import { saveShot, copyShot } from './shot.js';
import { BODY, JOINTS, ALL, label, detectPart } from './parts.js';
import { POSES } from './poses.js';

const root = document.querySelector('[data-paint]');
const $ = (s, el = root) => el.querySelector(s), $$ = (s, el = root) => [...el.querySelectorAll(s)];
const esc = (t) => String(t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
const HEX = /^#[0-9a-f]{6}$/i, RES = [512, 1024, 2048, 4096];

/** Export names that the site's uploader detects again (same table as the game's file names). */
const GAME = Object.fromEntries(ALL.map((p) => {
  let n = p.replace(/^BP_/, '').toLowerCase();
  if (p.startsWith('BP_')) n = n.replace(/pec$/, 'pecs');
  if (p === 'Chest') n = 'chest_joint';
  return [p, n];
}));

// ---------------------------------------------------------------- brush tips (white = paint)
function tipCanvas(draw, n = 128) { const c = document.createElement('canvas'); c.width = c.height = n; const x = c.getContext('2d'); x.fillStyle = '#000'; x.fillRect(0, 0, n, n); draw(x, n); return c; }
function rng(seed) { return () => ((seed = (seed * 16807) % 2147483647) - 1) / 2147483646; }
const TIPS = [
  { id: 'round', name: 'Round', make: null },
  { id: 'square', name: 'Square', make: (x, n) => { x.fillStyle = '#fff'; x.fillRect(n * .06, n * .06, n * .88, n * .88); } },
  { id: 'chalk', name: 'Chalk', make: (x, n) => { const r = rng(11); for (let i = 0; i < 2600; i++) { const a = r() * 6.283, d = Math.sqrt(r()) * n * .46; x.fillStyle = `rgba(255,255,255,${.2 + r() * .7})`; x.fillRect(n / 2 + Math.cos(a) * d, n / 2 + Math.sin(a) * d, 1 + r() * 2, 1 + r() * 2); } } },
  { id: 'spray', name: 'Splatter', make: (x, n) => { const r = rng(5); x.fillStyle = '#fff'; for (let i = 0; i < 150; i++) { const a = r() * 6.283, d = r() * r() * n * .46; x.beginPath(); x.arc(n / 2 + Math.cos(a) * d, n / 2 + Math.sin(a) * d, .6 + r() * r() * 6, 0, 7); x.fill(); } } },
  { id: 'bristle', name: 'Bristle', make: (x, n) => { const r = rng(23); for (let i = 0; i < 70; i++) { const y = n * (.1 + r() * .8), h = Math.abs(y / n - .5) * 2; x.fillStyle = `rgba(255,255,255,${.3 + r() * .7})`; x.fillRect(n * (.5 - .4 * (1 - h * h)), y, n * .8 * (1 - h * h), .8 + r() * 1.6); } } },
  { id: 'scratch', name: 'Scratches', make: (x, n) => { const r = rng(42); for (let i = 0; i < 22; i++) { x.strokeStyle = `rgba(255,255,255,${.3 + r() * .7})`; x.lineWidth = .6 + r() * 1.8; const X = n * (.12 + r() * .76), Y = n * (.12 + r() * .76), l = n * (.1 + r() * .22); x.beginPath(); x.moveTo(X - l / 2, Y - l * .18); x.lineTo(X + l / 2, Y + l * .18); x.stroke(); } } },
  { id: 'cloud', name: 'Cloud', make: (x, n) => { const r = rng(77); for (let i = 0; i < 46; i++) { const a = r() * 6.283, d = r() * n * .3, s = n * (.06 + r() * .13), X = n / 2 + Math.cos(a) * d, Y = n / 2 + Math.sin(a) * d, g = x.createRadialGradient(X, Y, 0, X, Y, s); g.addColorStop(0, 'rgba(255,255,255,.4)'); g.addColorStop(1, 'rgba(255,255,255,0)'); x.fillStyle = g; x.fillRect(X - s, Y - s, s * 2, s * 2); } } },
];
const tipTex = {};
function tipTexture(canvas) { const t = new CanvasTexture(canvas); t.colorSpace = NoColorSpace; t.minFilter = LinearMipmapLinearFilter; t.magFilter = LinearFilter; return t; }
const PRESETS = [
  ['Soft', { tip: 'round', size: 46, hardness: 0, flow: .45, spacing: .12, roundness: 1, scatter: 0, rotate: 'fixed' }],
  ['Hard', { tip: 'round', size: 24, hardness: .95, flow: 1, spacing: .08, roundness: 1, scatter: 0, rotate: 'fixed' }],
  ['Ink', { tip: 'round', size: 8, hardness: .9, flow: 1, spacing: .06, roundness: 1, scatter: 0, rotate: 'fixed', pSize: true }],
  ['Airbrush', { tip: 'round', size: 90, hardness: 0, flow: .08, spacing: .08, roundness: 1, scatter: 0, rotate: 'fixed' }],
  ['Chalk', { tip: 'chalk', size: 34, flow: .7, spacing: .18, roundness: 1, scatter: .05, rotate: 'random' }],
  ['Bristle', { tip: 'bristle', size: 36, flow: .6, spacing: .06, roundness: 1, scatter: 0, rotate: 'follow' }],
  ['Splatter', { tip: 'spray', size: 60, flow: 1, spacing: .6, roundness: 1, scatter: .3, rotate: 'random' }],
  ['Damage', { tip: 'scratch', size: 60, flow: .9, spacing: .7, roundness: 1, scatter: .4, rotate: 'random' }],
];

const DEFAULTS = {
  tool: 'brush', color: '#d71e28', color2: '#111111', recent: [], size: 30, opacity: 1, flow: .8, hardness: .6, spacing: .1, roundness: 1, angle: 0, scatter: 0,
  rotate: 'fixed', tip: 'round', blur: 1, steady: .15, pSize: true, pFlow: false, pCurve: 1, stab: 'smooth', rope: 24, catchUp: true, symmetry: false, symFb: false, symUd: false, symRadial: 1, symAxis: 'y', selMode: 'lasso', selOp: '0', selPx: 4, tol: .12, contiguous: true,
  line: false, chain: false, resPick: 0, shape: 'rect', shapeFill: true, gradient: 'linear', gradTo: 'transparent', allParts: false, through: false, lockPart: false, view: 'split', split: .62, flat: false, wire: true, fillMode: 'part',
};
let S = { ...DEFAULTS };
try { const saved = JSON.parse(localStorage.getItem('tt-paint-ui') || '{}'); for (const k of Object.keys(DEFAULTS)) if (typeof saved[k] === typeof DEFAULTS[k]) S[k] = saved[k]; } catch {}
if (!HEX.test(S.color)) S.color = DEFAULTS.color; if (!HEX.test(S.color2)) S.color2 = DEFAULTS.color2;
S.recent = (Array.isArray(S.recent) ? S.recent : []).filter((c) => HEX.test(c));
if (!TIPS.some((t) => t.id === S.tip)) S.tip = 'round';
const remember = () => { try { localStorage.setItem('tt-paint-ui', JSON.stringify(viewKeep ? { ...S, view: viewKeep } : S)); } catch {} };
let viewKeep = null;

if (root) start().catch((err) => { console.error(err); $('[data-status]').textContent = 'Paint Studio could not start. It needs WebGL 2 — try an up-to-date browser with hardware acceleration on.'; });

async function start() {
  const stage = $('[data-stage]'), canvas = $('canvas', stage), cursor = $('[data-cursor]'), status = $('[data-status]'), stencilImg = $('[data-stencil]');
  const small = matchMedia('(max-width: 900px)').matches;
  const wanted = S.view; if (small && S.view === 'split') S.view = '3d';
  const RES0 = RES.includes(S.resPick) ? S.resPick : small || (navigator.deviceMemory || 8) < 4 ? 1024 : 2048;
  const E = await createEngine(canvas, { res: RES0, wideJoints: !small && (navigator.deviceMemory || 8) >= 8 });
  canvas.addEventListener('webglcontextlost', (e) => { e.preventDefault(); $('[data-status]').hidden = false; $('[data-status]').textContent = 'The graphics card ran out of memory. Reload the page — your last autosave is kept. If it happens again, pick a lower resolution under Parts.'; });
  if (E.maxRes < 4096) $('[data-res] option[value="4096"]').remove();
  if (location.hostname === 'localhost') window.__paint = E;   // handy while developing
  let saveTimer = 0, savedOnce = false, stencil = null, stencilMove = false, cloneSrc = null, held = new Set(), penSeen = false, hover = null, hoverPos = null, lastPoint = null, customTip = null, drag = null;

  const keepView = () => { if (small && wanted === 'split' && S.view === '3d') { S.view = 'split'; remember(); S.view = '3d'; } };
  addEventListener('pagehide', keepView);
  const toast = (m) => { const t = $('[data-toast]'); t.textContent = m; t.classList.add('show'); clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('show'), 2400); };
  E.on('notice', toast);

  // ---------------------------------------------------------------- layout
  const layout = () => {
    const w = stage.clientWidth, h = stage.clientHeight; if (!w || !h) return;
    const stacked = w < 620, bar = 6; let a = null, b = null;
    if (S.view === '3d') a = { x: 0, y: 0, w, h };
    else if (S.view === '2d') b = { x: 0, y: 0, w, h };
    else if (stacked) { const k = Math.round(h * S.split); a = { x: 0, y: 0, w, h: k }; b = { x: 0, y: k + bar, w, h: h - k - bar }; }
    else { const k = Math.round(w * S.split); a = { x: 0, y: 0, w: k, h }; b = { x: k + bar, y: 0, w: w - k - bar, h }; }
    const had2 = E.panes['2d'];
    E.resize(w, h); E.setPanes(a, b);
    if (b && (!had2 || Math.abs(had2.w - b.w) > 80 || Math.abs(had2.h - b.h) > 80)) E.fit2();
    const s = $('[data-splitter]'); s.hidden = !(a && b); s.classList.toggle('stacked', stacked);
    if (a && b) Object.assign(s.style, stacked ? { left: 0, top: a.h + 'px', width: '100%', height: bar + 'px' } : { left: a.w + 'px', top: 0, width: bar + 'px', height: '100%' });
    const lab = $('[data-part-label]'); lab.hidden = !b; if (b) { lab.style.left = b.x + 10 + 'px'; lab.style.top = b.y + 10 + 'px'; }
    const pad = $('[data-nav-pad]'), np = a || b; pad.style.left = np.x + 10 + 'px'; pad.style.bottom = h - np.y - np.h + 10 + 'px';
    placeStencil(); drawOver();
  };
  new ResizeObserver(layout).observe(stage);
  const setView = (v, keep = true) => { S.view = v; if (keep) { viewKeep = null; remember(); } $$('[data-view]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.view === v))); layout(); };
  $$('[data-view]').forEach((b) => b.addEventListener('click', () => setView(b.dataset.view)));
  const splitter = $('[data-splitter]');
  splitter.addEventListener('pointerdown', (e) => { splitter.setPointerCapture(e.pointerId); splitter.onpointermove = (m) => { const r = stage.getBoundingClientRect(); S.split = clamp(splitter.classList.contains('stacked') ? (m.clientY - r.top) / r.height : (m.clientX - r.left) / r.width, .15, .85); layout(); }; });
  splitter.addEventListener('pointerup', () => { splitter.onpointermove = null; remember(); });

  /** Client point -> { pane, x, y } with y up */
  const locate = (e, force = null) => {
    const r = stage.getBoundingClientRect(), X = e.clientX - r.left, Y = e.clientY - r.top;
    for (const k of force ? [force] : ['3d', '2d']) { const p = E.panes[k]; if (p && (force || (X >= p.x && Y >= p.y && X < p.x + p.w && Y < p.y + p.h))) return { pane: k, x: X - p.x, y: p.h - (Y - p.y) }; }
    return null;
  };

  // ---------------------------------------------------------------- tools / brush controls
  const PAINT = new Set(['brush', 'eraser', 'smudge', 'blur', 'clone', 'dodge', 'burn', 'desaturate']);
  const setTool = (t) => {
    if (t !== 'transform' && E.xf) endXf(true);
    if (t === 'transform') { if (!E.xf && !startXf()) return; }
    cancelPending(); S.tool = t; remember();
    $$('[data-tool]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.tool === t)));
    $$('[data-for]').forEach((el) => { el.hidden = !el.dataset.for.split(' ').includes(t); });
    if (t === 'clone' && !cloneSrc) toast('Alt+click, or press and hold with a pen button, to set the clone source.');
    updateCursor();
  };
  $$('[data-tool]').forEach((b) => b.addEventListener('click', () => setTool(b.dataset.tool)));
  const num = { size: (v) => Math.round(v) + ' px', opacity: pct, flow: pct, hardness: pct, spacing: pct, roundness: pct, scatter: pct, steady: pct, angle: (v) => Math.round(v) + '°', blur: (v) => v.toFixed(1), pCurve: (v) => v.toFixed(2), tol: pct, rope: (v) => Math.round(v) + ' px', symRadial: (v) => Math.round(v) + '×', selPx: (v) => Math.round(v) + ' px' };
  function pct(v) { return Math.round(v * 100) + '%'; }
  const toSlider = (k, v) => (k === 'size' ? Math.log(v) / Math.log(400) : v), fromSlider = (k, v) => (k === 'size' ? Math.max(1, 400 ** v) : v);
  const syncControls = () => {
    $$('[data-set]').forEach((el) => {
      const k = el.dataset.set;
      if (el.type === 'checkbox') el.checked = S[k];
      else if (el.type === 'range') { el.value = toSlider(k, S[k]); const o = el.parentElement.querySelector('output'); if (o) o.textContent = num[k](S[k]); }
      else el.value = S[k];
    });
    $$('[data-tip]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.tip === S.tip)));
    $$('[data-if]').forEach((el) => { const [k, v] = el.dataset.if.split('='); el.hidden = !v.split(' ').includes(String(S[k])); });
    updateCursor();
  };
  root.addEventListener('input', (e) => {
    const k = e.target.dataset?.set; if (!k) return;
    S[k] = e.target.type === 'checkbox' ? e.target.checked : e.target.type === 'range' ? fromSlider(k, Number(e.target.value)) : e.target.value;
    if (k === 'line') { lineFrom = null; drawOver(); }
    if (k === 'flat') { E.flat = S.flat; E.applyMaterials(); }
    if (k === 'wire') { E.showWire = S.wire; E.draw(); }
    remember(); syncControls();
  });
  const tipBox = $('[data-tips]');
  const drawTips = () => {
    tipBox.innerHTML = '';
    for (const t of TIPS.concat(customTip ? [customTip] : [])) {
      const b = document.createElement('button'); b.type = 'button'; b.dataset.tip = t.id; b.title = t.name; b.setAttribute('aria-label', t.name + ' tip'); b.setAttribute('aria-pressed', String(S.tip === t.id));
      const c = t.canvas ||= tipCanvas(t.make || ((x, n) => { const g = x.createRadialGradient(n / 2, n / 2, n * .18, n / 2, n / 2, n * .47); g.addColorStop(0, '#fff'); g.addColorStop(1, '#000'); x.fillStyle = g; x.fillRect(0, 0, n, n); }));
      c.className = 'ps-tip'; b.append(c); tipBox.append(b);
      if (t.id !== 'round') tipTex[t.id] ||= tipTexture(c);
    }
  };
  tipBox.addEventListener('click', (e) => { const b = e.target.closest('[data-tip]'); if (b) { S.tip = b.dataset.tip; remember(); syncControls(); } });
  $('[data-tip-file]').addEventListener('change', async (e) => {
    const f = e.target.files[0]; e.target.value = ''; if (!f) return;
    try {
      const bmp = await createImageBitmap(f);
      customTip = { id: 'custom', name: 'Custom', canvas: tipCanvas((x, n) => {
        const k = n / Math.max(bmp.width, bmp.height); x.drawImage(bmp, (n - bmp.width * k) / 2, (n - bmp.height * k) / 2, bmp.width * k, bmp.height * k);
        const d = x.getImageData(0, 0, n, n), P = d.data; let corner = (P[0] + P[(n - 1) * 4] + P[(n * n - 1) * 4]) / 3;
        for (let i = 0; i < P.length; i += 4) { let v = .299 * P[i] + .587 * P[i + 1] + .114 * P[i + 2]; if (corner > 128) v = 255 - v; P[i] = P[i + 1] = P[i + 2] = v; }
        x.putImageData(d, 0, 0);
      }) };
      tipTex.custom?.dispose(); tipTex.custom = null; S.tip = 'custom'; drawTips(); syncControls();
    } catch { toast('That image could not be read.'); }
  });
  const BKEYS = ['tip', 'size', 'hardness', 'flow', 'spacing', 'roundness', 'angle', 'scatter', 'rotate', 'pSize', 'pFlow'];
  let mine = []; try { mine = JSON.parse(localStorage.getItem('tt-paint-brushes') || '[]').filter((b) => b && typeof b[0] === 'string' && b[1]).slice(0, 24).map(([n, b]) => [n, Object.fromEntries(BKEYS.filter((k) => typeof b[k] === typeof DEFAULTS[k]).map((k) => [k, b[k]]))]).filter((b) => TIPS.some((t) => t.id === b[1].tip)); } catch {}
  const presets = () => [...PRESETS, ...mine];
  const drawPresets = () => { $('[data-presets]').innerHTML = presets().map(([n], i) => `<button type="button" data-preset="${i}" ${i >= PRESETS.length ? 'title="Shift+click deletes"' : ''}>${esc(n)}</button>`).join(''); };
  const keepMine = () => { try { localStorage.setItem('tt-paint-brushes', JSON.stringify(mine)); } catch {} drawPresets(); };
  drawPresets();
  $('[data-save-brush]').addEventListener('click', () => {
    if (S.tip === 'custom') return toast('Custom tips aren’t kept after a reload, so this brush can’t be saved.');
    const n = (prompt('Brush name:') || '').trim().slice(0, 14); if (n) { mine = [...mine, [n, Object.fromEntries(BKEYS.map((k) => [k, S[k]]))]].slice(-24); keepMine(); }
  });
  $('[data-presets]').addEventListener('click', (e) => { const b = e.target.closest('[data-preset]'); if (!b) return; const at = Number(b.dataset.preset); if (e.shiftKey && at >= PRESETS.length) { mine.splice(at - PRESETS.length, 1); return keepMine(); } Object.assign(S, { pSize: false }, presets()[at][1]); if (!['brush', 'eraser'].includes(S.tool)) setTool('brush'); remember(); syncControls(); });
  drawTips();

  // ---------------------------------------------------------------- colour
  const sv = $('[data-sv]'), hueEl = $('[data-hue]'), hexEl = $('[data-hexin]');
  let hsv = toHsv(S.color);
  const drawColor = () => {
    const x = sv.getContext('2d'), w = sv.width, h = sv.height;
    x.fillStyle = `hsl(${hsv[0]} 100% 50%)`; x.fillRect(0, 0, w, h);
    let g = x.createLinearGradient(0, 0, w, 0); g.addColorStop(0, '#fff'); g.addColorStop(1, 'rgba(255,255,255,0)'); x.fillStyle = g; x.fillRect(0, 0, w, h);
    g = x.createLinearGradient(0, 0, 0, h); g.addColorStop(0, 'rgba(0,0,0,0)'); g.addColorStop(1, '#000'); x.fillStyle = g; x.fillRect(0, 0, w, h);
    x.strokeStyle = hsv[2] > .6 ? '#000' : '#fff'; x.lineWidth = 2; x.beginPath(); x.arc(hsv[1] * w, (1 - hsv[2]) * h, 6, 0, 7); x.stroke();
    hueEl.value = hsv[0]; hexEl.value = S.color; $('[data-fg]').style.background = S.color; $('[data-bg]').style.background = S.color2;
    $('[data-recent]').innerHTML = S.recent.map((c) => `<button type="button" data-c="${c}" style="background:${c}" aria-label="Use ${c}"></button>`).join('');
  };
  const setColor = (c, keep = false) => { if (!HEX.test(c)) return; S.color = c.toLowerCase(); if (!keep) hsv = toHsv(S.color, hsv); drawColor(); remember(); };
  const useColor = () => { if (S.recent[0] !== S.color) { S.recent = [S.color, ...S.recent.filter((c) => c !== S.color)].slice(0, 16); drawColor(); remember(); } };
  const svMove = (e) => { const r = sv.getBoundingClientRect(); hsv[1] = clamp((e.clientX - r.left) / r.width, 0, 1); hsv[2] = clamp(1 - (e.clientY - r.top) / r.height, 0, 1); setColor(toHex(hsv), true); };
  sv.addEventListener('pointerdown', (e) => { sv.setPointerCapture(e.pointerId); svMove(e); sv.onpointermove = svMove; });
  sv.addEventListener('pointerup', () => { sv.onpointermove = null; });
  hueEl.addEventListener('input', () => { hsv[0] = Number(hueEl.value); setColor(toHex(hsv), true); });
  hexEl.addEventListener('change', () => setColor(hexEl.value.startsWith('#') ? hexEl.value : '#' + hexEl.value));
  const swap = () => { const c = S.color; S.color = S.color2; S.color2 = c; hsv = toHsv(S.color, hsv); drawColor(); remember(); };
  $('[data-swap]').addEventListener('click', swap); $('[data-bg]').addEventListener('click', swap);
  $('[data-recent]').addEventListener('click', (e) => { const b = e.target.closest('[data-c]'); if (b) setColor(b.dataset.c); });

  // ---------------------------------------------------------------- panels
  $$('[data-tab]').forEach((b) => b.addEventListener('click', () => { $$('[data-tab]').forEach((x) => x.setAttribute('aria-selected', String(x === b))); $$('[data-panel]').forEach((p) => { p.hidden = p.dataset.panel !== b.dataset.tab; }); }));
  $('[data-toggle-panel]').addEventListener('click', () => { root.classList.toggle('panel-open'); });

  // Hide UI: only the tools stay; a split view switches to the 3D model and comes back afterwards
  let viewBefore = null;
  const setFocus = (on) => {
    document.body.classList.toggle('ps-focus', on); root.classList.remove('panel-open');
    const b = $('[data-act="focus"]'); b.setAttribute('aria-pressed', String(on)); b.textContent = on ? 'Show UI' : 'Hide UI';
    if (on) { viewBefore = S.view; if (S.view === 'split') { viewKeep = 'split'; setView('3d', false); } }
    else { if (viewBefore === 'split' && S.view === '3d') setView('split', false); viewBefore = viewKeep = null; }
    if (on) toast('Press Z to bring the interface back.');
  };
  const inFocus = () => document.body.classList.contains('ps-focus');
  $('[data-act="focus"]').addEventListener('click', (e) => { e.currentTarget.blur(); setFocus(!inFocus()); });

  const layersEl = $('[data-layers]');
  const paintThumb = (c, px, size = 32) => {
    const x = c.getContext('2d'); x.clearRect(0, 0, size, size); if (!px) return;
    const img = x.createImageData(size, size);
    for (let y = 0; y < size; y++) for (let X = 0; X < size; X++) { const a = ((size - 1 - y) * size + X) * 4, b = (y * size + X) * 4, al = px[a + 3]; for (let k = 0; k < 3; k++) img.data[b + k] = al ? px[a + k] * 255 / al : 0; img.data[b + 3] = al; }
    x.putImageData(img, 0, 0);
  };
  let thumbTimer = 0;
  const drawThumbs = () => { clearTimeout(thumbTimer); thumbTimer = setTimeout(() => { if (!drag) $$('[data-thumb]', layersEl).forEach((c) => paintThumb(c, E.thumb(c.dataset.thumb))); }, 60); };
  const drawLayers = () => {
    layersEl.innerHTML = [...E.layers].reverse().map((l) => `
      <li data-id="${esc(l.id)}" draggable="true" class="${l.id === E.active ? 'on' : ''} ${l.clip ? 'clip' : ''}">
        <button type="button" data-eye aria-pressed="${l.visible}" aria-label="${l.visible ? 'Hide' : 'Show'} layer">${l.visible ? '●' : '○'}</button>
        <canvas data-thumb="${esc(l.id)}" width="32" height="32" class="${l.id === E.active && !l.editMask ? 'edit' : ''}" title="Paint on the layer"></canvas>
        ${l.mask ? `<canvas data-thumb="${esc(l.id)}~m" data-mask width="32" height="32" class="${l.id === E.active && l.editMask ? 'edit' : ''}" title="Paint on the mask: black hides, white shows"></canvas>` : ''}
        <span class="ps-lname"><input data-name value="${esc(l.name)}" maxlength="40" aria-label="Layer name"><small>${l.blend ? esc(BLEND_MODES[l.blend]) + ' · ' : ''}${pct(l.opacity)}${l.clip ? ' · clipped' : ''}</small></span>
        <button type="button" data-lock aria-pressed="${l.locked}" title="Lock layer" aria-label="Lock layer">${l.locked ? 'Locked' : 'Lock'}</button>
      </li>`).join('');
    syncLayer();
    $('[data-act="undo"]').disabled = !E.undoStack.length; $('[data-act="redo"]').disabled = !E.redoStack.length;
    const past = E.undoStack.map((c, i) => [c.label, i + 1]), next = [...E.redoStack].reverse().map((c, i) => [c.label, past.length + i + 1]);
    $('[data-history]').innerHTML = [['Start', 0], ...past, ...next].reverse().map(([n, i]) => `<li><button type="button" data-step="${i}" class="${i === past.length ? 'on' : i > past.length ? 'undone' : ''}">${esc(n)}</button></li>`).join('');
    drawThumbs();
  };
  const syncLayer = () => {
    const l = E.layer; if (!l) return; const i = E.layers.indexOf(l);
    $('[data-l-blend]').value = l.blend; $('[data-l-op]').value = l.opacity; $('[data-l-op-out]').textContent = pct(l.opacity); $('[data-l-alpha]').checked = l.keepAlpha; $('[data-l-clip]').checked = l.clip; $('[data-l-clip]').disabled = i < 1;
    $('[data-l="delete"]').disabled = $('[data-l="mergevis"]').disabled = $('[data-l="flatten"]').disabled = E.layers.length < 2; $('[data-l="merge"]').disabled = i < 1; $('[data-l="up"]').disabled = i === E.layers.length - 1; $('[data-l="down"]').disabled = i < 1;
    $('[data-l="mask"]').hidden = l.mask; $('[data-l="maskapply"]').hidden = $('[data-l="maskdel"]').hidden = !l.mask;
  };
  $('[data-history]').addEventListener('click', (e) => { const b = e.target.closest('[data-step]'); if (!b) return; const n = Number(b.dataset.step); let guard = 200; while (E.undoStack.length > n && guard--) E.undo(); while (E.undoStack.length < n && guard--) E.redo(); });
  $('[data-l-blend]').innerHTML = BLEND_GROUPS.map(([g, ids]) => `<optgroup label="${g}">${ids.map((i) => `<option value="${i}">${BLEND_MODES[i]}</option>`).join('')}</optgroup>`).join('');
  layersEl.addEventListener('click', (e) => {
    const li = e.target.closest('[data-id]'); if (!li) return; const l = E.layers.find((x) => x.id === li.dataset.id);
    if (e.target.closest('[data-eye]')) return E.setLayer(l.id, { visible: !l.visible });
    if (e.target.closest('[data-lock]')) return E.setLayer(l.id, { locked: !l.locked });
    const thumb = e.target.closest('[data-thumb]'), was = E.active;
    if (thumb) l.editMask = thumb.hasAttribute('data-mask');
    E.active = l.id;
    if (e.target.matches('input') && was !== l.id) { layersEl.querySelectorAll('li').forEach((x) => x.classList.toggle('on', x === li)); syncLayer(); } else if (thumb || was !== l.id) drawLayers();
    if (was !== l.id) scheduleSave();
  });
  layersEl.addEventListener('change', (e) => { if (e.target.matches('[data-name]')) E.setLayer(e.target.closest('[data-id]').dataset.id, { name: e.target.value.trim() || 'Layer' }); });
  let dragLayer = null;
  layersEl.addEventListener('dragstart', (e) => { if (e.target.matches('input')) return e.preventDefault(); dragLayer = e.target.closest('[data-id]')?.dataset.id; e.dataTransfer.setData('text/plain', ''); e.dataTransfer.effectAllowed = 'move'; });
  layersEl.addEventListener('dragover', (e) => { const li = e.target.closest('[data-id]'); if (!dragLayer || !li) return; e.preventDefault(); $$('li', layersEl).forEach((x) => x.classList.toggle('over', x === li)); });
  layersEl.addEventListener('drop', (e) => { const li = e.target.closest('[data-id]'); if (!dragLayer || !li) return; e.preventDefault(); e.stopPropagation(); E.dropLayer(dragLayer, E.layers.findIndex((l) => l.id === li.dataset.id)); dragLayer = null; });
  layersEl.addEventListener('dragend', () => { dragLayer = null; $$('li', layersEl).forEach((x) => x.classList.remove('over')); });
  let opFrom = null;
  $('[data-l-op]').addEventListener('input', (e) => { opFrom ??= E.layer.opacity; $('[data-l-op-out]').textContent = pct(Number(e.target.value)); E.previewLayer(E.active, { opacity: Number(e.target.value) }); });
  $('[data-l-op]').addEventListener('change', (e) => { const from = opFrom ?? E.layer.opacity; opFrom = null; E.setLayer(E.active, { opacity: Number(e.target.value) }, { opacity: from }); });
  $('[data-l-blend]').addEventListener('change', (e) => E.setLayer(E.active, { blend: Number(e.target.value) }));
  $('[data-l-alpha]').addEventListener('change', (e) => E.setLayer(E.active, { keepAlpha: e.target.checked }));
  $('[data-l-clip]').addEventListener('change', (e) => E.setLayer(E.active, { clip: e.target.checked }));
  const idle = () => { if (E.xf || E.adj) { toast('Apply or cancel the transform or adjustment first.'); return false; } return true; };
  $$('[data-l]').forEach((b) => b.addEventListener('click', () => idle() && ({
    add: () => E.addLayer(), delete: () => E.deleteLayer(), dup: () => E.duplicateLayer(), merge: () => E.mergeDown(), up: () => E.moveLayer(E.active, 1), down: () => E.moveLayer(E.active, -1), clear: () => E.clearSel('Clear layer'),
    mergevis: () => E.mergeAll(false), flatten: () => E.mergeAll(true), stamp: () => E.stampVisible(), mask: () => E.addMask(), maskapply: () => E.removeMask(true), maskdel: () => E.removeMask(false),
  }[b.dataset.l]())));

  // ---------------------------------------------------------------- adjustments
  const ADJ = {
    hsl: ['Hue / Saturation', 1, [['Hue', -.5, .5, 0], ['Saturation', -1, 1, 0], ['Lightness', -1, 1, 0]]],
    bc: ['Brightness / Contrast', 2, [['Brightness', -.5, .5, 0], ['Contrast', -1, 1, 0]]],
    levels: ['Levels', 3, [['Black', 0, 1, 0], ['White', 0, 1, 1], ['Gamma', .2, 3, 1]]],
    balance: ['Color balance', 9, [['Red', -1, 1, 0], ['Green', -1, 1, 0], ['Blue', -1, 1, 0]]],
    invert: ['Invert', 4, []], posterize: ['Posterize', 5, [['Steps', 2, 16, 5]]], threshold: ['Threshold', 10, [['Level', 0, 1, .5]]],
    blur: ['Gaussian blur', 6, [['Radius', .2, 6, 1]]], sharpen: ['Sharpen', 7, [['Amount', 0, 5, 1]]], noise: ['Noise', 8, [['Amount', 0, 1, .2]]],
  };
  const adjSel = $('[data-adjust]'), adjBox = $('[data-adj]');
  adjSel.innerHTML = '<option value="">Adjust</option>' + Object.entries(ADJ).map(([k, a]) => `<option value="${k}">${a[0]}</option>`).join('');
  let adjName = '';
  const adjValues = () => { const v = $$('input[type=range]', adjBox).map((i) => Number(i.value)); while (v.length < 4) v.push(0); return v; };
  const adjUpdate = () => E.updateAdjust(ADJ[adjName][1], adjValues());
  const openAdjust = (k) => {
    if (!E.beginAdjust($('[data-adj-part]').checked)) return;
    adjName = k; const [name, , params] = ADJ[k];
    $('[data-adj-title]').textContent = name;
    $('[data-adj-sliders]').innerHTML = params.map(([n, a, b, d]) => `<label class="ps-slider"><span>${n}</span><input type="range" min="${a}" max="${b}" step="${b > 8 ? 1 : .01}" value="${d}"></label>`).join('');
    adjBox.hidden = false; adjUpdate();
  };
  const closeAdjust = (apply) => { E.endAdjust(apply, ADJ[adjName]?.[0]); adjBox.hidden = true; };
  adjSel.addEventListener('change', () => { const k = adjSel.value; adjSel.value = ''; adjSel.blur(); if (E.adj) closeAdjust(false); if (E.xf) endXf(true); openAdjust(k); });
  adjBox.addEventListener('input', (e) => { if (e.target.type === 'range') adjUpdate(); });
  $('[data-adj-part]').addEventListener('change', () => { if (!E.adj) return; const v = adjValues(); E.endAdjust(false); if (E.beginAdjust($('[data-adj-part]').checked)) E.updateAdjust(ADJ[adjName][1], v); else adjBox.hidden = true; });
  $('[data-adj-ok]').addEventListener('click', () => closeAdjust(true)); $('[data-adj-no]').addEventListener('click', () => closeAdjust(false));

  const partsEl = $('[data-parts]');
  const partRow = (p) => `<li data-part="${p}"><button type="button" data-vis aria-label="Show or hide ${label(p)}" aria-pressed="true">●</button><button type="button" data-pick>${label(p)}</button><span data-dot></span></li>`;
  partsEl.innerHTML = `<li class="ps-sub">Body</li>${BODY.map(partRow).join('')}<li class="ps-sub">Joints</li>${JOINTS.map(partRow).join('')}`;
  const partSel = $('[data-part-select]');
  partSel.innerHTML = `<optgroup label="Body parts">${BODY.map((p) => `<option value="${p}">${label(p)}</option>`).join('')}</optgroup><optgroup label="Joints">${JOINTS.map((p) => `<option value="${p}">${label(p)}</option>`).join('')}</optgroup>`;
  partSel.addEventListener('change', () => E.select(partSel.value));
  const drawParts = () => $$('[data-part]', partsEl).forEach((li) => {
    const p = E.parts[li.dataset.part]; if (!p) { li.hidden = true; return; }
    li.classList.toggle('on', p.name === E.selected); li.classList.toggle('painted', E.hasPaint(p));
    const v = $('[data-vis]', li); v.textContent = p.mesh.visible ? '●' : '○'; v.setAttribute('aria-pressed', String(p.mesh.visible));
  });
  partsEl.addEventListener('click', (e) => {
    const li = e.target.closest('[data-part]'); if (!li) return; const p = E.parts[li.dataset.part];
    if (e.target.closest('[data-vis]')) { E.setVisible(p.name, !p.mesh.visible); drawParts(); } else E.select(p.name);
  });
  const showOnly = (fn) => { for (const p of Object.values(E.parts)) p.mesh.visible = fn(p); E.touchView(); drawParts(); };
  $$('[data-show]').forEach((b) => b.addEventListener('click', () => ({ all: () => showOnly(() => true), one: () => { showOnly((p) => p.name === E.selected); E.focus(); }, body: () => showOnly((p) => BODY.includes(p.name)), joints: () => showOnly((p) => JOINTS.includes(p.name)) }[b.dataset.show]())));
  $('[data-focus]').addEventListener('click', () => E.focus());
  $('[data-clear-part]').addEventListener('click', () => idle() && E.clearPart(E.parts[E.selected]));
  E.on('select', (n) => { partSel.value = n; drawParts(); drawThumbs(); });
  const baseInputs = $$('[data-base]');
  const syncBase = () => baseInputs.forEach((i) => { i.value = E.colors[i.dataset.pages]; });
  baseInputs.forEach((i) => i.addEventListener('input', () => { E.colors[i.dataset.pages] = i.value; E.refreshAll(); scheduleSave(); }));
  const poseSel = $('[data-pose-select]');
  poseSel.innerHTML = Object.entries(POSES).map(([id, p]) => `<option value="${id}">${p.name}</option>`).join('');
  poseSel.addEventListener('change', () => E.setPose(poseSel.value));
  $$('[data-look]').forEach((b) => b.addEventListener('click', () => { const a = { front: [0], back: [Math.PI], left: [Math.PI / 2], right: [-Math.PI / 2], top: [0, .03] }[b.dataset.look]; E.look(...a); }));
  $('[data-frame]').addEventListener('click', () => { E.frameAll(); E.fit2(); });

  E.on('change', () => { drawLayers(); drawParts(); scheduleSave(); });

  // ---------------------------------------------------------------- stencil
  const placeStencil = () => {
    const p = stencil && E.panes[stencil.pane];
    stencilImg.hidden = !p; if (!p) return;
    stencilImg.parentElement.style.clipPath = '';
    Object.assign(stencilImg.style, { width: stencil.half * 2 + 'px', left: p.x + stencil.x - stencil.half + 'px', top: p.y + p.h - stencil.y - stencil.half * stencil.aspect + 'px', transform: `rotate(${-stencil.angle}rad)`, opacity: stencil.shade });
  };
  const loadStencil = async (file) => {
    try {
      const bmp = await createImageBitmap(file), k = Math.min(1, 2048 / Math.max(bmp.width, bmp.height));
      const c = document.createElement('canvas'); c.width = Math.max(1, Math.round(bmp.width * k)); c.height = Math.max(1, Math.round(bmp.height * k)); c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
      const t = E.imageTexture(c); stencil?.tex.dispose();
      const pane = E.panes['3d'] ? '3d' : '2d', p = E.panes[pane];
      stencil = { tex: t, pane, x: p.w / 2, y: p.h / 2, half: Math.min(p.w, p.h) * .3, aspect: c.height / c.width, angle: 0, mode: $('[data-st-mode]').value, shade: Number($('[data-st-shade]').value) };
      stencilImg.src = c.toDataURL(); root.classList.add('has-stencil'); setStencilMove(true); placeStencil();
      toast('Drag to place the stencil, wheel to scale, Shift+wheel to rotate. Then turn off “Move” and paint.');
    } catch { toast('That image could not be read.'); }
  };
  const setStencilMove = (on) => { stencilMove = on && !!stencil; $('[data-st-move]').setAttribute('aria-pressed', String(stencilMove)); updateCursor(); };
  $('[data-st-file]').addEventListener('change', (e) => { const f = e.target.files[0]; e.target.value = ''; if (f) loadStencil(f); });
  $('[data-st-move]').addEventListener('click', () => setStencilMove(!stencilMove));
  $('[data-st-text]').addEventListener('click', async () => {
    const text = (prompt('Text to place:') || '').slice(0, 80); if (!text) return;
    const c = document.createElement('canvas'), x = c.getContext('2d'), font = '700 220px ' + ($('[data-st-font]').value);
    x.font = font; c.width = Math.min(2048, Math.ceil(x.measureText(text).width) + 60); c.height = 320; x.font = font; x.fillStyle = '#fff'; x.textAlign = 'center'; x.textBaseline = 'middle'; x.fillText(text, c.width / 2, c.height / 2, c.width - 40);
    $('[data-st-mode]').value = 'mask'; c.toBlob((b) => loadStencil(b));
  });
  $('[data-st-stamp]').addEventListener('click', () => {
    if (!stencil || !idle()) return; const p = E.panes[stencil.pane]; if (!p) return;
    if (!E.beginStroke(stencil.pane, { ...strokeSettings('brush', { x: 0, y: 0 }), tip: null, hardness: .95, roundness: 1 })) return;
    useColor(); E.addStamps([{ x: stencil.x, y: stencil.y, r: (p.w + p.h + stencil.half * 2) * 2, angle: 0, flow: 1 }]); E.endStroke('Stamp stencil'); setStencilMove(false);
  });
  $('[data-st-off]').addEventListener('click', () => { stencil?.tex.dispose(); stencil = null; root.classList.remove('has-stencil'); setStencilMove(false); placeStencil(); });
  $('[data-st-mode]').addEventListener('change', (e) => { if (stencil) stencil.mode = e.target.value; });
  $('[data-st-shade]').addEventListener('input', (e) => { if (stencil) { stencil.shade = Number(e.target.value); placeStencil(); } });

  // ---------------------------------------------------------------- pointer input
  const pressureOf = (e) => (e.pointerType === 'pen' ? Math.pow(clamp(e.pressure, 0, 1), S.pCurve) : 1);
  const touches = new Map(); let pinch = null;
  const radius = (pr) => Math.max(.5, S.size / 2 * (S.pSize ? Math.max(.04, pr) : 1));
  /** Active symmetry, or null */
  const sym = () => { const s = { lr: S.symmetry, fb: S.symFb, ud: S.symUd, radial: Math.round(S.symRadial), axis: S.symAxis }; return s.lr || s.fb || s.ud || s.radial > 1 ? s : null; };

  const strokeSettings = (tool, pos) => ({
    tool, color: S.color, opacity: S.opacity, hardness: S.hardness, roundness: S.roundness, tip: S.tip === 'round' ? null : tipTex[S.tip], blur: S.blur, through: S.through,
    symmetry: tool !== 'clone' && tool !== 'smudge' ? sym() : null, only: S.lockPart ? E.selected : null, stencil, cloneFrom: cloneSrc, start: pos,
  });
  const LABEL = { brush: 'Brush', eraser: 'Erase', smudge: 'Smudge', blur: 'Blur', clone: 'Clone', dodge: 'Lighten', burn: 'Darken', desaturate: 'Desaturate' };
  const beginPaint = (e, pos, tool) => {
    if (tool === 'clone' && (!cloneSrc || cloneSrc.pane !== pos.pane)) { toast('Set a clone source first: Alt+click in this view.'); return false; }
    if (!E.beginStroke(pos.pane, strokeSettings(tool, pos))) return false;
    if (tool === 'brush') useColor();
    const pr = pressureOf(e), line = e.shiftKey && lastPoint && lastPoint.pane === pos.pane;
    drag = { kind: 'paint', tool, pane: pos.pane, id: e.pointerId, last: { ...pos, pr }, smooth: { x: pos.x, y: pos.y, pr }, carry: 0, dir: 0, tilt: tiltOf(e), moved: false, down: { ...pos, pr } };
    if (line) { drag.last = { ...lastPoint, pr }; drag.smooth = { x: lastPoint.x, y: lastPoint.y, pr }; walk(pos.x, pos.y, pr); drag.smooth = { x: pos.x, y: pos.y, pr }; } else if (S.rotate !== 'follow' && tool !== 'smudge') stamp(pos.x, pos.y, pr, 0, 0);
    return true;
  };
  const tiltOf = (e) => (e.azimuthAngle != null && (e.tiltX || e.tiltY || e.altitudeAngle < 1.5) ? -e.azimuthAngle : e.tiltX || e.tiltY ? -Math.atan2(e.tiltY, e.tiltX) : 0);
  const stamp = (x, y, pr, dx, dy) => {
    const r = radius(pr), j = S.scatter * r * 2;
    const angle = S.angle * Math.PI / 180 + (S.rotate === 'random' ? Math.random() * 6.283 : S.rotate === 'follow' ? drag.dir : S.rotate === 'tilt' ? drag.tilt : 0);
    E.addStamps([{ x: x + (Math.random() - .5) * 2 * j, y: y + (Math.random() - .5) * 2 * j, r, angle, flow: S.flow * (S.pFlow ? pr : 1), dx, dy }]);
  };
  /** Lay stamps from the last point to (x,y) at even spacing. */
  const walk = (x, y, pr) => {
    const a = drag.last, dist = Math.hypot(x - a.x, y - a.y); if (dist < .01) return;
    drag.dir = Math.atan2(y - a.y, x - a.x); drag.moved = true;
    let step = Math.max(.6, S.spacing * 2 * radius(pr)); if (drag.tool === 'smudge') step = Math.max(2, radius(pr) * .18);
    let t = step - drag.carry;
    for (; t <= dist; t += step) { const k = t / dist; stamp(a.x + (x - a.x) * k, a.y + (y - a.y) * k, a.pr + (pr - a.pr) * k, (x - a.x) / dist * step, (y - a.y) / dist * step); }
    drag.carry = dist - (t - step); drag.last = { ...a, x, y, pr };
  };
  /** Round the corners between pen samples: a quadratic curve through the midpoints. */
  const curve = (x, y, pr) => {
    const c = drag.ctrl; if (!c) { drag.ctrl = { x, y, pr }; return; }
    const a = drag.last, mx = (c.x + x) / 2, my = (c.y + y) / 2, mp = (c.pr + pr) / 2, len = Math.hypot(c.x - a.x, c.y - a.y) + Math.hypot(mx - c.x, my - c.y);
    const n = Math.min(64, Math.max(1, Math.ceil(len / 3)));
    for (let i = 1; i <= n; i++) { const t = i / n, s = 1 - t; walk(s * s * a.x + 2 * s * t * c.x + t * t * mx, s * s * a.y + 2 * s * t * c.y + t * t * my, s * s * a.pr + 2 * s * t * c.pr + t * t * mp); }
    drag.ctrl = { x, y, pr };
  };
  const movePaint = (e) => {
    const list = e.getCoalescedEvents?.() || [];
    for (const c of list.length ? list : [e]) {
      const pos = locate(c, drag.pane), m = drag.smooth, pr = pressureOf(c); drag.tilt = tiltOf(c);
      if (S.stab === 'rope') {                                        // the brush is pulled on a string: perfect for slow, clean curves
        const dx = pos.x - m.x, dy = pos.y - m.y, d = Math.hypot(dx, dy);
        if (d > S.rope) { m.x += dx / d * (d - S.rope); m.y += dy / d * (d - S.rope); }
        m.pr += (pr - m.pr) * .4;
      } else {
        const k = S.stab === 'smooth' ? 1 - S.steady * .94 : 1;
        m.x += (pos.x - m.x) * k; m.y += (pos.y - m.y) * k; m.pr += (pr - m.pr) * Math.max(k, .5);
      }
      curve(m.x, m.y, m.pr); drag.target = pos;
    }
    if (S.stab === 'rope') drawOver();
  };
  const endPaint = () => {
    const d = drag; if (d.ctrl) walk(d.ctrl.x, d.ctrl.y, d.ctrl.pr);
    if (d.target && S.stab !== 'off' && S.catchUp && d.moved) walk(d.target.x, d.target.y, d.smooth.pr);
    if (!d.moved && S.rotate === 'follow') stamp(d.down.x, d.down.y, d.down.pr, 0, 0);
    lastPoint = { pane: d.pane, x: d.last.x, y: d.last.y };
    E.endStroke(LABEL[d.tool] || d.tool);
  };
  /** A straight stroke between two points, with the current brush and tool */
  const strokeLine = (a, b, tool, pr = 1) => {
    if (tool === 'clone' && (!cloneSrc || cloneSrc.pane !== a.pane)) return toast('Set a clone source first: Alt+click in this view.');
    if (!E.beginStroke(a.pane, strokeSettings(tool, a))) return;
    if (tool === 'brush') useColor();
    const keep = drag; drag = { kind: 'paint', tool, pane: a.pane, last: { ...a, pr }, smooth: { ...a, pr }, carry: 0, dir: Math.atan2(b.y - a.y, b.x - a.x), tilt: 0, moved: false };
    stamp(a.x, a.y, pr, 0, 0); walk(b.x, b.y, pr); E.endStroke('Line'); drag = keep; lastPoint = { ...b };
  };
  const snap = (a, b, on) => {
    if (!on) return b; const d = Math.hypot(b.x - a.x, b.y - a.y), s = Math.PI / 12, t = Math.round(Math.atan2(b.y - a.y, b.x - a.x) / s) * s;
    return { ...b, x: a.x + Math.cos(t) * d, y: a.y + Math.sin(t) * d };
  };
  const pickAt = (pos) => { const c = E.pick(pos.pane, pos.x, pos.y); if (c) setColor(c); };
  const fillAt = (pos) => {
    const h = E.triAt(pos.pane, pos.x, pos.y); if (!h) return; useColor();
    if (S.fillMode === 'similar') {
      const q = E.uvAt(pos.pane, pos.x, pos.y); if (!q) return;
      const t = E.maskTarget(E.similar(q.part, q.u, q.v, S.tol, S.contiguous), q.part); E.fill(q.part, S.color, S.opacity, -1, t); E.release(t);
    } else E.fill(h.part, S.color, S.opacity, S.fillMode === 'island' ? h.tri : -1);
    if (pos.pane === '3d') E.select(h.part.name);
  };

  // ---------------------------------------------------------------- projected canvases: selections, shapes, gradients
  const paneCanvas = (pane, draw) => {
    const p = E.panes[pane], k = 2, c = document.createElement('canvas'); c.width = Math.round(p.w * k); c.height = Math.round(p.h * k);
    const x = c.getContext('2d'); x.setTransform(k, 0, 0, -k, 0, c.height); draw(x, p); return c;   // pane units, y up
  };
  const pathOf = (x, kind, pts) => {
    x.beginPath(); const a = pts[0], b = pts[pts.length - 1];
    if (kind === 'rect') x.rect(Math.min(a.x, b.x), Math.min(a.y, b.y), Math.abs(b.x - a.x), Math.abs(b.y - a.y));
    else if (kind === 'ellipse') x.ellipse((a.x + b.x) / 2, (a.y + b.y) / 2, Math.abs(b.x - a.x) / 2, Math.abs(b.y - a.y) / 2, 0, 0, 7);
    else { pts.forEach((p, i) => (i ? x.lineTo(p.x, p.y) : x.moveTo(p.x, p.y))); x.closePath(); }
  };
  const selectPath = (pane, kind, pts, op) => {
    const xs = pts.map((p) => p.x), ys = pts.map((p) => p.y);
    if (Math.max(...xs) - Math.min(...xs) < 3 && Math.max(...ys) - Math.min(...ys) < 3) { if (!op) E.deselect(); return; }   // a click clears
    const c = paneCanvas(pane, (x) => { x.fillStyle = '#fff'; pathOf(x, kind, pts); x.fill('evenodd'); });
    E.projectCanvas(pane, c, { tool: 'brush', color: '#ffffff', select: true, selOp: op, through: S.through, symmetry: sym(), only: S.lockPart ? E.selected : null }, 'Select');
  };
  const target3 = (pos) => (S.allParts || pos.pane === '2d' ? (S.lockPart ? E.selected : null) : S.lockPart ? E.selected : E.hit(pos.x, pos.y)?.name || null);
  const constrain = (a, b, on) => { if (!on) return b; const d = Math.max(Math.abs(b.x - a.x), Math.abs(b.y - a.y)); return { ...b, x: a.x + Math.sign(b.x - a.x || 1) * d, y: a.y + Math.sign(b.y - a.y || 1) * d }; };
  const drawShape = (a, b) => {
    if (Math.hypot(b.x - a.x, b.y - a.y) < 2) return; useColor();
    const c = paneCanvas(a.pane, (x) => { x.fillStyle = x.strokeStyle = '#fff'; x.lineWidth = S.size; x.lineJoin = 'round'; pathOf(x, S.shape, [a, b]); S.shapeFill ? x.fill() : x.stroke(); });
    E.projectCanvas(a.pane, c, { tool: 'brush', color: S.color, opacity: S.opacity, through: S.through, symmetry: sym(), only: target3(a) }, 'Shape');
  };
  const drawGradient = (a, b) => {
    if (Math.hypot(b.x - a.x, b.y - a.y) < 2) return; useColor();
    const c = paneCanvas(a.pane, (x, p) => {
      const g = S.gradient === 'radial' ? x.createRadialGradient(a.x, a.y, 0, a.x, a.y, Math.hypot(b.x - a.x, b.y - a.y)) : x.createLinearGradient(a.x, a.y, b.x, b.y);
      g.addColorStop(0, S.color); g.addColorStop(1, S.gradTo === 'color2' ? S.color2 : S.color + '00'); x.fillStyle = g; x.fillRect(0, 0, p.w, p.h);
    });
    E.projectCanvas(a.pane, c, { tool: 'brush', color: S.color, canvasMode: 'color', opacity: S.opacity, through: S.through, symmetry: null, only: target3(a) }, 'Gradient');
  };
  const selOpOf = (e) => (e.shiftKey && e.altKey ? 3 : e.shiftKey ? 1 : e.altKey ? 2 : Number(S.selOp));
  let poly = null, lineFrom = null;
  const closePoly = () => { const p = poly; poly = null; if (p && p.pts.length > 2) selectPath(p.pane, 'lasso', p.pts, p.op); drawOver(); };
  const cancelPending = () => { poly = null; lineFrom = null; drawOver(); };

  // ---------------------------------------------------------------- free transform box (2D view)
  const startXf = () => { if (E.adj) { closeAdjust(true); } if (!E.panes['2d']) setView('split'); if (!E.beginTransform()) return false; E.showWire = false; drawOver(); return true; };
  const endXf = (apply) => { if (!E.xf) return; E.endTransform(apply); E.showWire = S.wire; E.draw(); drawOver(); };
  const xfPoint = (u, v) => { const m = E.xfMatrix().elements, U = m[0] * u + m[3] * v + m[6], V = m[1] * u + m[4] * v + m[7]; return E.px2(U, V); };
  const xfHandles = () => {
    const [a, b, c, d] = E.xf.box, pts = [[a, b], [c, b], [c, d], [a, d]].map((q) => xfPoint(...q)), top = xfPoint((a + c) / 2, d), mid = xfPoint((a + c) / 2, (b + d) / 2), l = Math.hypot(top.x - mid.x, top.y - mid.y) || 1;
    return { pts, mid, rot: { x: top.x + (top.x - mid.x) / l * 26, y: top.y + (top.y - mid.y) / l * 26 } };
  };
  const xfDown = (e, pos) => {
    const h = xfHandles(), near = (q) => Math.hypot(q.x - pos.x, q.y - pos.y) < 14, x = E.xf, z = E.view2.zoom;
    const s = { kind: 'xf', id: e.pointerId, pane: '2d', start: pos, tx: x.tx, ty: x.ty, sx: x.sx, sy: x.sy, rot: x.rot, mid: h.mid, mode: 'move' };
    if (near(h.rot)) s.mode = 'rot'; else { const i = h.pts.findIndex(near); if (i >= 0) s.mode = 'scale'; }
    s.half = { x: (x.box[2] - x.box[0]) / 2 * z, y: (x.box[3] - x.box[1]) / 2 * z }; drag = s;
  };
  const xfMove = (e) => {
    const pos = locate(e, '2d'), d = drag, z = E.view2.zoom;
    if (d.mode === 'move') { const a = E.uv2(d.start.x, d.start.y), b = E.uv2(pos.x, pos.y); E.updateTransform({ tx: d.tx + b.u - a.u, ty: d.ty + b.v - a.v }); }
    else if (d.mode === 'rot') { let r = d.rot + Math.atan2(pos.y - d.mid.y, pos.x - d.mid.x) - Math.atan2(d.start.y - d.mid.y, d.start.x - d.mid.x); if (e.shiftKey) r = Math.round(r / (Math.PI / 12)) * Math.PI / 12; E.updateTransform({ rot: r }); }
    else {
      const un = (q) => { const c = Math.cos(E.view2.rot - d.rot), s = Math.sin(E.view2.rot - d.rot), X = q.x - d.mid.x, Y = q.y - d.mid.y; return { x: c * X - s * Y, y: s * X + c * Y }; }, a = un(d.start), b = un(pos);
      if (e.shiftKey) E.updateTransform({ sx: d.sx * (Math.abs(a.x) > 1 ? b.x / a.x : 1), sy: d.sy * (Math.abs(a.y) > 1 ? b.y / a.y : 1) });
      else { const k = Math.hypot(b.x, b.y) / Math.max(1, Math.hypot(a.x, a.y)); E.updateTransform({ sx: d.sx * k, sy: d.sy * k }); }
    }
    drawOver();
  };

  // ---------------------------------------------------------------- overlay drawing
  const over = $('[data-over]');
  function drawOver() {
    const dpr = Math.min(2, devicePixelRatio || 1), w = stage.clientWidth, h = stage.clientHeight;
    if (over.width !== Math.round(w * dpr) || over.height !== Math.round(h * dpr)) { over.width = Math.round(w * dpr); over.height = Math.round(h * dpr); }
    const x = over.getContext('2d'); x.setTransform(1, 0, 0, 1, 0, 0); x.clearRect(0, 0, over.width, over.height);
    const inPane = (pane, fn) => { const p = E.panes[pane]; if (!p) return; x.save(); x.setTransform(dpr, 0, 0, -dpr, p.x * dpr, (p.y + p.h) * dpr); x.beginPath(); x.rect(0, 0, p.w, p.h); x.clip(); fn(p); x.restore(); };
    const outline = () => { x.lineWidth = 3; x.strokeStyle = 'rgba(0,0,0,.7)'; x.setLineDash([]); x.stroke(); x.lineWidth = 1.2; x.strokeStyle = '#fff'; x.setLineDash([6, 4]); x.stroke(); x.setLineDash([]); };
    const dot = (q, r = 4) => { x.beginPath(); x.arc(q.x, q.y, r, 0, 7); x.fillStyle = '#fff'; x.fill(); x.lineWidth = 1.5; x.strokeStyle = '#000'; x.stroke(); };
    const open = (pts) => { x.beginPath(); pts.forEach((p, i) => (i ? x.lineTo(p.x, p.y) : x.moveTo(p.x, p.y))); outline(); };
    const hp = hover && hoverPos;
    if (drag?.kind === 'sel') inPane(drag.pane, () => { pathOf(x, drag.mode, drag.pts); outline(); });
    if (drag?.kind === 'shape') inPane(drag.pane, () => { pathOf(x, S.shape, [drag.a, drag.b]); outline(); });
    if (drag?.kind === 'grad' || drag?.kind === 'line') inPane(drag.pane, () => { open([drag.a, drag.b]); dot(drag.a); dot(drag.b); });
    if (poly) inPane(poly.pane, () => { open(hp && hp.pane === poly.pane ? [...poly.pts, hp] : poly.pts); poly.pts.forEach((p) => dot(p, 3)); });
    if (lineFrom && drag?.kind !== 'line') inPane(lineFrom.pane, () => { const b = hp && hp.pane === lineFrom.pane ? snap(lineFrom, hp, hp.shift) : lineFrom; open([lineFrom, b]); dot(lineFrom); dot(b, 3); });
    if (drag?.kind === 'paint' && S.stab === 'rope' && drag.target) inPane(drag.pane, () => { x.beginPath(); x.moveTo(drag.smooth.x, drag.smooth.y); x.lineTo(drag.target.x, drag.target.y); outline(); dot(drag.smooth, 3); });
    if (E.xf) inPane('2d', () => { const t = xfHandles(); x.beginPath(); t.pts.forEach((p, i) => (i ? x.lineTo(p.x, p.y) : x.moveTo(p.x, p.y))); x.closePath(); outline(); t.pts.forEach((p) => dot(p, 5)); dot(t.rot, 5); });
    const s = sym();
    if (s && hp && PAINT.has(S.tool) && (!drag || drag.kind === 'paint') && hover.type !== 'touch') inPane(hp.pane, (p) => {
      let pts = [];
      if (hp.pane === '3d') pts = E.symPoints(hp.x, hp.y, s);
      else { const { u, v } = E.uv2(hp.x, hp.y); if (s.lr) pts.push(E.px2(1 - u, v)); if (s.ud) pts.push(E.px2(u, 1 - v)); if (s.lr && s.ud) pts.push(E.px2(1 - u, 1 - v)); }
      for (const q of pts) { x.beginPath(); x.arc(q.x, q.y, Math.max(2, S.size / 2), 0, 7); x.lineWidth = 2.5; x.strokeStyle = 'rgba(0,0,0,.55)'; x.stroke(); x.lineWidth = 1; x.strokeStyle = '#ff5a63'; x.stroke(); }
    });
  }
  E.on('selection', () => { root.classList.toggle('has-sel', E.hasSel); });

  // ---------------------------------------------------------------- navigation
  const nav = (e, pos, kind) => { drag = { kind, pane: pos.pane, id: e.pointerId, x: e.clientX, y: e.clientY }; stage.classList.add('nav'); updateCursor(); };
  const spaceKind = (e, pane) => (e.ctrlKey || e.metaKey || held.has('Ctrl') ? 'zoom' : e.shiftKey || held.has('Shift') ? (pane === '3d' ? 'orbit' : 'spin') : 'pan');
  const move = (pane, dx, dy) => { if (pane === '3d') E.pan(dx, dy); else E.pan2(dx, dy); drawOver(); };
  const zoom = (pane, f) => { if (pane === '3d') E.dolly(f); else { const p = E.panes['2d']; E.zoom2(1 / f, p.w / 2, p.h / 2); } drawOver(); };
  const mainPane = () => (E.panes['3d'] ? '3d' : '2d');
  $$('[data-nav]').forEach((b) => {
    b.addEventListener('pointerdown', (e) => { e.preventDefault(); b.setPointerCapture(e.pointerId); b._p = [e.clientX, e.clientY]; });
    b.addEventListener('pointermove', (e) => {
      if (!b._p) return; const dx = e.clientX - b._p[0], dy = e.clientY - b._p[1]; b._p = [e.clientX, e.clientY]; const pane = mainPane();
      if (b.dataset.nav === 'pan') move(pane, dx, dy); else if (b.dataset.nav === 'zoom') zoom(pane, Math.exp((dy - dx) / 150)); else if (pane === '3d') { E.orbit(dx, dy); drawOver(); } else move(pane, dx, dy);
    });
    for (const t of ['pointerup', 'pointercancel']) b.addEventListener(t, () => { b._p = null; });
  });
  $$('[data-step-nav]').forEach((b) => {
    const go = () => { const [dx, dy] = { up: [0, -1], down: [0, 1], left: [-1, 0], right: [1, 0] }[b.dataset.stepNav]; move(mainPane(), -dx * 14, -dy * 14); };   // the camera moves that way
    b.addEventListener('pointerdown', (e) => { e.preventDefault(); b.setPointerCapture(e.pointerId); go(); b._t = setInterval(go, 40); });
    for (const t of ['pointerup', 'pointercancel', 'lostpointercapture']) b.addEventListener(t, () => clearInterval(b._t));
  });
  stage.addEventListener('mousedown', (e) => { if (e.button === 1) e.preventDefault(); });   // no browser autoscroll on middle-drag

  stage.addEventListener('contextmenu', (e) => e.preventDefault());
  stage.addEventListener('pointerdown', (e) => {
    if (e.target.closest('[data-splitter],[data-part-label],[data-nav-pad],[data-adj]')) return;
    const pos = locate(e); if (!pos) return;
    e.preventDefault(); document.activeElement?.blur?.(); stage.setPointerCapture(e.pointerId);
    hoverPos = { ...pos, shift: e.shiftKey };
    if (e.pointerType === 'pen' && !penSeen) { penSeen = true; root.classList.add('pen'); }
    if (e.pointerType === 'touch') {
      touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (touches.size === 2) {
        if (drag?.kind === 'paint') E.cancelStroke();
        const [a, b] = [...touches.values()]; drag = null; pinch = { pane: pos.pane, d: Math.hypot(a.x - b.x, a.y - b.y), x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 }; drawOver(); return;
      }
      if (touches.size > 2) return;
    }
    if (drag && drag.id === e.pointerId) { if (drag.kind === 'paint') endPaint(); drag = null; stage.classList.remove('nav'); }   // its release never reached us
    if (drag) return;
    const threeD = pos.pane === '3d', navKind = threeD ? 'orbit' : 'pan';
    if (held.has('Space') && e.button === 0) { nav(e, pos, spaceKind(e, pos.pane)); drag.space = true; return; }   // Space: move · +Ctrl: zoom · +Shift: rotate
    if (stencilMove && pos.pane === stencil.pane && e.button === 0) { drag = { kind: 'stencil', id: e.pointerId, x: e.clientX, y: e.clientY }; return; }
    if (e.pointerType === 'touch' && penSeen) return nav(e, pos, navKind);               // pen draws, fingers navigate
    if (e.pointerType !== 'pen' && e.button === 1) return nav(e, pos, 'pan');
    const eraserEnd = (e.buttons & 32) !== 0 || e.button === 5;
    if (e.button === 2 && S.tool === 'clone' && e.pointerType === 'pen') { cloneSrc = pos; toast('Clone source set.'); return; }
    if (e.button === 2) { if (poly) return closePoly(); if (lineFrom) return cancelPending(); return nav(e, pos, e.shiftKey ? 'pan' : e.altKey ? 'zoom' : navKind); }
    if (S.tool === 'hand') return nav(e, pos, 'pan');
    if (S.tool === 'turn') return nav(e, pos, navKind);
    if (E.xf) { if (!threeD) xfDown(e, pos); else nav(e, pos, 'orbit'); return; }
    if (E.adj) return nav(e, pos, navKind);
    if (S.tool === 'select') {
      const op = selOpOf(e);
      if (S.selMode === 'wand') { const q = E.uvAt(pos.pane, pos.x, pos.y); if (q) { if (threeD) E.select(q.part.name); E.selectMask(q.part, E.similar(q.part, q.u, q.v, S.tol, S.contiguous), op, 'Magic wand'); } else if (!op) E.deselect(); return; }
      if (S.selMode === 'part' || S.selMode === 'island') { const h = E.triAt(pos.pane, pos.x, pos.y); if (!h) { if (!op) E.deselect(); return; } if (threeD) E.select(h.part.name); if (S.selMode === 'part' || h.tri < 0) E.selectPart(h.part, op); else E.selectIsland(h.part, h.tri, op); return; }
      if (S.selMode === 'polygon') {
        if (poly && poly.pane === pos.pane && poly.pts.length > 2 && Math.hypot(poly.pts[0].x - pos.x, poly.pts[0].y - pos.y) < 10) return closePoly();
        if (!poly || poly.pane !== pos.pane) poly = { pane: pos.pane, pts: [], op }; poly.pts.push(pos); drawOver(); return;
      }
      drag = { kind: 'sel', mode: S.selMode, pane: pos.pane, id: e.pointerId, pts: [pos], op }; return;
    }
    if (e.altKey && S.tool === 'clone') { cloneSrc = pos; toast('Clone source set.'); return; }
    if (e.altKey) return nav(e, pos, e.shiftKey ? 'pan' : navKind);
    if (e.ctrlKey || e.metaKey) { pickAt(pos); drag = { kind: 'pick', pane: pos.pane, id: e.pointerId }; return; }
    if (held.has('KeyB')) { drag = { kind: 'size', id: e.pointerId, x: e.clientX, size: S.size }; held.add('used'); return; }
    if (S.tool === 'pick') { pickAt(pos); drag = { kind: 'pick', pane: pos.pane, id: e.pointerId }; return; }
    if (S.tool === 'shape' || S.tool === 'gradient') { drag = { kind: S.tool === 'shape' ? 'shape' : 'grad', pane: pos.pane, id: e.pointerId, a: pos, b: pos }; if (threeD && E.hit(pos.x, pos.y)) E.select(E.hit(pos.x, pos.y).name); return; }
    if (S.line && PAINT.has(S.tool)) {                                                   // click A, then B (or drag A to B)
      if (lineFrom && lineFrom.pane === pos.pane) { const b = snap(lineFrom, pos, e.shiftKey); strokeLine(lineFrom, b, S.tool); lineFrom = S.chain ? { ...b } : null; drawOver(); return; }
      drag = { kind: 'line', pane: pos.pane, id: e.pointerId, a: pos, b: pos }; return;
    }
    if (threeD && !E.hit(pos.x, pos.y)) return nav(e, pos, e.shiftKey ? 'pan' : 'orbit');   // empty space turns the model
    if (S.tool === 'fill') return fillAt(pos);
    if (threeD && !S.lockPart) E.select(E.hit(pos.x, pos.y).name);
    beginPaint(e, pos, eraserEnd ? 'eraser' : S.tool);
  });
  stage.addEventListener('pointermove', (e) => {
    const r = stage.getBoundingClientRect(); hover = { x: e.clientX - r.left, y: e.clientY - r.top, type: e.pointerType, pr: e.pressure };
    const hp = locate(e, drag?.pane || null); hoverPos = hp && { ...hp, shift: e.shiftKey };
    if (e.pointerType === 'touch' && touches.has(e.pointerId)) {
      touches.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (pinch && touches.size === 2) {
        const [a, b] = [...touches.values()], d = Math.hypot(a.x - b.x, a.y - b.y), x = (a.x + b.x) / 2, y = (a.y + b.y) / 2;
        if (pinch.pane === '3d') { E.dolly(pinch.d / Math.max(1, d)); E.pan(x - pinch.x, y - pinch.y); }
        else { const p = E.panes['2d']; E.zoom2(d / Math.max(1, pinch.d), x - r.left - p.x, p.h - (y - r.top - p.y)); E.pan2(x - pinch.x, y - pinch.y); }
        Object.assign(pinch, { d, x, y }); return;
      }
    }
    if (drag && drag.id === e.pointerId) {
      const dx = e.clientX - drag.x, dy = e.clientY - drag.y, pos = drag.pane && locate(e, drag.pane);
      if (drag.kind === 'paint') movePaint(e);
      else if (drag.kind === 'sel') { if (drag.mode === 'lasso') drag.pts.push(...(e.getCoalescedEvents?.().length ? e.getCoalescedEvents() : [e]).map((c) => locate(c, drag.pane))); else drag.pts = [drag.pts[0], constrain(drag.pts[0], pos, false)]; }
      else if (drag.kind === 'shape') drag.b = constrain(drag.a, pos, e.shiftKey);
      else if (drag.kind === 'grad' || drag.kind === 'line') drag.b = snap(drag.a, pos, e.shiftKey);
      else if (drag.kind === 'xf') xfMove(e);
      else if (drag.kind === 'pick') pickAt(pos);
      else if (drag.kind === 'size') { S.size = clamp(drag.size * Math.exp(dx / 120), 1, 400); syncControls(); }
      else if (drag.kind === 'stencil') { stencil.x += dx; stencil.y -= dy; drag.x = e.clientX; drag.y = e.clientY; placeStencil(); }
      else {
        if (drag.space) drag.kind = spaceKind(e, drag.pane);              // the modifier can change while dragging
        if (drag.kind === 'spin') {
          const p = E.panes['2d'], ox = r.left + p.x + p.w / 2, oy = r.top + p.y + p.h / 2, a0 = Math.atan2(oy - drag.y, drag.x - ox), a1 = Math.atan2(oy - e.clientY, e.clientX - ox);
          E.rotate2(Math.atan2(Math.sin(a1 - a0), Math.cos(a1 - a0)));
        } else if (drag.kind === 'orbit') E.orbit(dx, dy); else if (drag.kind === 'zoom') zoom(drag.pane, Math.exp((dy - dx) / 200)); else move(drag.pane, dx, dy);
        drag.x = e.clientX; drag.y = e.clientY;
      }
    }
    if (drag || poly || lineFrom || sym() || overDirty) { drawOver(); overDirty = !!(drag || sym()); }
    updateCursor();
  });
  let overDirty = false;
  const up = (e) => {
    touches.delete(e.pointerId); if (touches.size < 2) pinch = null;
    if (drag && drag.id === e.pointerId) {
      const d = drag, off = e.type === 'pointercancel';
      if (d.kind === 'paint') { if (off) E.cancelStroke(); else endPaint(); }
      drag = null;
      if (!off) {
        if (d.kind === 'sel') selectPath(d.pane, d.mode, d.pts, d.op);
        if (d.kind === 'shape') drawShape(d.a, d.b);
        if (d.kind === 'grad') drawGradient(d.a, d.b);
        if (d.kind === 'line') { if (Math.hypot(d.b.x - d.a.x, d.b.y - d.a.y) > 6) { strokeLine(d.a, d.b, S.tool); lineFrom = S.chain ? { ...d.b } : null; } else lineFrom = { ...d.a }; }
      }
      if (d.kind === 'size') remember();
      stage.classList.remove('nav'); drawOver(); updateCursor();
    }
  };
  stage.addEventListener('pointerup', up); stage.addEventListener('pointercancel', up);
  stage.addEventListener('dblclick', () => { if (poly) { poly.pts.pop(); closePoly(); } });
  stage.addEventListener('pointerleave', () => { if (!drag) { hover = hoverPos = null; updateCursor(); drawOver(); } });
  stage.addEventListener('wheel', (e) => {
    if (e.target.closest('[data-adj]')) return;
    const pos = locate(e); if (!pos) return; e.preventDefault();
    if (E.stroke) return;
    const d = clamp(e.deltaY || e.deltaX, -120, 120), f = Math.exp(d / 500);
    if (stencilMove && pos.pane === stencil.pane) { if (e.shiftKey) stencil.angle += d / 900; else stencil.half = clamp(stencil.half / f, 10, 4000); placeStencil(); return; }
    if (e.shiftKey) move(pos.pane, 0, -d * .6); else if (e.altKey) move(pos.pane, -d * .6, 0);
    else if (pos.pane === '3d') E.dolly(f); else E.zoom2(1 / f, pos.x, pos.y);
    drawOver();
  }, { passive: false });

  function updateCursor() {
    const paint = PAINT.has(S.tool), nvg = drag && ['orbit', 'pan', 'zoom', 'spin'].includes(drag.kind);
    const show = hover && paint && !nvg && !stencilMove && !E.xf && !E.adj && hover.type !== 'touch' && !held.has('Space');
    cursor.hidden = !show; stage.style.cursor = show ? 'none' : stencilMove || E.xf ? 'move' : nvg ? 'grabbing' : S.tool === 'hand' || held.has('Space') ? 'grab' : ['pick', 'select', 'shape', 'gradient'].includes(S.tool) ? 'crosshair' : 'default';
    if (!show) return;
    const r = drag?.kind === 'paint' ? radius(drag.smooth.pr) : S.size / 2, at = drag?.kind === 'paint' && S.stab === 'rope' ? { x: E.panes[drag.pane].x + drag.smooth.x, y: E.panes[drag.pane].y + E.panes[drag.pane].h - drag.smooth.y } : hover;
    Object.assign(cursor.style, { width: r * 2 + 'px', height: r * 2 + 'px', transform: `translate(${at.x - r}px, ${at.y - r}px)` });
    $('[data-pen]').textContent = hover.type === 'pen' ? `Pen · pressure ${Math.round(hover.pr * 100)}%` : '';
  }

  // ---------------------------------------------------------------- selection / transform buttons
  $$('[data-sel]').forEach((b) => b.addEventListener('click', () => idle() && ({
    all: () => E.selectAll(), none: () => E.deselect(), invert: () => E.invertSel(), feather: () => E.modifySel('feather', S.selPx), grow: () => E.modifySel('grow', S.selPx), shrink: () => E.modifySel('shrink', S.selPx),
    copy: () => { if (E.copySel()) toast('Copied.'); }, cut: () => E.cutSel(), paste: () => E.paste(), clear: () => E.clearSel(), fill: () => fillSel(),
  }[b.dataset.sel]())));
  const fillSel = () => { const l = E.layer; if (!l || l.locked) return toast('This layer is locked.'); useColor(); const c = S.color; for (const p of Object.values(E.parts)) if (p.sel) E.fill(p, c, S.opacity); };
  $$('[data-xf]').forEach((b) => b.addEventListener('click', () => {
    const k = b.dataset.xf; if (k === 'start') return startXf(); if (!E.xf) { if (!startXf()) return; }
    if (k === 'ok') endXf(true); else if (k === 'no') endXf(false); else if (k === 'fliph') E.updateTransform({ sx: -E.xf.sx }); else if (k === 'flipv') E.updateTransform({ sy: -E.xf.sy }); else if (k === 'rot') E.updateTransform({ rot: E.xf.rot - Math.PI / 2 });
    drawOver();
  }));

  // ---------------------------------------------------------------- keyboard
  const keys = { KeyE: 'eraser', KeyS: 'smudge', KeyU: 'blur', KeyC: 'clone', KeyG: 'fill', KeyI: 'pick', KeyD: 'dodge', KeyN: 'burn', KeyQ: 'select', KeyJ: 'shape', KeyK: 'gradient', KeyH: 'hand', KeyR: 'turn', KeyT: 'transform' };
  const typing = (e) => e.target.matches?.('input:not([type=range]):not([type=checkbox]):not([type=color]), textarea, select') || document.querySelector('dialog[open]');
  const setLine = (on) => { S.line = on; lineFrom = null; remember(); syncControls(); drawOver(); if (on && !PAINT.has(S.tool)) setTool('brush'); toast(on ? 'Line mode on: click A, then B. Shift snaps the angle.' : 'Line mode off'); };
  // Tablet buttons and remote tools often send keys without a code: fall back to the character
  const codeOf = (e) => e.code || (e.key === ' ' || e.key === 'Spacebar' ? 'Space' : /^[a-z]$/i.test(e.key) ? 'Key' + e.key.toUpperCase() : /^[0-9]$/.test(e.key) ? 'Digit' + e.key : e.key || '');
  const modOf = (e) => ({ Control: 'Ctrl', Meta: 'Ctrl', Shift: 'Shift' }[e.key]);
  const hint = $('[data-space-hint]');
  const showHint = () => { hint.hidden = !held.has('Space'); };
  addEventListener('keydown', (e) => {
    if (modOf(e)) held.add(modOf(e));
    const c = codeOf(e);
    // With the pointer over the canvas, Space always belongs to the canvas, even if a dropdown or text box was used last
    if (c === 'Space' && hoverPos && !document.querySelector('dialog[open]')) { e.preventDefault(); if (document.activeElement !== document.body) document.activeElement?.blur?.(); held.add('Space'); showHint(); updateCursor(); return; }
    if (typing(e)) return;
    const mod = e.ctrlKey || e.metaKey;
    if (c === 'Space') { e.preventDefault(); held.add('Space'); showHint(); updateCursor(); return; }   // before the Ctrl shortcuts: either key may go down first
    if (mod) {
      const run = { KeyZ: () => (e.shiftKey ? E.redo() : E.undo()), KeyY: () => E.redo(), KeyS: saveProject, KeyA: () => E.selectAll(), KeyD: () => E.deselect(), KeyI: () => E.invertSel(), KeyC: () => { if (E.copySel()) toast('Copied.'); }, KeyX: () => E.cutSel(), KeyV: () => E.paste(), KeyJ: () => E.duplicateLayer(), KeyE: () => (e.shiftKey ? E.mergeAll(false) : E.mergeDown()) }[c];
      if (run) { e.preventDefault(); if (E.stroke || drag) return; if (c === 'KeyZ' && (E.xf || E.adj)) { endXf(false); if (E.adj) closeAdjust(false); return; } if (c === 'KeyS' || idle()) run(); drawOver(); }
      return;
    }
    if (c === 'AltLeft' || c === 'AltRight') { e.preventDefault(); return; }
    const arrow = { ArrowUp: [0, 1], ArrowDown: [0, -1], ArrowLeft: [1, 0], ArrowRight: [-1, 0], PageUp: [0, 4], PageDown: [0, -4] }[c];
    if (arrow && e.target.type !== 'range') { e.preventDefault(); const pane = hoverPos?.pane || mainPane(); if (e.shiftKey && pane === '3d') { E.orbit(-arrow[0] * 20, -arrow[1] * 20); drawOver(); } else move(pane, arrow[0] * 24, arrow[1] * 24); return; }
    if (c === 'Equal' || c === 'NumpadAdd') return zoom(hoverPos?.pane || mainPane(), .9);
    if (c === 'Minus' || c === 'NumpadSubtract') return zoom(hoverPos?.pane || mainPane(), 1.1);
    if (c === 'KeyB' && !e.repeat) { held.add('KeyB'); held.delete('used'); return; }
    if (e.repeat && !c.startsWith('Bracket')) return;
    if (c === 'Enter') { if (poly) closePoly(); else if (E.xf) endXf(true); else if (E.adj) closeAdjust(true); return; }
    if (c === 'Escape') { if (drag?.kind === 'paint') { E.cancelStroke(); drag = null; } else if (drag && drag.kind !== 'xf') drag = null; else if (poly || lineFrom) cancelPending(); else if (E.xf) endXf(false); else if (E.adj) closeAdjust(false); else E.deselect(); drawOver(); return; }
    if (c === 'Delete' || c === 'Backspace') { if (E.hasSel && idle()) E.clearSel(); return; }
    if (keys[c]) setTool(keys[c]);
    else if (c === 'KeyL') setLine(!S.line);
    else if (c === 'KeyW') { S.selMode = 'wand'; setTool('select'); syncControls(); }
    else if (c === 'BracketLeft' || e.key === '[') { S.size = clamp(S.size / 1.12, 1, 400); syncControls(); remember(); }
    else if (c === 'BracketRight' || e.key === ']') { S.size = clamp(S.size * 1.12, 1, 400); syncControls(); remember(); }
    else if (c === 'KeyZ') setFocus(!inFocus());
    else if (c === 'KeyX') swap();
    else if (c === 'KeyF') E.focus();
    else if (c === 'KeyA') { E.frameAll(); E.fit2(); }
    else if (c === 'KeyM') { S.symmetry = !S.symmetry; syncControls(); remember(); drawOver(); toast('Left / right symmetry ' + (S.symmetry ? 'on' : 'off')); }
    else if (/^Digit[1-3]$/.test(c)) setView(['3d', 'split', '2d'][Number(c.slice(5)) - 1]);
  });
  addEventListener('keyup', (e) => {
    if (modOf(e)) held.delete(modOf(e));
    const c = codeOf(e);
    if (c === 'Space') { if (held.has('Space')) e.preventDefault(); held.delete('Space'); showHint(); updateCursor(); }
    if (c === 'KeyB' && held.has('KeyB')) { held.delete('KeyB'); if (!held.has('used') && !typing(e)) setTool('brush'); }
  });
  addEventListener('blur', () => { held.clear(); showHint(); updateCursor(); });
  root.addEventListener('change', (e) => { if (e.target.matches('select')) e.target.blur(); });   // so Space and the other keys reach the canvas again
  $('[data-act="undo"]').addEventListener('click', () => idle() && E.undo()); $('[data-act="redo"]').addEventListener('click', () => idle() && E.redo());

  // ---------------------------------------------------------------- save / load
  const docMeta = () => ({ v: 1, res: E.res, colors: E.colors, layers: E.layers, active: E.active, wide: Object.values(E.parts).filter((p) => E.isWide(p)).map((p) => p.name) });
  const note = (t) => { $('[data-saved]').textContent = t; };
  let saving = null;
  const scheduleSave = () => { note('Unsaved changes'); clearTimeout(saveTimer); saveTimer = setTimeout(autosave, 2500); };
  async function autosave() {
    if (E.stroke || drag) return scheduleSave();
    if (saving) { await saving; return scheduleSave(); }
    saving = (async () => {
      try {
        const keys = [...E.dirtyPx]; E.dirtyPx.clear();
        const puts = [], live = new Set(Object.values(E.parts).flatMap((p) => Object.keys(p.tex).map((id) => p.name + '|' + id))), res = E.res, meta = JSON.parse(JSON.stringify(docMeta()));
        const raws = keys.filter((k) => live.has(k)).map((k) => { const [n, id] = k.split('|'); return [k, E.readLayer(E.parts[n], id)]; });
        for (const [k, px] of raws) puts.push(['px:' + k, { res, w: px.length / 4 / res, data: await deflate(px) }]);
        const dels = (await idb.keys('doc')).filter((k) => k.startsWith('px:') && !live.has(k.slice(3)));
        await idb.write('doc', [...puts, ['meta', meta]], dels); savedOnce = true; note('Saved in this browser');
      } catch (err) { console.error(err); E.allDirty(); note('Could not save in this browser'); }
    })();
    await saving; saving = null;
  }
  addEventListener('visibilitychange', () => { if (document.hidden && E.dirtyPx.size) { clearTimeout(saveTimer); autosave(); } });
  addEventListener('beforeunload', (e) => { if (E.dirtyPx.size || saving) e.preventDefault(); });

  /** Load a document; everything from a file is treated as untrusted. */
  /** get(key, res, wide) -> { px, w } or null. stream: write as we read (our own saved data). */
  async function loadDoc(meta, get, stream = false) {
    if (!meta || meta.v !== 1 || !RES.includes(meta.res) || meta.res > E.maxRes || !Array.isArray(meta.layers) || !meta.layers.length || meta.layers.length > 100) throw new Error('This project can’t be opened.');
    const layers = meta.layers.map((l) => {
      if (!/^l[a-z0-9]{1,24}$/.test(l.id)) throw new Error('Damaged project file');
      return { id: l.id, name: String(l.name).slice(0, 40), visible: !!l.visible, opacity: clamp(Number(l.opacity) || 0, 0, 1), blend: clamp(l.blend | 0, 0, BLEND_MODES.length - 1), locked: !!l.locked, keepAlpha: !!l.keepAlpha, clip: !!l.clip, mask: !!l.mask, editMask: false };
    });
    const pix = [], wide = new Set(Array.isArray(meta.wide) ? meta.wide : []);
    const each = async (fn) => { for (const name of ALL) for (const l of layers) for (const id of l.mask ? [l.id, l.id + '~m'] : [l.id]) { const d = await get(name + '|' + id, meta.res, wide.has(name)); if (d) fn(name, id, d); } };
    const begin = () => {
      E.reset(); E.setRes(meta.res); E.layers = layers; E.active = layers.some((l) => l.id === meta.active) ? meta.active : layers[0].id;
      for (const k of ['body', 'joint']) E.colors[k] = HEX.test(meta.colors?.[k]) ? meta.colors[k] : '#ffffff';
    };
    const put = (n, id, d) => E.writeLayer(E.parts[n], id, d.px, d.w, meta.res);
    if (stream) { begin(); await each(put); } else { await each((n, id, d) => pix.push([n, id, d])); begin(); for (const p of pix) put(...p); }
    E.refreshAll(); syncBase(); $('[data-res]').value = E.res; drawLayers(); drawParts();
  }
  async function restore() {
    try {
      const meta = await idb.get('doc', 'meta'); if (!meta || !(await idb.keys('doc')).some((k) => k.startsWith('px:'))) return;   // an empty painting starts fresh, at today's resolution
      const old = new Set();   // parts saved at their old size
      await loadDoc(meta, async (k, res) => {
        const b = await idb.get('doc', 'px:' + k); if (!b || b.res !== res) return null;
        const w = b.w === res * 2 ? b.w : res; if (w !== E.W(E.parts[k.split('|')[0]])) old.add(k);
        return { px: await inflate(b.data, w * res * 4), w };
      }, true);
      E.dirtyPx.clear();
      if (E.res < RES0) { E.setRes(RES0); $('[data-res]').value = E.res; scheduleSave(); }   // older paintings get today's sharper resolution
      else if (old.size) { E.allDirty(); scheduleSave(); } if (E.paintedParts().length) { note('Saved in this browser'); toast('Your last painting was restored.'); }
    } catch (err) { console.error(err); toast('Your last painting could not be restored.'); }
  }
  async function saveProject() {
    toast('Saving…'); const blobs = [];
    for (const p of Object.values(E.parts)) for (const id of Object.keys(p.tex)) blobs.push({ key: p.name + '|' + id, data: await deflate(E.readLayer(p, id)) });
    download(packProject(docMeta(), blobs), 'tori-painting.ttpaint');
  }
  async function openProject(file) {
    try {
      const { meta, blobs } = await unpackProject(file), map = new Map(blobs.map((b) => [b.key, b.data]));
      await loadDoc(meta, async (k, res, wide) => { if (!map.has(k)) return null; const w = wide ? res * 2 : res; return { px: await inflate(map.get(k), w * res * 4), w }; });
      E.allDirty(); scheduleSave(); toast('Project opened.');
    } catch (err) { console.error(err); toast(err.message || 'This project can’t be opened.'); }
  }
  async function importFiles(files) {
    if (!idle()) return;
    const items = [], skipped = [], tgaL = new TGALoader();
    for (const f of files) {
      if (/\.ttpaint$/i.test(f.name)) { await openProject(f); return; }
      const part = detectPart(f.name) || (files.length === 1 ? E.selected : '');
      if (!part) { skipped.push(f.name); continue; }
      try {
        let tex;
        if (/\.tga$/i.test(f.name)) tex = E.dataTexture(tgaL.parse(await f.arrayBuffer()));
        else { const b = await createImageBitmap(f), c = document.createElement('canvas'); c.width = b.width; c.height = b.height; c.getContext('2d').drawImage(b, 0, 0); tex = E.imageTexture(c); }
        items.push({ part, tex });
      } catch { skipped.push(f.name); }
    }
    if (items.length) {
      if (E.layer && (E.layer.locked || E.layer.keepAlpha || E.paintedParts().some((p) => p.tex[E.active]))) E.addLayer('Imported');
      E.placeImages(items); items.forEach((i) => i.tex.dispose()); E.select(items[0].part);
    }
    toast((items.length ? `Imported ${items.length} texture${items.length > 1 ? 's' : ''}.` : 'Nothing imported.') + (skipped.length ? ` Skipped: ${skipped.slice(0, 3).join(', ')}${skipped.length > 3 ? '…' : ''}` : ''));
  }
  $('[data-import]').addEventListener('change', (e) => { const f = [...e.target.files]; e.target.value = ''; if (f.length) importFiles(f); });
  $('[data-open]').addEventListener('change', (e) => { const f = e.target.files[0]; e.target.value = ''; if (f) openProject(f); });
  $('[data-act="save"]').addEventListener('click', saveProject);
  $('[data-act="new"]').addEventListener('click', () => { if (!E.paintedParts().length || confirm('Start a new painting? The current one is removed from this browser. Save the project first if you want to keep it.')) { E.reset(); E.colors = { body: '#ffffff', joint: '#ffffff' }; E.refreshAll(); syncBase(); drawLayers(); drawParts(); scheduleSave(); } });
  $('[data-res]').addEventListener('change', (e) => { const n = Number(e.target.value); if (n < E.res && E.paintedParts().length && !confirm('Lowering the resolution loses detail and clears undo. Continue?')) { e.target.value = E.res; return; } E.setRes(n); S.resPick = n; remember(); scheduleSave(); });
  addEventListener('dragover', (e) => { if (e.dataTransfer?.types?.includes('Files')) e.preventDefault(); });
  addEventListener('drop', (e) => { if (e.dataTransfer?.files?.length) { e.preventDefault(); importFiles([...e.dataTransfer.files]); } });

  // ---------------------------------------------------------------- export
  const dlg = $('[data-export]');
  $('[data-act="export"]').addEventListener('click', () => dlg.showModal());
  $('[data-ex-cancel]').addEventListener('click', () => dlg.close());
  $('[data-ex-go]').addEventListener('click', async () => {
    const v = (n) => $(`[name=${n}]`, dlg).value, size = Number(v('size')), fmt = v('format'), what = v('what'), game = v('names') === 'game', go = $('[data-ex-go]');
    const names = what === 'one' ? [E.selected] : what === 'all' ? ALL.filter((p) => E.parts[p]) : E.paintedParts().map((p) => p.name);
    if (!names.length) { toast('Nothing painted yet.'); return; }
    go.disabled = true;
    try {
      const files = [];
      for (const [i, n] of names.entries()) {
        go.textContent = `Exporting ${i + 1}/${names.length}`; await new Promise((r) => setTimeout(r));
        let data, ext = fmt;
        if (fmt === 'uv') { data = await uvTemplate(n, size); ext = 'png'; } else { const px = E.flat8(n, size); data = fmt === 'tga' ? tga(px, size) : await png(px, size); }
        files.push({ name: (game ? GAME[n] : n) + (fmt === 'uv' ? '_uv' : '') + '.' + ext, data });
      }
      if (files.length === 1) download(new Blob([files[0].data]), files[0].name); else download(zip(files), 'tori-textures.zip');
      dlg.close();
    } catch (err) { console.error(err); toast('Export failed.'); }
    go.disabled = false; go.textContent = 'Export';
  });
  async function uvTemplate(name, n) {
    const p = E.parts[name], c = document.createElement('canvas'); c.width = c.height = n; const x = c.getContext('2d');
    x.strokeStyle = '#000'; x.lineWidth = Math.max(1, n / 1024); x.beginPath();
    for (let t = 0; t < p.index.length; t += 3) for (let k = 0; k < 3; k++) { const a = p.index[t + k], b = p.index[t + (k + 1) % 3]; x.moveTo(p.uv.getX(a) * n, (1 - p.uv.getY(a)) * n); x.lineTo(p.uv.getX(b) * n, (1 - p.uv.getY(b)) * n); }
    x.stroke();
    return new Uint8Array(await (await new Promise((r) => c.toBlob(r, 'image/png'))).arrayBuffer());
  }
  $('[data-act="publish"]').addEventListener('click', async () => {
    const parts = E.paintedParts(); if (!parts.length) { toast('Paint something first.'); return; }
    toast('Preparing your textures…');
    try {
      const files = []; for (const p of parts) files.push({ name: p.name + '.png', data: await png(E.flat8(p.name, E.res), E.res) });
      await idb.write('handoff', [['pack', { files, colors: { ...E.colors } }]]);
      clearTimeout(saveTimer); if (E.dirtyPx.size) await autosave();
      location.href = (document.documentElement.dataset.pages || '') + '/upload?from=paint';
    } catch (err) { console.error(err); toast('Could not prepare the upload.'); }
  });
  $('[data-act="shot"]').addEventListener('click', async (e) => {
    if (!E.panes['3d']) setView('split');
    try { const c = E.screenshot(); if (e.shiftKey) { await copyShot(c); toast('Screenshot copied.'); } else { await saveShot(c, 'tori painting'); toast('Screenshot saved.'); } }
    catch (err) { console.error(err); toast(e.shiftKey ? 'This browser can’t copy images.' : 'Screenshot failed.'); }
  });
  const help = $('[data-help]'); $('[data-act="help"]').addEventListener('click', () => help.showModal()); $('[data-help-close]').addEventListener('click', () => help.close());

  // ---------------------------------------------------------------- go
  E.flat = S.flat; E.showWire = S.wire;
  if (S.tool === 'transform') S.tool = 'brush';
  setTool(S.tool); syncControls(); drawColor(); setView(S.view, false); syncBase(); $('[data-res]').value = E.res;
  await restore();
  drawLayers(); drawParts(); E.select('Head'); E.frameAll();
  status.hidden = true; root.classList.add('ready');
}

function toHsv(hex, prev = [0, 0, 0]) {
  const n = parseInt(hex.slice(1), 16), r = (n >> 16) / 255, g = ((n >> 8) & 255) / 255, b = (n & 255) / 255, M = Math.max(r, g, b), d = M - Math.min(r, g, b);
  const h = d ? 60 * (M === r ? ((g - b) / d + 6) % 6 : M === g ? (b - r) / d + 2 : (r - g) / d + 4) : prev[0];
  return [h, M ? d / M : 0, M];
}
function toHex([h, s, v]) { const f = (n) => { const k = (n + h / 60) % 6; return Math.round(255 * (v - v * s * Math.max(0, Math.min(k, 4 - k, 1)))).toString(16).padStart(2, '0'); }; return '#' + f(5) + f(3) + f(1); }
