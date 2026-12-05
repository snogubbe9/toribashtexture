// Upload page: auto-detects parts from file names, live 3D preview, colours, background, thumbnail, upload with progress.
import { createViewer, wireControls, webglAvailable, mountPoses } from './viewer-core.js';
import { idb } from './paint/io.js';
import { mountPanel } from './colorgrade.js';
import { wireShot } from './shot.js';
import { BACKGROUNDS, DEFAULT_BG } from './backgrounds.js';
import { BODY, JOINTS, ALL, label, detectPart, isBodyPart } from './parts.js';

const root = document.querySelector('[data-uploader]');
if (root) init();

function kindOf(parts) {
  const keys = [...parts];
  if (!keys.length) return '—';
  const head = keys.includes('Head');
  const bp = keys.filter((k) => k.startsWith('BP_')).length;
  const joints = keys.length - bp - (head ? 1 : 0);
  if (keys.length === 1 && head) return 'Head';
  if (bp + (head ? 1 : 0) >= 15 && joints >= 15) return 'Full set';
  if (joints === 0) return 'Body parts';
  if (bp === 0 && !head) return 'Joints';
  return 'Mixed';
}
const extOf = (name) => { const e = name.split('.').pop().toLowerCase(); return e === 'jpeg' ? 'jpg' : e; };
const OK_EXT = ['png', 'jpg', 'webp', 'tga'];
const fmtMB = (b) => (b / 1048576).toFixed(b < 1048576 ? 2 : 1) + ' MB';

