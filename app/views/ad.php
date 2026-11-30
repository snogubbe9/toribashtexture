<?php
/* $size: 'leaderboard' | 'card' | 'box'.
 * House ads for Crypt Swarm until (or alongside) an ad network. config: ads.enabled, ads.house ('cryptswarm' | null). */
if (!ads_enabled()) return;
$house = config('ads.house', 'cryptswarm');
$href = 'https://cryptswarm.com/?utm_source=toribashtexture&utm_medium=house_ad&utm_campaign=' . rawurlencode($size);
if ($house !== 'cryptswarm'):
  $labels = ['leaderboard' => '728 × 90', 'card' => 'In-grid ad', 'box' => '300 × 250']; ?>
<aside class="ad ad-<?= e($size) ?>" aria-label="Advertisement">
  <span class="ad-label"><?= $size === 'card' ? 'Sponsored' : 'Advertisement' ?></span>
  <span class="ad-slot"><?= e($labels[$size] ?? '') ?></span>
</aside>
<?php return; endif;

if ($size === 'leaderboard'): ?>
<aside class="ad ad-leaderboard" aria-label="Advertisement">
  <span class="ad-label">Advertisement</span>
  <a class="cs cs-lb" href="<?= e($href) ?>" target="_blank" rel="sponsored noopener">
    <img class="cs-wiz" src="/assets/ads/cs-knight.webp" alt="" width="64" height="64" loading="lazy">
    <span class="cs-text">
      <span class="cs-logo">Crypt <b>Swarm</b></span>
      <span class="cs-tag">Survive the horde. Slay the boss. Free pixel roguelite with 4-player co-op.</span>
    </span>
    <span class="cs-cta">Play free</span>
  </a>
</aside>
<?php elseif ($size === 'card'): ?>
<a class="card cs cs-card" href="<?= e($href) ?>" target="_blank" rel="sponsored noopener" aria-label="Advertisement: Crypt Swarm, a free pixel roguelite">
  <span class="cs-card-img">
    <span class="cs-sponsor">Sponsored</span>
    <img class="cs-wiz" src="/assets/ads/cs-knight.webp" alt="" width="72" height="72" loading="lazy">
  </span>
  <span class="card-body">
    <span class="cs-logo">Crypt <b>Swarm</b></span>
    <span class="card-meta"><span>Free roguelite · co-op</span><span class="cs-mini-cta">Play ▸</span></span>
  </span>
</a>
<?php else: ?>
<aside class="ad ad-box" aria-label="Advertisement">
  <span class="ad-label">Advertisement</span>
  <a class="cs cs-box" href="<?= e($href) ?>" target="_blank" rel="sponsored noopener">
    <img class="cs-wiz" src="/assets/ads/cs-knight.webp" alt="" width="84" height="84" loading="lazy">
    <span class="cs-logo">Crypt <b>Swarm</b></span>
    <span class="cs-tag">Survive the horde. Slay the boss.<br>Play free — solo or 4-player co-op.</span>
    <span class="cs-cta">Play free in browser</span>
  </a>
</aside>
<?php endif;
