<div class="page-head">
  <div>
    <h1 class="display page-title"><?= e($title) ?></h1>
    <?php if (!empty($sub)): ?><p class="page-sub"><?= e($sub) ?></p><?php endif ?>
  </div>
</div>
<?php if (!empty($tabs)): ?>
<div class="tabs-row"><nav class="tabs" aria-label="<?= e($title) ?>">
  <?php foreach ($tabs as [$href, $label, $on]): ?><a class="tab" href="<?= e($href) ?>" <?= $on ? 'aria-current="true"' : '' ?>><?= e($label) ?></a><?php endforeach ?>
</nav></div>
<?php endif ?>
<?php if (!$packs): ?>
<div class="empty"><p><?= e($emptyText) ?></p><a class="btn btn-line" href="/">Browse the gallery</a></div>
<?php else: ?>
<div class="grid"><?php foreach ($packs as $i => $p) echo render('card', ['p' => $p, 'rank' => !empty($ranked) ? ($pageNo - 1) * PER_PAGE + $i + 1 : null]); ?></div>
<?= pager($pageNo, $total, PER_PAGE) ?>
<?php endif ?>