async function init() {
  const form = root.querySelector('[data-up-form]');
  const vroot = root.querySelector('[data-up-viewer]');
  const list = root.querySelector('[data-list]');
  const summary = root.querySelector('[data-summary]');
  const coverage = root.querySelector('[data-coverage]');
  const kindEl = root.querySelector('[data-kind]');
  const submit = root.querySelector('[data-submit]');
  const errBox = root.querySelector('[data-error]');
  const progress = root.querySelector('[data-progress]');
  const clearBtn = root.querySelector('[data-clear]');
  const maxFile = Number(root.dataset.maxFile) || 20 * 1048576;
  const csrf = document.body.dataset.csrf;

  /** rows: { id, file, part, ext, url, tex } */
  let rows = [];
  let seq = 0;
  let bg = DEFAULT_BG;
  let viewer = null;
  let poseBar = null;

  // ---------------------------------------------------------------- viewer
  if (webglAvailable()) {
    try {
      viewer = await createViewer(vroot, { body: '#ffffff', joint: '#ffffff', background: bg });
      wireControls(vroot, viewer);
      mountPanel(vroot);
      wireShot(vroot, () => viewer.screenshot(), () => form.elements.title.value || 'tori');
      poseBar = mountPoses(root.querySelector('[data-pose-bar]'), viewer);
    } catch (e) { console.error(e); vroot.querySelector('[data-status]').textContent = 'Could not start the 3D preview.'; }
  } else {
    vroot.querySelector('[data-status]').textContent = '3D preview needs WebGL.';
  }

  // ---------------------------------------------------------------- background picker
  const picker = root.querySelector('[data-bg-picker]');
  picker.innerHTML = BACKGROUNDS.map((b) => `
    <label class="bg-opt bg-${b.id}"><input type="radio" name="bg" value="${b.id}" ${b.id === bg ? 'checked' : ''}><span>${b.name}</span></label>`).join('');
  picker.addEventListener('change', (e) => { bg = e.target.value; viewer?.setBackground(bg); });

  // ---------------------------------------------------------------- colours
  for (const name of ['body_color', 'joint_color']) {
    const picker = form.elements[name];
    const hex = form.querySelector(`[data-hex="${name}"]`);
    picker.addEventListener('input', () => { hex.value = picker.value; applyColours(); });
    hex.addEventListener('input', () => { if (/^#[0-9a-f]{6}$/i.test(hex.value)) { picker.value = hex.value.toLowerCase(); applyColours(); } });
  }
  const applyColours = () => viewer?.setColors(form.elements.body_color.value, form.elements.joint_color.value);

  // ---------------------------------------------------------------- files
  const partOptions = (sel) => `<option value="">— Pick a part —</option>
    <optgroup label="Body parts">${BODY.map((p) => `<option value="${p}" ${p === sel ? 'selected' : ''}>${label(p)}</option>`).join('')}</optgroup>
    <optgroup label="Joints">${JOINTS.map((p) => `<option value="${p}" ${p === sel ? 'selected' : ''}>${label(p)}</option>`).join('')}</optgroup>`;

  async function addFiles(files) {
    errBox.hidden = true;
    const taken = new Set(rows.map((r) => r.part).filter(Boolean));
    const rejected = [];
    for (const file of files) {
      const ext = extOf(file.name);
      if (!OK_EXT.includes(ext)) { if (!/^(thumbs\.db|\.ds_store|desktop\.ini)$/i.test(file.name)) rejected.push(`${file.name} (not PNG/JPG/WEBP/TGA)`); continue; }
      if (file.size > maxFile) { rejected.push(`${file.name} (over ${fmtMB(maxFile)})`); continue; }
      let part = detectPart(file.name);
      // A file for a part that's already filled replaces it
      const existing = part ? rows.find((r) => r.part === part) : null;
      if (existing) removeRow(existing.id, false);
      if (part && taken.has(part) && !existing) part = '';
      if (part) taken.add(part);
      const row = { id: ++seq, file, part, ext, url: ext === 'tga' ? null : URL.createObjectURL(file), tex: null };
      rows.push(row);
      if (part) await preview(row);
    }
    if (rejected.length) showError('Skipped: ' + rejected.join(', '));
    render();
  }

  async function preview(row) {
    if (!viewer || !row.part) return;
    try {
      const tex = await viewer.bytesToTexture(row.ext === 'tga' ? await row.file.arrayBuffer() : row.file, row.ext);
      await viewer.setTexture(row.part, tex);
      viewer.frame();
    } catch { row.bad = true; }
  }

  function removeRow(id, rerender = true) {
    const row = rows.find((r) => r.id === id);
    if (!row) return;
    if (row.part) viewer?.setTexture(row.part, null);
    if (row.url) URL.revokeObjectURL(row.url);
    rows = rows.filter((r) => r.id !== id);
    if (rerender) { viewer?.frame(); render(); }
  }

  function render() {
    rows.sort((a, b) => (ALL.indexOf(a.part) + 1 || 999) - (ALL.indexOf(b.part) + 1 || 999));
    list.innerHTML = rows.map((r) => `
      <li class="up-file ${r.part ? '' : 'needs-part'} ${r.bad ? 'is-bad' : ''}" data-id="${r.id}">
        <span class="up-thumb">${r.url ? `<img src="${r.url}" alt="">` : `<span>${r.ext.toUpperCase()}</span>`}</span>
        <span class="up-name" title="${escapeHtml(r.file.name)}">${escapeHtml(r.file.name)}<small>${fmtMB(r.file.size)}${r.bad ? ' · could not be read' : ''}</small></span>
        <select aria-label="Part for ${escapeHtml(r.file.name)}" data-part>${partOptions(r.part)}</select>
        <button type="button" class="icon-btn" data-remove aria-label="Remove ${escapeHtml(r.file.name)}"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
      </li>`).join('');
    const parts = rows.filter((r) => r.part).map((r) => r.part);
    const missing = rows.filter((r) => !r.part).length;
    const body = parts.filter(isBodyPart).length, joints = parts.length - body;
    summary.textContent = rows.length
      ? `${parts.length} of ${rows.length} files matched to a part (${body} body, ${joints} joints)` + (missing ? ` · ${missing} need a part — pick one or remove the file` : '')
      : '';
    summary.classList.toggle('warn', missing > 0);
    coverage.textContent = parts.length
      ? `Showing ${parts.length} of ${ALL.length} parts. Parts without a texture use your body / joint colors.`
      : 'No textures yet — the tori shows your body and joint colours.';
    kindEl.textContent = kindOf(parts);
    poseBar?.refresh();
    clearBtn.hidden = rows.length === 0;
    validate();
  }

  function validate() {
    const ok = rows.length > 0 && rows.every((r) => r.part && !r.bad)
      && form.elements.title.value.trim() && form.elements.artist.value.trim() && form.elements.own.checked;
    submit.disabled = !ok;
  }
  form.addEventListener('input', validate);

  list.addEventListener('change', async (e) => {
    const sel = e.target.closest('[data-part]'); if (!sel) return;
    const row = rows.find((r) => r.id === Number(sel.closest('[data-id]').dataset.id));
    const want = sel.value;
    // Swap if another file already holds this part
    const other = want ? rows.find((r) => r.part === want && r !== row) : null;
    if (row.part) await viewer?.setTexture(row.part, null);
    if (other) { other.part = row.part || ''; if (other.part) await preview(other); }
    row.part = want;
    if (want) await preview(row); else viewer?.frame();
    render();
  });
  list.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-remove]'); if (!btn) return;
    removeRow(Number(btn.closest('[data-id]').dataset.id));
  });
  clearBtn.addEventListener('click', () => { [...rows].forEach((r) => removeRow(r.id, false)); viewer?.frame(); render(); });

  const fileInput = root.querySelector('[data-files]');
  const folderInput = root.querySelector('[data-folder]');
  fileInput.addEventListener('change', () => { addFiles([...fileInput.files]); fileInput.value = ''; });
  folderInput.addEventListener('change', () => { addFiles([...folderInput.files]); folderInput.value = ''; });

  // Drag & drop anywhere on the page (folders too)
  const drop = root.querySelector('[data-drop]');
  let depth = 0;
  document.addEventListener('dragenter', (e) => { if (e.dataTransfer?.types?.includes('Files')) { depth++; drop.classList.add('over'); } });
  document.addEventListener('dragleave', () => { if (--depth <= 0) { depth = 0; drop.classList.remove('over'); } });
  document.addEventListener('dragover', (e) => { if (e.dataTransfer?.types?.includes('Files')) e.preventDefault(); });
  document.addEventListener('drop', async (e) => {
    if (!e.dataTransfer?.types?.includes('Files')) return;
    e.preventDefault(); depth = 0; drop.classList.remove('over');
    const items = [...(e.dataTransfer.items || [])].map((i) => i.webkitGetAsEntry?.()).filter(Boolean);
    addFiles(items.length ? await readEntries(items) : [...e.dataTransfer.files]);
  });

  // ---------------------------------------------------------------- submit
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    validate();
    if (submit.disabled) return;
    submit.disabled = true;
    errBox.hidden = true;
    submit.textContent = 'Preparing…';
    try {
      const fd = new FormData();
      fd.append('title', form.elements.title.value.trim());
      fd.append('artist', form.elements.artist.value.trim());
      fd.append('tags', form.elements.tags.value);
      fd.append('body_color', form.elements.body_color.value);
      fd.append('joint_color', form.elements.joint_color.value);
      fd.append('bg', bg);
      for (const r of rows) { fd.append('parts[]', r.part); fd.append('files[]', r.file, r.file.name); }
      if (viewer) fd.append('thumbnail', await viewer.thumbnail(1024), 'thumb.png');

      submit.textContent = 'Uploading…';
      progress.hidden = false;
      const res = await new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', (document.documentElement.dataset.pages || '') + '/api/upload');
        xhr.setRequestHeader('X-CSRF', csrf);
        xhr.responseType = 'json';
        xhr.upload.onprogress = (ev) => { if (ev.lengthComputable) progress.firstElementChild.style.width = Math.round((ev.loaded / ev.total) * 100) + '%'; };
        xhr.onload = () => resolve({ status: xhr.status, data: xhr.response });
        xhr.onerror = () => reject(new Error('Network error — check your connection and try again.'));
        xhr.send(fd);
      });
      if (res.status !== 200 || !res.data?.ok) throw new Error(res.data?.error || `Upload failed (${res.status}).`);
      submit.textContent = 'Done!';
      location.href = res.data.url + '?uploaded=1';
    } catch (err) {
      showError(err.message || String(err));
      submit.textContent = 'Upload texture';
      progress.hidden = true;
      progress.firstElementChild.style.width = '0';
      validate();
    }
  });

  function showError(msg) { errBox.textContent = msg; errBox.hidden = false; }
  render();

  // Textures handed over by Paint Studio
  if (new URLSearchParams(location.search).get('from') === 'paint') {
    try {
      const pack = await idb.get('handoff', 'pack');
      if (pack?.files?.length) {
        for (const [name, c] of [['body_color', pack.colors?.body], ['joint_color', pack.colors?.joint]]) {
          if (/^#[0-9a-f]{6}$/i.test(c || '')) { form.elements[name].value = c; form.querySelector(`[data-hex="${name}"]`).value = c; }
        }
        applyColours();
        await addFiles(pack.files.map((f) => new File([f.data], f.name, { type: 'image/png' })));
      }
    } catch (e) { console.error(e); showError('Your painted textures could not be loaded. Export them from Paint Studio and drop them here.'); }
  }
}

async function readEntries(entries) {
  const out = [];
  const walk = async (entry) => {
    if (entry.isFile) { out.push(await new Promise((res, rej) => entry.file(res, rej))); return; }
    if (entry.isDirectory) {
      const reader = entry.createReader();
      let batch;
      do { batch = await new Promise((res, rej) => reader.readEntries(res, rej)); for (const e of batch) await walk(e); } while (batch.length);
    }
  };
  for (const e of entries) await walk(e);
  return out;
}

function escapeHtml(s) { return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
