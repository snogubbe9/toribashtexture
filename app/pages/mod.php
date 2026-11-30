<?php
declare(strict_types=1);

// /mod            Mod CP (tabs: queue, reports, packs)
// POST /mod/action  pack + report actions
// /mod/pack/<id>  edit a pack
$me = require_staff();
$pdo = db();

// ---------------------------------------------------------------- actions
if ($path === '/mod/action' && $method === 'POST') {
    check_csrf();
    $act = (string)($_POST['act'] ?? '');
    $id = clean_id($_POST['id'] ?? '');
    $back = (string)($_POST['back'] ?? '/mod');
    if (!str_starts_with($back, '/') || str_starts_with($back, '//')) $back = '/mod';

    if (str_starts_with($act, 'report_')) {
        $rid = (int)($_POST['report'] ?? 0);
        $notes = mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 2000);
        $status = ['report_triage' => 'triaged', 'report_close' => 'closed', 'report_reopen' => 'open'][$act] ?? null;
        if ($status && $rid) {
            $pdo->prepare("UPDATE reports SET status = ?, staff_id = ?, staff_notes = COALESCE(NULLIF(?, ''), staff_notes),
                           triaged_at = IF(? = 'triaged', NOW(), triaged_at), closed_at = IF(? = 'closed', NOW(), NULL) WHERE id = ?")
                ->execute([$status, $me['id'], $notes, $status, $status, $rid]);
            log_action((int)$me['id'], 'report_' . $status, (string)$rid, $notes ?: null);
            flash('Report #' . $rid . ' marked ' . $status . '.');
        }
        redirect($back);
    }

    $st = $pdo->prepare('SELECT id, title, artist, approved, hidden, thumbnail_path FROM texture_packs WHERE id = ?');
    $st->execute([$id]);
    $p = $st->fetch() ?: null;
    if (!$p) { flash('That pack no longer exists.', 'err'); redirect($back); }
    $title = $p['title'] ?: $id;

    switch ($act) {
        case 'approve':
            $pdo->prepare('UPDATE texture_packs SET approved = 1, hidden = 0 WHERE id = ?')->execute([$id]);
            flash("“{$title}” approved — it's live in the gallery.");
            discord_post('submissions', '✅ **New texture**', ['title' => $title, 'url' => site_link('/texture/' . $id),
                'fields' => [['name' => 'Artist', 'value' => $p['artist'] ?: '—', 'inline' => true]],
                'thumbnail' => $p['thumbnail_path'] ? ['url' => site_link($p['thumbnail_path'])] : null]);
            break;
        case 'hide':
            $pdo->prepare('UPDATE texture_packs SET hidden = 1 WHERE id = ?')->execute([$id]);
            flash("“{$title}” hidden. Only staff and the uploader can see it.");
            break;
        case 'unhide':
            $pdo->prepare('UPDATE texture_packs SET hidden = 0 WHERE id = ?')->execute([$id]);
            flash("“{$title}” is visible again.");
            break;
        case 'unapprove':
            $pdo->prepare('UPDATE texture_packs SET approved = 0 WHERE id = ?')->execute([$id]);
            flash("“{$title}” moved back to the queue.");
            break;
        case 'delete':
            if (($_POST['confirm'] ?? '') !== $id) { flash('Type the pack ID to confirm deleting it.', 'err'); redirect($back); }
            delete_pack($id);
            flash("“{$title}” deleted permanently.");
            break;
        default:
            flash('Unknown action.', 'err');
            redirect($back);
    }
    log_action((int)$me['id'], 'mod_' . $act, $id, 'title=' . $title);
    redirect($back);
}

