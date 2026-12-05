<?php
declare(strict_types=1);

// /my-uploads · /my-uploads/<id>
$u = require_login();

if (preg_match('#^/my-uploads/([A-Za-z0-9_-]{4,32})$#', $path, $mm)) {
    $p = own_pack($mm[1], (int)$u['id']);
    $error = null;
    if ($method === 'POST') {
        check_csrf();
        if (post_str('do') === 'delete') {
            if (post_str('confirm') !== $p['id']) $error = 'Type the texture ID exactly to delete it.';
            else {
                delete_pack($p['id']);
                log_action((int)$u['id'], 'pack_delete_own', $p['id'], 'title=' . $p['title']);
                flash('“' . $p['title'] . '” was deleted.');
                redirect('/my-uploads');
            }
        } else {
            $title = post_str('title', 101);
            $artist = post_str('artist', 101);
            $hex = fn(string $k, $old) => preg_match('/^#[0-9a-f]{6}$/i', post_str($k)) ? strtolower(post_str($k)) : $old;
            $bg = in_array(post_str('bg'), PACK_BACKGROUNDS, true) ? post_str('bg') : ($p['bg'] ?? 'studio');
            $tags = clean_tags(post_str('tags', 400));
            if ($title === '' || mb_strlen($title) > 100) $error = 'Title is required (max 100 characters).';
            elseif ($artist === '' || mb_strlen($artist) > 100) $error = 'Artist is required (max 100 characters).';
            else {
                db()->prepare('UPDATE texture_packs SET title = ?, artist = ?, tags_json = ?, unlisted = ?, body_color = ?, joint_color = ?, bg = ? WHERE id = ?')
                    ->execute([$title, $artist, $tags ? json_encode($tags, JSON_UNESCAPED_UNICODE) : null, empty($_POST['unlisted']) ? 0 : 1, $hex('body_color', $p['body_color']), $hex('joint_color', $p['joint_color']), $bg, $p['id']]);
                log_action((int)$u['id'], 'pack_update', $p['id'], 'title=' . $title);
                flash('Saved.');
                redirect('/my-uploads/' . $p['id']);
            }
            $p = array_merge($p, ['title' => $title, 'artist' => $artist]);
        }
    }
    $p['tags'] = json_decode((string)$p['tags_json'], true) ?: [];
    page('my-upload', ['title' => 'Edit ' . ($p['title'] ?: 'texture'), 'p' => $p, 'error' => $error, 'nav' => ''], $error ? 422 : 200);
}

$n = page_no();
[$packs, $total] = query_packs('texture_packs p', 'p.author_id = ?', [$u['id']], 'p.created_at DESC', $n, PER_PAGE,
    ', p.approved, p.hidden, p.unlisted, (SELECT COUNT(*) FROM favorites f WHERE f.pack_id = p.id) AS favs');
page('my-uploads', ['title' => 'My uploads', 'packs' => $packs, 'total' => $total, 'pageNo' => $n, 'nav' => '']);
