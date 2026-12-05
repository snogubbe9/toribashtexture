// Small progressive enhancements. Every page works without this file.
const csrf = document.body.dataset.csrf || '';

function toast(msg) {
  let t = document.querySelector('.toast');
  if (!t) { t = document.createElement('div'); t.className = 'toast'; t.setAttribute('role', 'status'); document.body.append(t); }
  t.textContent = msg;
  t.classList.add('show');
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => t.classList.remove('show'), 1800);
}

// Sort dropdown submits on change
document.querySelectorAll('[data-autosubmit]').forEach((el) => el.addEventListener('change', () => el.form.submit()));

// Close the account menu when clicking elsewhere
document.addEventListener('click', (e) => {
  document.querySelectorAll('details.account[open]').forEach((d) => { if (!d.contains(e.target)) d.open = false; });
});

// Ask before destructive buttons
document.querySelectorAll('[data-confirm]').forEach((b) => b.addEventListener('click', (e) => { if (!confirm(b.dataset.confirm)) e.preventDefault(); }));

// Avatars are cropped and shrunk in the browser (servers without image tools need that); without JS the original is sent
document.querySelectorAll('input[type=file][name=avatar]').forEach((input) => input.form.addEventListener('submit', async (e) => {
  const f = input.files[0];
  if (!f || input.dataset.ready) return;
  e.preventDefault();
  try {
    const img = await createImageBitmap(f), s = Math.min(img.width, img.height), c = document.createElement('canvas');
    c.width = c.height = 256;
    c.getContext('2d').drawImage(img, (img.width - s) / 2, (img.height - s) / 2, s, s, 0, 0, 256, 256);
    const blob = await new Promise((r) => c.toBlob(r, 'image/png')), dt = new DataTransfer();
    dt.items.add(new File([blob], 'avatar.png', { type: 'image/png' }));
    input.files = dt.files;
  } catch { /* let the server say what is wrong */ }
  input.dataset.ready = '1';
  input.form.submit();
}));

// Copy buttons
document.querySelectorAll('[data-copy]').forEach((btn) => btn.addEventListener('click', async () => {
  try { await navigator.clipboard.writeText(btn.dataset.copy); toast('Copied to clipboard'); }
  catch { prompt('Copy this:', btn.dataset.copy); }
}));

// Favorite toggle
document.querySelectorAll('button[data-fav]').forEach((btn) => btn.addEventListener('click', async () => {
  btn.disabled = true;
  try {
    const res = await fetch((document.documentElement.dataset.pages || '') + '/api/favorite', {
      method: 'POST',
      headers: { 'X-CSRF': csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
      body: new URLSearchParams({ id: btn.dataset.fav }),
    });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error || 'failed');
    btn.setAttribute('aria-pressed', String(data.favorite));
    const label = btn.querySelector('[data-fav-label]');
    if (label) label.textContent = data.favorite ? 'In your favorites' : 'Add to favorites';
    const n = document.querySelector('[data-fav-count]');
    if (n) n.textContent = data.count.toLocaleString('en-US');
    toast(data.favorite ? 'Added to favorites' : 'Removed from favorites');
  } catch { toast('Could not update favorites'); }
  finally { btn.disabled = false; }
}));

// "Load more" appends the next page of cards in place
const more = document.getElementById('load-more');
if (more) more.addEventListener('click', async (e) => {
  e.preventDefault();
  more.setAttribute('aria-busy', 'true');
  const url = new URL(more.href, location.origin);
  url.searchParams.set('partial', '1');
  try {
    const res = await fetch(url);
    const html = await res.text();
    document.getElementById('grid').insertAdjacentHTML('beforeend', html);
    if (res.headers.get('X-Has-More') === '1') {
      const next = Number(more.dataset.next) + 1;
      const u = new URL(more.href, location.origin);
      u.searchParams.set('page', String(next));
      more.href = u.pathname + u.search;
      more.dataset.next = String(next);
    } else {
      more.parentElement.remove();
    }
  } catch { location.href = more.href; }
  finally { more.removeAttribute('aria-busy'); }
});

// Light / dark toggle (remembered for a year)
document.querySelector('[data-theme-toggle]')?.addEventListener('click', () => {
  const next = document.documentElement.dataset.theme === 'light' ? 'dark' : 'light';
  document.documentElement.dataset.theme = next;
  document.cookie = `theme=${next}; path=/; max-age=31536000; samesite=lax; secure`;
});

// Ads: crossfade through the promos in each slot. Pauses on hover/focus, off-screen and in background tabs.
document.querySelectorAll('[data-ad-rotate]').forEach((el, slot) => {
  const items = [...el.querySelectorAll('.ad-stack > .promo')];
  const dots = [...el.querySelectorAll('.ad-dot')];
  const n = items.length;
  if (n < 2) return;
  const every = Math.max(3, Number(el.dataset.adRotate) || 8) * 1000;
  el.style.setProperty('--ad-every', `${every}ms`);
  let i = 0, timer = 0, left = every, started = 0;
  const paused = new Set();
  const schedule = () => {
    clearTimeout(timer);
    if (paused.size) return;
    started = Date.now();
    timer = setTimeout(() => show((i + 1) % n), left);
  };
  const show = (j, instant = false) => {
    i = j;
    if (instant) el.classList.add('ad-instant');
    items.forEach((a, k) => {
      const on = k === j;
      a.classList.toggle('is-on', on);
      if (on) { a.removeAttribute('aria-hidden'); a.removeAttribute('tabindex'); }
      else { a.setAttribute('aria-hidden', 'true'); a.tabIndex = -1; }
    });
    dots.forEach((d, k) => { d.classList.toggle('is-on', k === j); d.toggleAttribute('aria-current', k === j); });
    if (instant) requestAnimationFrame(() => requestAnimationFrame(() => el.classList.remove('ad-instant')));
    el.classList.remove('is-timing');
    void el.offsetWidth;   // restart the progress bar
    el.classList.add('is-timing');
    left = every;
    schedule();
  };
  const pause = (why) => {
    if (!paused.size) { clearTimeout(timer); left = Math.max(400, left - (Date.now() - started)); }
    paused.add(why);
    el.classList.add('is-paused');
  };
  const resume = (why) => {
    if (!paused.delete(why) || paused.size) return;
    el.classList.remove('is-paused');
    schedule();
  };
  dots.forEach((d, k) => d.addEventListener('click', () => show(k)));
  el.addEventListener('mouseenter', () => pause('hover'));
  el.addEventListener('mouseleave', () => resume('hover'));
  el.addEventListener('focusin', () => pause('focus'));
  el.addEventListener('focusout', (e) => { if (!el.contains(e.relatedTarget)) resume('focus'); });
  document.addEventListener('visibilitychange', () => (document.hidden ? pause('tab') : resume('tab')));
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(([e]) => (e.isIntersecting ? resume('view') : pause('view')), { threshold: 0.3 }).observe(el);
  }
  // Different slots on one page start on different ads
  show(slot % n, true);
});
