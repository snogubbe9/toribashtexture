<?php
declare(strict_types=1);

$q = get_str('q', 60);
$sort = ($_GET['sort'] ?? '') === 'views' ? 'views' : (($_GET['sort'] ?? '') === 'name' ? 'name' : 'uploads');
$n = page_no();
$per = 48;
$where = public_where() . " AND p.artist IS NOT NULL AND p.artist <> ''";
$args = [];
if ($q !== '') { $where .= ' AND p.artist LIKE ?'; $args[] = like($q); }
$st = db()->prepare("SELECT COUNT(DISTINCT p.artist) FROM texture_packs p WHERE $where");
$st->execute($args);
$total = (int)$st->fetchColumn();
$order = ['uploads' => 'n DESC, v DESC', 'views' => 'v DESC', 'name' => 'artist ASC'][$sort];
$off = ($n - 1) * $per;
$st = db()->prepare("SELECT a.artist, a.n, a.v, u.username, pr.avatar_url,
        (SELECT x.thumbnail_path FROM texture_packs x WHERE x.artist = a.artist AND " . public_where('x') . " ORDER BY x.views DESC LIMIT 1) AS thumb
    FROM (SELECT MIN(p.artist) AS artist, COUNT(*) AS n, SUM(p.views) AS v FROM texture_packs p WHERE $where GROUP BY p.artist ORDER BY $order LIMIT $per OFFSET $off) a
    LEFT JOIN users u ON u.username = a.artist LEFT JOIN user_profiles pr ON pr.user_id = u.id ORDER BY $order");
$st->execute($args);
page('artists', ['title' => 'Artists', 'rows' => $st->fetchAll(), 'total' => $total, 'pageNo' => $n, 'per' => $per, 'q' => $q, 'sort' => $sort, 'nav' => 'artists']);
