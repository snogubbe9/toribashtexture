// Screenshots of a rendered set: trim, save, copy.

/** Copy a (WebGL) canvas right after rendering; trim = crop to the visible pixels plus a small margin. */
export function grabCanvas(src, trim = false, area = null) {
  const a = area || { x: 0, y: 0, w: src.width, h: src.height };
  const c = document.createElement('canvas'); c.width = a.w; c.height = a.h;
  const x = c.getContext('2d', { willReadFrequently: trim }); x.drawImage(src, a.x, a.y, a.w, a.h, 0, 0, a.w, a.h);
  if (!trim) return c;
  const d = x.getImageData(0, 0, a.w, a.h).data;
  let x0 = a.w, y0 = a.h, x1 = -1, y1 = -1;
  for (let Y = 0; Y < a.h; Y++) for (let X = 0; X < a.w; X++) if (d[(Y * a.w + X) * 4 + 3] > 2) { if (X < x0) x0 = X; if (X > x1) x1 = X; if (Y < y0) y0 = Y; if (Y > y1) y1 = Y; }
  if (x1 < 0) return c;
  const m = Math.round(Math.max(x1 - x0, y1 - y0) * 0.03) + 4;
  const o = document.createElement('canvas'); o.width = x1 - x0 + 1 + m * 2; o.height = y1 - y0 + 1 + m * 2;
  o.getContext('2d').drawImage(c, m - x0, m - y0);
  return o;
}
export const toBlob = (canvas) => new Promise((res, rej) => canvas.toBlob((b) => (b ? res(b) : rej(new Error('No image'))), 'image/png'));

export function toast(msg) {
  let t = document.querySelector('.toast');
  if (!t) { t = document.createElement('div'); t.className = 'toast'; t.setAttribute('role', 'status'); document.body.append(t); void t.offsetWidth; }
  t.textContent = msg; t.classList.add('show'); clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('show'), 2200);
}
export async function saveShot(canvas, name) {
  const a = document.createElement('a'); a.href = URL.createObjectURL(await toBlob(canvas));
  a.download = (name.replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-+|-+$/g, '').slice(0, 60) || 'tori') + '.png';
  document.body.append(a); a.click(); a.remove(); setTimeout(() => URL.revokeObjectURL(a.href), 30000);
}
export async function copyShot(canvas) {
  if (!navigator.clipboard?.write || !window.ClipboardItem) throw new Error('unsupported');
  await navigator.clipboard.write([new ClipboardItem({ 'image/png': toBlob(canvas) })]);
}

/** Wire [data-act="shot"] (save) and [data-act="shot-copy"] inside root. take() returns a canvas. */
export function wireShot(root, take, name) {
  root.querySelector('[data-act="shot"]')?.addEventListener('click', async () => {
    try { await saveShot(take(), name()); toast('Screenshot saved'); } catch (e) { console.error(e); toast('Screenshot failed'); }
  });
  root.querySelector('[data-act="shot-copy"]')?.addEventListener('click', async () => {
    try { await copyShot(take()); toast('Screenshot copied'); } catch (e) { console.error(e); toast('This browser can’t copy images. Use the camera button to save it instead.'); }
  });
}