// ---------------------------------------------------------------- edit a pack
if (preg_match('#^/mod/pack/([A-Za-z0-9_-]{4,32})$#', $path, $mm)) {
    $st = $pdo->prepare('SELECT p.*, u.username AS uploader FROM texture_packs p LEFT JOIN users u ON u.id = p.author_id WHERE p.id = ?');
    $st->execute([$mm[1]]);
    $p = $st->fetch() ?: not_found();
    $errors = [];
    if ($method === 'POST') {
        check_csrf();
        $title = trim((string)($_POST['title'] ?? ''));
        $artist = trim((string)($_POST['artist'] ?? ''));
        $kind = isset(KINDS[$_POST['kind'] ?? '']) ? $_POST['kind'] : $p['kind'];
        $tags = array_values(array_unique(array_filter(array_map(fn($t) => mb_strtolower(trim($t)), explode(',', (string)($_POST['tags'] ?? ''))), fn($t) => $t !== '' && mb_strlen($t) <= 24)));
        if ($title === '' || mb_strlen($title) > 100) $errors[] = 'Title is required (max 100 characters).';
        if ($artist === '' || mb_strlen($artist) > 100) $errors[] = 'Artist is required (max 100 characters).';
        if (!$errors) {
            $pdo->prepare('UPDATE texture_packs SET title = ?, artist = ?, kind = ?, tags_json = ?, unlisted = ? WHERE id = ?')
                ->execute([$title, $artist, $kind, $tags ? json_encode(array_slice($tags, 0, 10), JSON_UNESCAPED_UNICODE) : null, empty($_POST['unlisted']) ? 0 : 1, $p['id']]);
            log_action((int)$me['id'], 'mod_edit', $p['id'], 'title=' . $title);
            flash('Saved changes to “' . $title . '”.');
            redirect('/mod/pack/' . $p['id']);
        }
        $p = array_merge($p, ['title' => $title, 'artist' => $artist, 'kind' => $kind]);
    }
    $p['tags'] = json_decode((string)$p['tags_json'], true) ?: [];
    $st = $pdo->prepare('SELECT r.*, u.username AS reporter FROM reports r LEFT JOIN users u ON u.id = r.reporter_id WHERE r.pack_id = ? ORDER BY r.created_at DESC');
    $st->execute([$p['id']]);
    $st2 = $pdo->prepare('SELECT a.created_at, a.action, a.details, u.username FROM mod_actions a LEFT JOIN users u ON u.id = a.actor_id WHERE a.target = ? ORDER BY a.id DESC LIMIT 20');
    $st2->execute([$p['id']]);
    page('mod-pack', ['title' => 'Edit ' . ($p['title'] ?: $p['id']) . ' · Mod CP', 'p' => $p, 'errors' => $errors,
        'reports' => $st->fetchAll(), 'history' => $st2->fetchAll(), 'nav' => '', 'flash' => flash()]);
}

// ---------------------------------------------------------------- dashboard
$tab = in_array($_GET['tab'] ?? '', ['queue', 'reports', 'packs'], true) ? $_GET['tab'] : 'queue';
$vars = ['title' => 'Mod CP', 'tab' => $tab, 'nav' => '', 'flash' => flash(),
         'counts' => ['queue' => pending_count(), 'reports' => open_report_count()]];

if ($tab === 'queue') {
    $vars['rows'] = $pdo->query("SELECT p.id, p.title, p.artist, p.kind, p.thumbnail_path, p.textures_json, p.created_at, u.username AS uploader, u.role
        FROM texture_packs p LEFT JOIN users u ON u.id = p.author_id
        WHERE p.approved = 0 AND COALESCE(p.hidden,0) = 0 ORDER BY p.created_at ASC LIMIT 100")->fetchAll();
} elseif ($tab === 'reports') {
    $show = ($_GET['show'] ?? 'open') === 'all' ? 'all' : 'open';
    $vars['show'] = $show;
    $vars['rows'] = $pdo->query("SELECT r.*, p.title, p.artist, p.thumbnail_path, p.hidden, u.username AS reporter, s.username AS staff
        FROM reports r LEFT JOIN texture_packs p ON p.id = r.pack_id LEFT JOIN users u ON u.id = r.reporter_id LEFT JOIN users s ON s.id = r.staff_id
        " . ($show === 'open' ? "WHERE r.status <> 'closed'" : '') . " ORDER BY r.status = 'closed', r.created_at DESC LIMIT 200")->fetchAll();
} else {
    $q = trim(mb_substr((string)($_GET['q'] ?? ''), 0, 80));
    $filter = in_array($_GET['f'] ?? '', ['all', 'live', 'pending', 'hidden', 'unlisted'], true) ? $_GET['f'] : 'all';
    $where = ['1=1']; $args = [];
    if ($q !== '') { $where[] = '(p.id = ? OR p.title LIKE ? OR p.artist LIKE ? OR u.username LIKE ?)'; $like = '%' . $q . '%'; array_push($args, $q, $like, $like, $like); }
    $where[] = match ($filter) {
        'live' => 'p.approved = 1 AND COALESCE(p.hidden,0) = 0 AND COALESCE(p.unlisted,0) = 0',
        'pending' => 'p.approved = 0', 'hidden' => 'p.hidden = 1', 'unlisted' => 'p.unlisted = 1', default => '1=1' };
    $st = $pdo->prepare("SELECT p.id, p.title, p.artist, p.kind, p.views, p.approved, p.hidden, p.unlisted, p.thumbnail_path, p.created_at, u.username AS uploader
        FROM texture_packs p LEFT JOIN users u ON u.id = p.author_id WHERE " . implode(' AND ', $where) . " ORDER BY p.created_at DESC LIMIT 120");
    $st->execute($args);
    $vars += ['rows' => $st->fetchAll(), 'q' => $q, 'filter' => $filter];
}
page('mod', $vars);
