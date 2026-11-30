<?php
declare(strict_types=1);

$p = find_pack($m[1]) ?? not_found();
count_view($p['id']);
$u = current_user();

page('texture', [
    'title'    => $p['title'] . ' by ' . $p['artist'],
    'p'        => $p,
    'fav'      => $u ? is_favorite((int)$u['id'], $p['id']) : false,
    'related'  => related_packs($p),
    'artistN'  => artist_pack_count((string)$p['artist']),
    'og'       => ['image' => thumb_url($p), 'description' => kind_label($p['kind']) . ' texture by ' . $p['artist'] . ' — preview it in 3D on Toribash Texture.'],
    'viewer'   => true,
    'nav'      => 'browse',
]);
