<?php
declare(strict_types=1);

// /u/<name>
$user = find_user(mb_substr($m[1], 0, 50)) ?? not_found();
$me = current_user();
$mine = $me && (int)$me['id'] === (int)$user['id'];
$n = page_no();
$args = [$user['id'], $user['username']];
$where = '(p.author_id = ? OR p.artist = ?) AND ' . public_where();
[$packs, $total] = query_packs('texture_packs p', $where, $args, 'p.created_at DESC', $n);
$st = db()->prepare("SELECT COALESCE(SUM(p.views), 0) FROM texture_packs p WHERE $where");
$st->execute($args);
page('profile', ['title' => $user['username'], 'user' => $user, 'mine' => $mine, 'packs' => $packs, 'total' => $total, 'pageNo' => $n, 'views' => (int)$st->fetchColumn(),
    'links' => profile_links($user['links_json']), 'collections' => list_collections('c.user_id = ?' . ($mine ? '' : ' AND c.is_public = 1'), [$user['id']], 12),
    'og' => ['image' => $user['avatar_url'] ?: null, 'description' => 'Toribash textures by ' . $user['username']], 'nav' => 'artists']);
