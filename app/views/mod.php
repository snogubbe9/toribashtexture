<?php
$tabs = ['queue' => 'Approval queue', 'reports' => 'Reports', 'packs' => 'All packs'];
$thumb = fn($r) => e($r['thumbnail_path'] ?: '/uploads/' . $r['id'] . '/thumb.png');
$ago = function ($ts) { $d = time() - strtotime((string)$ts); return $d < 3600 ? max(1, intdiv($d, 60)) . ' min ago' : ($d < 86400 ? intdiv($d, 3600) . ' h ago' : date('j M Y', strtotime((string)$ts))); };
$back = e($_SERVER['REQUEST_URI'] ?? '/mod');
$csrf = e(csrf_token());
$actionBtn = function (string $act, string $id, string $label, string $cls = 'btn-line') use ($back, $csrf) {
    return '<form method="post" action="/mod/action"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="back" value="' . $back . '">'
         . '<input type="hidden" name="id" value="' . e($id) . '"><button class="btn ' . $cls . ' btn-sm" name="act" value="' . e($act) . '">' . e($label) . '</button></form>';
};
?>
<div class="page-head">
  <h1 class="display page-title">Mod CP</h1>
</div>

<?php if ($flash): ?><p class="notice <?= $flash['kind'] === 'err' ? '' : 'notice-ok' ?>" role="status"><?= e($flash['msg']) ?></p><?php endif ?>

<div class="tabs-row">
  <nav class="tabs" aria-label="Mod CP sections">
    <?php foreach ($tabs as $k => $label): ?>
    <a class="tab" href="/mod?tab=<?= $k ?>" <?= $tab === $k ? 'aria-current="true"' : '' ?>><?= e($label) ?><?php if (isset($counts[$k]) && $counts[$k] > 0): ?> <span class="count-badge"><?= (int)$counts[$k] ?></span><?php endif ?></a>
    <?php endforeach ?>
  </nav>
</div>

<?php if ($tab === 'queue'): ?>
  <?php if (!$rows): ?>
  <div class="empty"><p>The queue is empty — nothing waiting for approval.</p></div>
  <?php else: ?>
  <ul class="mod-list">
    <?php foreach ($rows as $r): $n = count(json_decode((string)$r['textures_json'], true) ?: []); ?>
    <li class="mod-item">
      <a class="mod-thumb" href="/texture/<?= e($r['id']) ?>" target="_blank" rel="noopener"><img src="<?= $thumb($r) ?>" alt="" loading="lazy"></a>
      <div class="mod-info">
        <a class="mod-title" href="/texture/<?= e($r['id']) ?>" target="_blank" rel="noopener"><?= e($r['title'] ?: 'Untitled') ?></a>
        <span class="mod-meta">by <strong><?= e($r['artist']) ?></strong> · uploaded by <?= e($r['uploader'] ?? 'unknown') ?> · <?= e(kind_label($r['kind'])) ?> · <?= $n ?> <?= $n === 1 ? 'file' : 'files' ?> · <?= e($ago($r['created_at'])) ?></span>
      </div>
      <div class="mod-actions">
        <a class="btn btn-line btn-sm" href="/texture/<?= e($r['id']) ?>" target="_blank" rel="noopener">Preview 3D</a>
        <a class="btn btn-line btn-sm" href="/mod/pack/<?= e($r['id']) ?>">Edit</a>
        <?= $actionBtn('hide', $r['id'], 'Reject') ?>
        <?= $actionBtn('approve', $r['id'], 'Approve', 'btn-red') ?>
      </div>
    </li>
    <?php endforeach ?>
  </ul>
  <p class="muted small">Reject hides the pack (the uploader can still see it) — permanent delete is on the pack's edit page.</p>
  <?php endif ?>

