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

// Copy buttons
document.querySelectorAll('[data-copy]').forEach((btn) => btn.addEventListener('click', async () => {
  try { await navigator.clipboard.writeText(btn.dataset.copy); toast('Copied to clipboard'); }
  catch { prompt('Copy this:', btn.dataset.copy); }
}));

// Favorite toggle
document.querySelectorAll('button[data-fav]').forEach((btn) => btn.addEventListener('click', async () => {
  btn.disabled = true;
  try {
    const res = await fetch('/api/favorite', {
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
