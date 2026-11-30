<?php
$status = $p['hidden'] ? 'hidden' : ($p['approved'] ? ($p['unlisted'] ? 'unlisted' : 'live') : 'pending');
$csrf = e(csrf_token());
$self = '/mod/pack/' . e($p['id']);
$act = fn($a, $label, $cls = 'btn-line') => '<form method="post" action="/mod/action"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="back" value="' . $self . '"><input type="hidden" name="id" value="' . e($p['id']) . '"><button class="btn ' . $cls . ' btn-sm" name="act" value="' . $a . '">' . $label . '</button></form>';
?>
<nav class="crumbs" aria-label="Breadcrumb"><a href="/mod">Mod CP</a> <span aria-hidden="true">/</span> <a href="/mod?tab=packs">All packs</a> <span aria-hidden="true">/</span> <span aria-current="page"><?= e($p['title'] ?: $p['id']) ?></span></nav>
<?php if ($flash): ?><p class="notice <?= $flash['kind'] === 'err' ? '' : 'notice-ok' ?>" role="status"><?= e($flash['msg']) ?></p><?php endif ?>
<?php foreach ($errors as $err): ?><p class="alert" role="alert"><?= e($err) ?></p><?php endforeach ?>

<div class="mod-edit">
  <div class="mod-edit-side">
    <a class="card" href="/texture/<?= e($p['id']) ?>" target="_blank" rel="noopener">
      <span class="card-img"><img src="<?= e($p['thumbnail_path'] ?: '/uploads/' . $p['id'] . '/thumb.png') ?>" alt=""></span>
      <span class="card-body"><span class="card-title"><?= e($p['title'] ?: 'Untitled') ?></span><span class="card-meta"><span><?= e($p['artist']) ?></span><span><?= num($p['views']) ?> views</span></span></span>
    </a>
    <dl class="mod-facts">
      <div><dt>Status</dt><dd><span class="pill pill-<?= $status ?>"><?= $status ?></span></dd></div>
      <div><dt>Pack ID</dt><dd><code><?= e($p['id']) ?></code></dd></div>
      <div><dt>Uploader</dt><dd><?= e($p['uploader'] ?? '—') ?></dd></div>
      <div><dt>Uploaded</dt><dd><?= e(date('j M Y H:i', strtotime((string)$p['created_at']))) ?></dd></div>
    </dl>
    <div class="mod-actions mod-actions-col">
      <?php if (!$p['approved']): ?><?= $act('approve', 'Approve', 'btn-red') ?><?php else: ?><?= $act('unapprove', 'Move back to queue') ?><?php endif ?>
      <?= $p['hidden'] ? $act('unhide', 'Unhide') : $act('hide', 'Hide') ?>
    </div>
  </div>

  <div class="mod-edit-main">
    <form method="post" class="up-step form">
      <input type="hidden" name="csrf" value="<?= $csrf ?>">
      <label>Title<input name="title" value="<?= e($p['title']) ?>" maxlength="100" required></label>
      <label>Artist<input name="artist" value="<?= e($p['artist']) ?>" maxlength="100" required></label>
      <label>Type
        <select name="kind" class="mod-select"><?php foreach (KINDS as $k => $l): ?><option value="<?= $k ?>" <?= $p['kind'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach ?></select>
      </label>
      <label>Tags <span class="muted small">comma separated</span><input name="tags" value="<?= e(implode(', ', $p['tags'])) ?>" maxlength="200"></label>
      <label class="check"><input type="checkbox" name="unlisted" value="1" <?= $p['unlisted'] ? 'checked' : '' ?>> Unlisted — only reachable by direct link, not shown in the gallery</label>
      <button class="btn btn-red" type="submit">Save changes</button>
    </form>

    <?php if ($reports): ?>
    <section class="up-step">
      <h2 class="mod-h">Reports on this pack</h2>
      <ul class="mod-history">
        <?php foreach ($reports as $r): ?><li><span class="pill pill-<?= e($r['status']) ?>"><?= e($r['status']) ?></span> <?= e(REPORT_REASONS[$r['reason']] ?? $r['reason']) ?> — <?= e($r['reporter'] ?? 'guest') ?>, <?= e(date('j M Y', strtotime((string)$r['created_at']))) ?><?php if ($r['details']): ?><br><span class="muted"><?= e(mb_strimwidth((string)$r['details'], 0, 200, '…')) ?></span><?php endif ?></li><?php endforeach ?>
      </ul>
      <a class="btn btn-line btn-sm" href="/mod?tab=reports&amp;show=all">Open reports</a>
    </section>
    <?php endif ?>

    <?php if ($history): ?>
    <section class="up-step">
      <h2 class="mod-h">History</h2>
      <ul class="mod-history">
        <?php foreach ($history as $h): ?><li><?= e(date('j M Y H:i', strtotime((string)$h['created_at']))) ?> · <strong><?= e($h['username'] ?? 'system') ?></strong> · <?= e(str_replace(['mod_', '_'], ['', ' '], $h['action'])) ?></li><?php endforeach ?>
      </ul>
    </section>
    <?php endif ?>

    <form method="post" action="/mod/action" class="up-step danger-zone">
      <h2 class="mod-h">Delete permanently</h2>
      <p class="muted small">Removes the pack, its files, favorites and reports. This can't be undone — hiding is usually enough.</p>
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="back" value="/mod?tab=packs"><input type="hidden" name="id" value="<?= e($p['id']) ?>">
      <div class="pe-row"><input name="confirm" placeholder="Type <?= e($p['id']) ?> to confirm" aria-label="Type the pack ID to confirm" autocomplete="off" class="mod-confirm">
      <button class="btn btn-red btn-sm" name="act" value="delete">Delete pack</button></div>
    </form>
  </div>
</div>