<?php elseif ($tab === 'reports'): ?>
  <p class="mod-filter"><a href="/mod?tab=reports" <?= $show === 'open' ? 'aria-current="true"' : '' ?>>Open</a> · <a href="/mod?tab=reports&amp;show=all" <?= $show === 'all' ? 'aria-current="true"' : '' ?>>All</a></p>
  <?php if (!$rows): ?>
  <div class="empty"><p>No <?= $show === 'open' ? 'open ' : '' ?>reports.</p></div>
  <?php else: ?>
  <ul class="mod-list">
    <?php foreach ($rows as $r): ?>
    <li class="mod-item mod-report status-<?= e($r['status']) ?>">
      <a class="mod-thumb" href="/texture/<?= e($r['pack_id']) ?>" target="_blank" rel="noopener"><?php if ($r['title'] !== null): ?><img src="<?= e($r['thumbnail_path'] ?: '/uploads/' . $r['pack_id'] . '/thumb.png') ?>" alt="" loading="lazy"><?php endif ?></a>
      <div class="mod-info">
        <span class="mod-title"><span class="pill pill-<?= e($r['status']) ?>"><?= e($r['status']) ?></span> <?= e(REPORT_REASONS[$r['reason']] ?? $r['reason']) ?></span>
        <span class="mod-meta">on <a href="/mod/pack/<?= e($r['pack_id']) ?>"><?= e($r['title'] ?? $r['pack_id'] . ' (deleted)') ?></a><?= $r['hidden'] ? ' <em>(hidden)</em>' : '' ?> · by <?= e($r['reporter'] ?? 'guest') ?> · <?= e($ago($r['created_at'])) ?><?= $r['staff'] ? ' · handled by ' . e($r['staff']) : '' ?></span>
        <?php if ($r['details']): ?><p class="mod-text"><?= nl2br(e($r['details'])) ?></p><?php endif ?>
        <?php if ($r['original_url']): ?><p class="mod-text">Original: <a href="<?= e($r['original_url']) ?>" rel="noopener nofollow" target="_blank"><?= e($r['original_url']) ?></a></p><?php endif ?>
        <?php if ($r['staff_notes']): ?><p class="mod-text mod-notes">Staff notes: <?= nl2br(e($r['staff_notes'])) ?></p><?php endif ?>
      </div>
      <form class="mod-actions mod-report-actions" method="post" action="/mod/action">
        <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="back" value="<?= $back ?>"><input type="hidden" name="report" value="<?= (int)$r['id'] ?>"><input type="hidden" name="id" value="<?= e($r['pack_id']) ?>">
        <input type="text" name="notes" placeholder="Staff note (optional)" maxlength="500" aria-label="Staff note">
        <?php if ($r['status'] !== 'closed'): ?>
          <?php if ($r['status'] === 'open'): ?><button class="btn btn-line btn-sm" name="act" value="report_triage">Triage</button><?php endif ?>
          <button class="btn btn-line btn-sm" name="act" value="report_close">Close</button>
          <?php if ($r['title'] !== null && !$r['hidden']): ?><button class="btn btn-red btn-sm" name="act" value="hide">Hide pack</button><?php endif ?>
        <?php else: ?>
          <button class="btn btn-line btn-sm" name="act" value="report_reopen">Reopen</button>
        <?php endif ?>
      </form>
    </li>
    <?php endforeach ?>
  </ul>
  <?php endif ?>

<?php else: ?>
  <form class="mod-search" action="/mod" method="get">
    <input type="hidden" name="tab" value="packs">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by title, artist, uploader or pack ID" aria-label="Search packs">
    <select name="f" aria-label="Filter" data-autosubmit>
      <?php foreach (['all' => 'All', 'live' => 'Live', 'pending' => 'Pending', 'hidden' => 'Hidden', 'unlisted' => 'Unlisted'] as $k => $l): ?><option value="<?= $k ?>" <?= $filter === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach ?>
    </select>
    <button class="btn btn-line btn-sm" type="submit">Search</button>
  </form>
  <div class="table-wrap">
    <table class="mod-table">
      <thead><tr><th></th><th>Title</th><th>Artist</th><th>Uploader</th><th>Type</th><th>Views</th><th>Status</th><th>Uploaded</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r):
        $status = $r['hidden'] ? 'hidden' : ($r['approved'] ? ($r['unlisted'] ? 'unlisted' : 'live') : 'pending'); ?>
        <tr>
          <td><img class="mod-mini" src="<?= $thumb($r) ?>" alt="" loading="lazy"></td>
          <td><a href="/texture/<?= e($r['id']) ?>" target="_blank" rel="noopener"><?= e($r['title'] ?: 'Untitled') ?></a></td>
          <td><?= e($r['artist']) ?></td>
          <td><?= e($r['uploader'] ?? '—') ?></td>
          <td><?= e(kind_label($r['kind'])) ?></td>
          <td><?= num($r['views']) ?></td>
          <td><span class="pill pill-<?= $status ?>"><?= $status ?></span></td>
          <td><?= e(date('j M Y', strtotime((string)$r['created_at']))) ?></td>
          <td><a class="btn btn-line btn-sm" href="/mod/pack/<?= e($r['id']) ?>">Manage</a></td>
        </tr>
      <?php endforeach ?>
      </tbody>
    </table>
  </div>
  <?php if (!$rows): ?><div class="empty"><p>No packs match.</p></div><?php endif ?>
<?php endif ?>
