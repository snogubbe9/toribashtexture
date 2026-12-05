<?php
declare(strict_types=1);

$by = in_array($_GET['by'] ?? '', ['views', 'favorites'], true) ? $_GET['by'] : 'recent';
$n = page_no();
$from = 'texture_packs p';
$where = public_where();
if ($by === 'recent') [$packs, $total] = query_packs($from, $where . ' AND p.created_at >= NOW() - INTERVAL 14 DAY', [], 'p.views DESC, p.created_at DESC', $n);
elseif ($by === 'views') [$packs, $total] = query_packs($from, $where, [], 'p.views DESC, p.created_at DESC', $n);
else [$packs, $total] = query_packs($from, $where, [], 'favs DESC, p.views DESC', $n, PER_PAGE, ', (SELECT COUNT(*) FROM favorites f WHERE f.pack_id = p.id) AS favs');
$total = min($total, 120);   // it's a hall of fame, not the whole gallery
if (($n - 1) * PER_PAGE >= $total && $n > 1) not_found();

page('pack-list', ['title' => 'Hall of Fame', 'packs' => $packs, 'total' => $total, 'pageNo' => $n, 'ranked' => true, 'nav' => 'hof',
    'sub' => ['recent' => 'Most viewed uploads of the last 14 days', 'views' => 'Most viewed of all time', 'favorites' => 'Most favorited of all time'][$by],
    'tabs' => [['/hall-of-fame', 'Last 14 days', $by === 'recent'], ['/hall-of-fame?by=views', 'Most viewed', $by === 'views'], ['/hall-of-fame?by=favorites', 'Most favorited', $by === 'favorites']],
    'emptyText' => 'No uploads in the last 14 days.']);
