<?php
declare(strict_types=1);

$u = require_login();
$n = page_no();
[$packs, $total] = query_packs('favorites f JOIN texture_packs p ON p.id = f.pack_id', 'f.user_id = ? AND p.approved = 1 AND COALESCE(p.hidden,0) = 0', [$u['id']], 'f.created_at DESC', $n);
page('pack-list', ['title' => 'Favorites', 'sub' => num($total) . ' saved ' . ($total === 1 ? 'texture' : 'textures'), 'packs' => $packs, 'total' => $total, 'pageNo' => $n,
    'emptyText' => 'You haven’t favorited any textures yet.', 'nav' => '']);
