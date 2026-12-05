// Files: ZIP, TGA, PNG, project files, browser storage. No dependencies.

const CRC = (() => { const t = new Uint32Array(256); for (let n = 0; n < 256; n++) { let c = n; for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1; t[n] = c >>> 0; } return t; })();
function crc32(u8) { let c = 0xffffffff; for (let i = 0; i < u8.length; i++) c = CRC[(c ^ u8[i]) & 255] ^ (c >>> 8); return (c ^ 0xffffffff) >>> 0; }

/** files: [{ name, data: Uint8Array }] -> stored (uncompressed) ZIP blob */
export function zip(files) {
  const enc = new TextEncoder(), out = [], dir = []; let off = 0;
  const d = new Date(), time = (d.getHours() << 11) | (d.getMinutes() << 5) | (d.getSeconds() >> 1), date = ((d.getFullYear() - 1980) << 9) | ((d.getMonth() + 1) << 5) | d.getDate();
  for (const f of files) {
    const name = enc.encode(f.name), crc = crc32(f.data), n = f.data.length;
    const h = new DataView(new ArrayBuffer(30));
    h.setUint32(0, 0x04034b50, true); h.setUint16(4, 20, true); h.setUint16(6, 0x800, true); h.setUint16(10, time, true); h.setUint16(12, date, true);
    h.setUint32(14, crc, true); h.setUint32(18, n, true); h.setUint32(22, n, true); h.setUint16(26, name.length, true);
    out.push(new Uint8Array(h.buffer), name, f.data);
    const c = new DataView(new ArrayBuffer(46));
    c.setUint32(0, 0x02014b50, true); c.setUint16(4, 20, true); c.setUint16(6, 20, true); c.setUint16(8, 0x800, true); c.setUint16(12, time, true); c.setUint16(14, date, true);
    c.setUint32(16, crc, true); c.setUint32(20, n, true); c.setUint32(24, n, true); c.setUint16(28, name.length, true); c.setUint32(42, off, true);
    dir.push(new Uint8Array(c.buffer), name);
    off += 30 + name.length + n;
  }
  const size = dir.reduce((a, x) => a + x.length, 0), e = new DataView(new ArrayBuffer(22));
  e.setUint32(0, 0x06054b50, true); e.setUint16(8, files.length, true); e.setUint16(10, files.length, true); e.setUint32(12, size, true); e.setUint32(16, off, true);
  return new Blob([...out, ...dir, new Uint8Array(e.buffer)], { type: 'application/zip' });
}

/** Opaque RGBA, bottom row first -> uncompressed 24-bit TGA (bottom-left origin) */
export function tga(px, n) {
  const out = new Uint8Array(18 + n * n * 3);
  out[2] = 2; out[12] = n & 255; out[13] = n >> 8; out[14] = n & 255; out[15] = n >> 8; out[16] = 24;
  for (let i = 0, o = 18; i < n * n; i++, o += 3) { out[o] = px[i * 4 + 2]; out[o + 1] = px[i * 4 + 1]; out[o + 2] = px[i * 4]; }
  return out;
}
export function toCanvas(px, n) {
  const c = document.createElement('canvas'); c.width = c.height = n;
  const img = new ImageData(n, n);
  for (let y = 0; y < n; y++) img.data.set(px.subarray((n - 1 - y) * n * 4, (n - y) * n * 4), y * n * 4);
  for (let i = 3; i < img.data.length; i += 4) img.data[i] = 255;
  c.getContext('2d').putImageData(img, 0, 0);
  return c;
}
export async function png(px, n) {
  const blob = await new Promise((r) => toCanvas(px, n).toBlob(r, 'image/png'));
  return new Uint8Array(await blob.arrayBuffer());
}
export function download(blob, name) {
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob); a.download = name; document.body.append(a); a.click(); a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 30000);
}

const pipe = async (u8, S, kind) => new Uint8Array(await new Response(new Blob([u8]).stream().pipeThrough(new S(kind))).arrayBuffer());
export const deflate = (u8) => pipe(u8, CompressionStream, 'deflate');
/** Inflate, refusing anything larger than expected (project files come from outside). */
export async function inflate(u8, max) {
  const r = new Blob([u8]).stream().pipeThrough(new DecompressionStream('deflate')).getReader(), out = new Uint8Array(max); let n = 0;
  for (;;) { const { done, value } = await r.read(); if (done) break; if (n + value.length > max) throw new Error('Damaged project file'); out.set(value, n); n += value.length; }
  if (n !== max) throw new Error('Damaged project file');
  return out;
}

// ---------------------------------------------------------------- project file: "TTPAINT1" + header length + JSON + blobs
const MAGIC = 'TTPAINT1';
export function packProject(meta, blobs) {
  const head = new TextEncoder().encode(JSON.stringify({ ...meta, blobs: blobs.map((b) => ({ key: b.key, size: b.data.length })) }));
  const len = new Uint8Array(4); new DataView(len.buffer).setUint32(0, head.length, true);
  return new Blob([MAGIC, len, head, ...blobs.map((b) => b.data)], { type: 'application/octet-stream' });
}
export async function unpackProject(file) {
  const u = new Uint8Array(await file.arrayBuffer());
  if (new TextDecoder().decode(u.subarray(0, 8)) !== MAGIC) throw new Error('Not a paint project file');
  const n = new DataView(u.buffer).getUint32(8, true), meta = JSON.parse(new TextDecoder().decode(u.subarray(12, 12 + n)));
  let off = 12 + n; const blobs = [];
  for (const b of meta.blobs || []) { blobs.push({ key: String(b.key), data: u.slice(off, off + b.size) }); off += b.size; }
  return { meta, blobs };
}

// ---------------------------------------------------------------- IndexedDB
let dbp = null;
const open = () => (dbp ??= new Promise((res, rej) => {
  const q = indexedDB.open('tt-paint', 1);
  q.onupgradeneeded = () => { q.result.createObjectStore('doc'); q.result.createObjectStore('handoff'); };
  q.onsuccess = () => res(q.result); q.onerror = () => rej(q.error);
}));
const run = async (store, mode, fn) => {
  const db = await open();
  return new Promise((res, rej) => { const t = db.transaction(store, mode), q = fn(t.objectStore(store)); t.oncomplete = () => res(q?.result); t.onerror = t.onabort = () => rej(t.error); });
};
export const idb = {
  get: (s, k) => run(s, 'readonly', (o) => o.get(k)),
  keys: (s) => run(s, 'readonly', (o) => o.getAllKeys()),
  clear: (s) => run(s, 'readwrite', (o) => o.clear()),
  /** Apply puts and deletes together, so a save is never half written. */
  write: (s, puts, dels = []) => run(s, 'readwrite', (o) => { for (const [k, v] of puts) o.put(v, k); for (const k of dels) o.delete(k); }),
};
