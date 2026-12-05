<?php
declare(strict_types=1);

$f = [
    'q'      => get_str('q', 80),
    'kind'   => isset(KINDS[get_str('type')]) ? get_str('type') : '',
    'sort'   => isset(SORTS[get_str('sort')]) ? get_str('sort') : 'new',
    'artist' => get_str('artist', 100),
];
$pageNo = page_no();
[$packs, $total] = list_packs($f, $pageNo);
$hasMore = $pageNo * PER_PAGE < $total;

// "Load more" fetches just the next batch of cards.
if (isset($_GET['partial'])) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Has-More: ' . ($hasMore ? '1' : '0'));
    foreach ($packs as $p) echo render('card', ['p' => $p]);
    exit;
}

$filtered = $f['q'] !== '' || $f['kind'] !== '' || $f['artist'] !== '' || $pageNo > 1;
page('home', [
    'title'    => $f['artist'] !== '' ? $f['artist'] . ' — textures' : ($f['q'] !== '' ? 'Search: ' . $f['q'] : null),
    'f'        => $f,
    'packs'    => $packs,
    'total'    => $total,
    'pageNo'   => $pageNo,
    'hasMore'  => $hasMore,
    'filtered' => $filtered,
    'fame'     => $filtered ? [] : hall_of_fame(6),
    'stats'    => site_stats(),
    'counts'   => kind_counts(),
    'nav'      => 'browse',
]);
