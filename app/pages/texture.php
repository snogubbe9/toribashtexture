<?php
declare(strict_types=1);

$p = find_pack($m[1]);
if (!$p) not_found();
count_view($p['id']);
$u = current_user();

$st = db()->prepare('SELECT c.id, c.title, EXISTS(SELECT 1 FROM collection_items ci WHERE ci.collection_id = c.id AND ci.pack_id = ?) AS has FROM collections c WHERE c.user_id = ? ORDER BY c.updated_at DESC LIMIT 100');
$st->execute([$p['id'], $u ? $u['id'] : 0]);

page('texture', [
    'myCollections' => $st->fetchAll(),
    'title'    => $p['title'] . ' by ' . $p['artist'],
    'p'        => $p,
    'fav'      => $u ? is_favorite((int)$u['id'], $p['id']) : false,
    'related'  => related_packs($p),
    'artistN'  => artist_pack_count((string)$p['artist']),
    'og'       => ['image' => thumb_url($p), 'description' => kind_label($p['kind']) . ' texture by ' . $p['artist'] . ' — preview it in 3D on Toribash Texture.'],
    'viewer'   => true,
    'nav'      => 'browse',
]);
