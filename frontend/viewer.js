// Texture page + embed viewer. Textures arrive encrypted (AES-CTR, 16-byte IV prefix) and are decrypted in memory.
import { createViewer, wireControls, webglAvailable, mountPoses } from './viewer-core.js';
import { mountPanel } from './colorgrade.js';
import { wireShot } from './shot.js';
import { BACKGROUNDS, DEFAULT_BG, loadBgPref, saveBgPref } from './backgrounds.js';

async function mount(root) {
  const cfg = JSON.parse(root.querySelector('[data-viewer-config]').textContent);
  const status = root.querySelector('[data-status]');
  if (!webglAvailable()) { if (status) status.textContent = '3D preview needs WebGL — showing the thumbnail.'; return; }

  const artistBg = cfg.bg || DEFAULT_BG;
  const bgOf = (pref) => (pref === 'none' ? '' : pref || artistBg);   // 'none' = see-through
  const v = await createViewer(root, { model: cfg.model, body: cfg.body, joint: cfg.joint, background: bgOf(loadBgPref()) });

  const keyBytes = Uint8Array.from(atob(cfg.key.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const aesKey = await crypto.subtle.importKey('raw', keyBytes, 'AES-CTR', false, ['decrypt']);
  const load = async (part, ext) => {
    try {
      const res = await fetch(cfg.base + encodeURIComponent(part) + '?t=' + encodeURIComponent(cfg.token), { credentials: 'same-origin', cache: 'no-store' });
      if (!res.ok) return;
      const buf = new Uint8Array(await res.arrayBuffer());
      const plain = await crypto.subtle.decrypt({ name: 'AES-CTR', counter: buf.slice(0, 16), length: 128 }, aesKey, buf.slice(16));
      await v.setTexture(part, await v.bytesToTexture(plain, ext));
    } catch { /* keep the base colour */ }
  };
  const parts = Object.entries(cfg.parts || {});
  // Head-only packs frame on the head; decide before textures stream in
  if (parts.length === 1 && parts[0][0] === 'Head') { await load('Head', parts[0][1]); v.frame(); }
  else { v.frame(); await Promise.all(parts.map(([p, e]) => load(p, e))); }

  wireControls(root, v);
  mountPanel(root);
  wireShot(root, () => v.screenshot(), () => document.title.split(' · ')[0]);
  mountPoses(document.querySelector('[data-pose-bar]'), v);

  // Background picker: visitor's choice, or the artist's pick
  const sel = root.querySelector('[data-bg-select]');
  if (sel) {
    const artistName = (BACKGROUNDS.find((b) => b.id === artistBg) || BACKGROUNDS[0]).name;
    sel.innerHTML = `<option value="">Artist's pick (${artistName})</option>` + BACKGROUNDS.map((b) => `<option value="${b.id}">${b.name}</option>`).join('') + '<option value="none">None</option>';
    sel.value = loadBgPref();
    sel.addEventListener('change', () => { saveBgPref(sel.value); v.setBackground(bgOf(sel.value)); });
  }
}

document.querySelectorAll('[data-viewer]').forEach((root) => {
  mount(root).catch((err) => {
    console.error(err);
    const s = root.querySelector('[data-status]');
    if (s) s.textContent = 'Could not load the 3D preview.';
  });
});
