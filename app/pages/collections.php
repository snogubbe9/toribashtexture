<?php
declare(strict_types=1);

// /collections (browse + create) · /collection/<id> (view + edit) · POST /collection-item (from a texture page)
$me = current_user();
$pdo = db();
const COLLECTION_LIMIT = 100;

$read = fn() => ['title' => post_str('title', 121), 'description' => post_str('description', 1000), 'is_public' => empty($_POST['is_public']) ? 0 : 1];
$check = fn(array $f) => $f['title'] === '' || mb_strlen($f['title']) > 120 ? 'Give the collection a title (max 120 characters).' : null;

// ---------------------------------------------------------------- add / remove a texture
if ($path === '/collection-item') {
    if ($method !== 'POST') not_found();
    $me ??= require_login();
    check_csrf();
    $pack = find_pack(post_str('pack')) ?? not_found();
    $back = '/texture/' . $pack['id'];
    $c = find_collection((int)post_str('collection'));
    if (!$c || !$c['mine']) not_found();
    if (post_str('do') === 'remove') {
        $pdo->prepare('DELETE FROM collection_items WHERE collection_id = ? AND pack_id = ?')->execute([$c['id'], $pack['id']]);
        flash('Removed from “' . $c['title'] . '”.');
    } else {
        $pdo->prepare('INSERT IGNORE INTO collection_items (collection_id, pack_id, position) VALUES (?, ?, 0)')->execute([$c['id'], $pack['id']]);
        flash('Added to “' . $c['title'] . '”.');
    }
    $pdo->prepare('UPDATE collections SET updated_at = NOW() WHERE id = ?')->execute([$c['id']]);
    redirect(post_str('back') === 'collection' ? '/collection/' . $c['id'] : $back);
}

// ---------------------------------------------------------------- one collection
if (preg_match('#^/collection/(\d{1,9})$#', $path, $mm)) {
    $c = find_collection((int)$mm[1]) ?? not_found();
    $error = null;
    if ($method === 'POST') {
        if (!$c['mine'] && !is_staff($me)) not_found();
        check_csrf();
        if (post_str('do') === 'delete') {
            $pdo->prepare('DELETE FROM collection_items WHERE collection_id = ?')->execute([$c['id']]);
            $pdo->prepare('DELETE FROM collections WHERE id = ?')->execute([$c['id']]);
            log_action((int)$me['id'], 'collection_delete', (string)$c['id'], $c['title']);
            flash('“' . $c['title'] . '” was deleted.');
            redirect('/collections');
        }
        if (!$c['mine']) not_found();
        $f = $read();
        if (!($error = $check($f))) {
            $pdo->prepare('UPDATE collections SET title = ?, description = ?, is_public = ? WHERE id = ?')->execute([$f['title'], $f['description'] ?: null, $f['is_public'], $c['id']]);
            flash('Collection saved.');
            redirect('/collection/' . $c['id']);
        }
        $c = array_merge($c, $f);
    }
    $n = page_no();
    [$packs, $total] = query_packs('collection_items ci JOIN texture_packs p ON p.id = ci.pack_id', 'ci.collection_id = ? AND ' . public_where(), [$c['id']], 'ci.position, ci.added_at DESC', $n);
    page('collection', ['title' => $c['title'], 'c' => $c, 'packs' => $packs, 'total' => $total, 'pageNo' => $n, 'error' => $error, 'staff' => is_staff($me),
        'og' => ['image' => $packs ? thumb_url($packs[0]) : null, 'description' => 'A collection of Toribash textures by ' . $c['username']], 'nav' => 'collections'], $error ? 422 : 200);
}

// ---------------------------------------------------------------- list + create
$error = null;
$form = ['title' => '', 'description' => '', 'is_public' => 1];
if ($method === 'POST') {
    $me ??= require_login();
    check_csrf();
    $form = $read();
    $error = $check($form);
    $st = $pdo->prepare('SELECT COUNT(*) FROM collections WHERE user_id = ?');
    $st->execute([$me['id']]);
    if (!$error && (int)$st->fetchColumn() >= COLLECTION_LIMIT) $error = 'You have reached the limit of ' . COLLECTION_LIMIT . ' collections.';
    if (!$error) {
        $pdo->prepare('INSERT INTO collections (user_id, title, description, is_public) VALUES (?,?,?,?)')->execute([$me['id'], $form['title'], $form['description'] ?: null, $form['is_public']]);
        $cid = (int)$pdo->lastInsertId();
        log_action((int)$me['id'], 'collection_create', (string)$cid, $form['title']);
        $pack = post_str('pack') !== '' ? find_pack(post_str('pack')) : null;
        if ($pack) $pdo->prepare('INSERT IGNORE INTO collection_items (collection_id, pack_id, position) VALUES (?, ?, 0)')->execute([$cid, $pack['id']]);
        flash('Collection created.');
        redirect('/collection/' . $cid);
    }
}
page('collections', ['title' => 'Collections', 'me' => $me, 'form' => $form, 'error' => $error, 'nav' => 'collections',
    'mine' => $me ? list_collections('c.user_id = ?', [$me['id']], COLLECTION_LIMIT) : [],
    'public' => array_values(array_filter(list_collections('c.is_public = 1' . ($me ? ' AND c.user_id <> ' . (int)$me['id'] : ''), [], 120), fn($c) => (int)$c['n'] > 0))], $error ? 422 : 200);
