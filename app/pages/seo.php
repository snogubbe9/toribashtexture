<?php
declare(strict_types=1);

// /robots.txt · /sitemap.xml. Test addresses (new., dev., staging.) stay out of search engines.
$site = rtrim((string)config('site_url', ''), '/');
$test = (bool)preg_match('#//(new|dev|test|staging)\\.#', $site);
if ($path === '/robots.txt') {
    header('Content-Type: text/plain; charset=utf-8');
    echo $test ? "User-agent: *\nDisallow: /\n" : "User-agent: *\nDisallow: /tex/\nDisallow: /t/\nDisallow: /login\nDisallow: /settings\nDisallow: /report/\nDisallow: /mod\nDisallow: /admin\n\nSitemap: $site/sitemap.xml\n";
    exit;
}
if ($test) not_found();
header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n", '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
$add = function (string $p, ?string $mod = null) use ($site) { echo '<url><loc>', e($site . $p), '</loc>', $mod ? '<lastmod>' . e($mod) . '</lastmod>' : '', "</url>\n"; };
foreach (['/', '/hall-of-fame', '/artists', '/collections', '/paint', '/rules', '/privacy'] as $p) $add($p);
foreach (db()->query('SELECT p.id, p.created_at FROM texture_packs p WHERE ' . public_where() . ' ORDER BY p.created_at DESC LIMIT 20000') as $r) $add('/texture/' . $r['id'], date('Y-m-d', strtotime((string)$r['created_at'])));
echo '</urlset>';
exit;
