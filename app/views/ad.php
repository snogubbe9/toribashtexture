<?php
/* $size: 'leaderboard' | 'card' | 'box'.
 * Ads come from config ads.items (see config.example.php). With more than one, the slot crossfades between them. */
if (!ads_enabled()) return;
$ads = ad_items();
$every = max(3, (int)config('ads.rotate', 8));

if (!$ads):
  $labels = ['leaderboard' => '728 × 90', 'card' => 'In-grid ad', 'box' => '300 × 250']; ?>
<aside class="ad ad-<?= e($size) ?>" aria-label="Advertisement">
  <span class="ad-label"><?= $size === 'card' ? 'Sponsored' : 'Advertisement' ?></span>
  <span class="ad-slot"><?= e($labels[$size] ?? '') ?></span>
</aside>
<?php return; endif;

$adName = static function (string $name): string {
    $cut = strrpos($name, ' ');
    return $cut === false ? e($name) : e(substr($name, 0, $cut)) . ' <b>' . e(substr($name, $cut + 1)) . '</b>';
};
$many = count($ads) > 1;
$rotate = $many ? ' data-ad-rotate="' . $every . '"' : '';

$items = static function (string $size) use ($ads, $adName, $many): void {
    foreach ($ads as $i => $a):
        $on = $i === 0;
        $cls = 'promo promo-' . $size . ' theme-' . preg_replace('/[^a-z0-9-]/', '', (string)($a['theme'] ?? 'plain')) . ($on ? ' is-on' : '');
        $style = '';
        if (!empty($a['bg'])) $style .= '--promo-bg:url(' . json_encode(base_url((string)$a['bg']), JSON_UNESCAPED_SLASHES) . ');';
        if (!empty($a['accent']) && preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)$a['accent'])) $style .= '--promo-accent:' . $a['accent'] . ';';
        $attrs = 'class="' . $cls . '" href="' . e((string)$a['url']) . '" target="_blank" rel="sponsored noopener"'
            . ($style ? ' style="' . e($style) . '"' : '') . ($on ? '' : ' aria-hidden="true" tabindex="-1"');
        $icon = !empty($a['icon']) ? '<img class="promo-icon" src="' . e((string)$a['icon']) . '" alt="" loading="lazy">' : '';
        if ($size === 'card'): ?>
    <a <?= $attrs ?> aria-label="<?= e('Advertisement: ' . $a['name'] . (!empty($a['tag']) ? ', ' . $a['tag'] : '')) ?>">
      <span class="promo-img"><span class="promo-sponsor">Sponsored</span><?= $icon ?></span>
      <span class="promo-body">
        <span class="promo-logo"><?= $adName((string)$a['name']) ?></span>
        <span class="promo-meta"><span><?= e((string)($a['meta'] ?? '')) ?></span><span class="promo-mini-cta"><?= e((string)($a['cta'] ?? 'Open')) ?> ▸</span></span>
      </span>
    </a>
<?php   else: ?>
    <a <?= $attrs ?>>
      <?= $icon ?>
      <span class="promo-text">
        <span class="promo-logo"><?= $adName((string)$a['name']) ?></span>
        <?php if (!empty($a['tag'])): ?><span class="promo-tag"><?= e((string)$a['tag']) ?></span><?php endif ?>
      </span>
      <span class="promo-cta"><?= e((string)($a['cta'] ?? 'Open')) ?></span>
    </a>
<?php   endif;
    endforeach;
};
$dots = static function () use ($ads, $many): void {
    if (!$many) return; ?>
    <span class="ad-dots"><?php foreach ($ads as $i => $a): ?><button type="button" class="ad-dot<?= $i === 0 ? ' is-on' : '' ?>" aria-label="<?= e('Show ad ' . ($i + 1) . ': ' . $a['name']) ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>></button><?php endforeach ?></span>
<?php };

if ($size === 'card'): ?>
<div class="card ad-rotator ad-card-rot"<?= $rotate ?>>
  <div class="ad-stack"><?php $items('card') ?></div>
  <?php $dots() ?>
</div>
<?php else: ?>
<aside class="ad ad-<?= e($size) ?> ad-rotator" aria-label="Advertisement"<?= $rotate ?>>
  <span class="ad-label">Advertisement</span>
  <div class="ad-stack"><?php $items($size === 'leaderboard' ? 'lb' : 'box') ?></div>
  <?php $dots() ?>
</aside>
<?php endif;
