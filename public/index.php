<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

set_exception_handler(function (Throwable $e) {
    error_log('[tbt] ' . $e);
    http_response_code(500);
    echo 'Something went wrong. Please try again in a moment.';
});

// Thumbnails, avatars and the model straight from storage, before any session work
serve_public_file(rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)));

start_session();

$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'HEAD') $method = 'GET';   // PHP drops the body itself
security_headers();
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$path = '/' . trim($path, '/');

// ------------------------------------------------------------ old URLs
// Forum embeds and old share links must keep working.
$legacyId = clean_id(is_string($_GET['tid'] ?? $_GET['id'] ?? '') ? ($_GET['tid'] ?? $_GET['id'] ?? '') : '');
if (in_array($path, ['/embed.php', '/preview.php', '/index-embed.html'], true)) {
    $legacyId !== '' ? redirect('/t/' . $legacyId, 301) : redirect('/', 301);
}
if (($path === '/' || $path === '/index.html') && isset($_GET['tid']) && $legacyId !== '') {
    redirect('/texture/' . $legacyId, 301);
}
$oldPages = ['/index.html' => '/', '/login.html' => '/login', '/register.html' => '/register',
             '/upload.html' => '/upload', '/favorites.html' => '/favorites', '/my_uploads.html' => '/my-uploads',
             '/collections.html' => '/collections', '/profile.html' => '/settings',
             '/forgot_password.html' => '/forgot-password', '/resend_verification.html' => '/verify-email'];
// emailed links from the old site: same token format
$oldLinks = ['/verify_email.html' => '/verify-email', '/reset_password.html' => '/reset-password'];
if (isset($oldLinks[$path])) redirect(url($oldLinks[$path], ['uid' => (int)($_GET['uid'] ?? 0), 'token' => clean_id($_GET['token'] ?? '')]));
if (isset($oldPages[$path])) redirect($oldPages[$path], 301);
if ($path === '/artist.html') { $who = get_str('u') ?: (get_str('username') ?: get_str('name')); redirect($who === '' ? '/artists' : ($who === 'me' ? '/settings' : artist_url($who)), 301); }
if ($path === '/collection.html') redirect(get_str('id') !== '' ? '/collection/' . (int)get_str('id') : '/collections', 301);
if ($path === '/t' && $legacyId !== '') redirect('/t/' . $legacyId, 301);
if (in_array($path, ['/admin.html', '/mod.html'], true)) redirect(substr($path, 0, -5), 301);
if ($path === '/viewer.html') redirect($legacyId !== '' ? '/texture/' . $legacyId : '/', 301);

// ------------------------------------------------------------ routes
if ($method === 'POST' && no_database()) {
    if (str_starts_with($path, '/api/')) json_out(['ok' => false, 'error' => 'This test version has no database yet.'], 503);
    page('no-database', ['title' => 'No database yet'], 503);
}
if ($path === '/' && $method === 'GET') {
    require __DIR__ . '/../app/pages/home.php';
}
if (preg_match('#^/texture/([A-Za-z0-9_-]{4,32})$#', $path, $m)) {
    require __DIR__ . '/../app/pages/texture.php';
}
if (preg_match('#^/t/([A-Za-z0-9_-]{4,32})$#', $path, $m)) {
    require __DIR__ . '/../app/pages/embed.php';
}
if (preg_match('#^/tex/([A-Za-z0-9_-]{4,32})/([A-Za-z0-9_-]{1,40})$#', $path, $m) && $method === 'GET') {
    serve_texture($m[1], $m[2]);
}
if ($path === '/paint' && $method === 'GET') {
    page('paint', ['title' => 'Paint Studio', 'nav' => 'paint', 'painter' => true, 'full' => true,
                   'og' => ['description' => 'Paint your own Toribash textures straight onto the tori, in 3D and 2D.']]);
}
if ($path === '/upload' && $method === 'GET') {
    require __DIR__ . '/../app/pages/upload.php';
}
if ($path === '/api/upload' && $method === 'POST') {
    require __DIR__ . '/../app/pages/api-upload.php';
}
if ($path === '/mod' || str_starts_with($path, '/mod/')) {
    require __DIR__ . '/../app/pages/mod.php';
}
if (preg_match('#^/report/([A-Za-z0-9_-]{4,32})$#', $path, $m)) {
    require __DIR__ . '/../app/pages/report.php';
}
// Toribash accounts: signing in, signing up and passwords are the forum's job
if (tb_enabled()) {
    if ($path === '/login') require __DIR__ . '/../app/pages/toribash-login.php';
    if ($path === '/register') redirect((string)config('toribash.register_url', 'https://forum.toribash.com/register.php'));
    if (in_array($path, ['/forgot-password', '/reset-password', '/verify-email', '/confirm-email'], true)) redirect('/login');
}
if ($path === '/login') {
    require __DIR__ . '/../app/pages/login.php';
}
if (in_array($path, ['/register', '/verify-email', '/forgot-password', '/reset-password'], true)) {
    require __DIR__ . '/../app/pages' . $path . '.php';
}
$pages = ['/favorites' => 'favorites', '/settings' => 'settings', '/confirm-email' => 'settings', '/hall-of-fame' => 'hall-of-fame', '/artists' => 'artists',
          '/collections' => 'collections', '/collection-item' => 'collections'];
if (isset($pages[$path])) require __DIR__ . '/../app/pages/' . $pages[$path] . '.php';
if ($path === '/my-uploads' || str_starts_with($path, '/my-uploads/')) require __DIR__ . '/../app/pages/my-uploads.php';
if (str_starts_with($path, '/collection/')) require __DIR__ . '/../app/pages/collections.php';
if ($path === '/admin' || str_starts_with($path, '/admin/')) require __DIR__ . '/../app/pages/admin.php';
if (preg_match('#^/u/([^/]{1,60})$#u', $path, $m) && $method === 'GET') require __DIR__ . '/../app/pages/profile.php';
if ($path === '/rules' && $method === 'GET') page('rules', ['title' => 'Rules']);
if ($path === '/privacy' && $method === 'GET') page('privacy', ['title' => 'Privacy']);
if ($path === '/sitemap.xml' || $path === '/robots.txt') require __DIR__ . '/../app/pages/seo.php';
if ($path === '/logout' && $method === 'POST') {
    check_csrf();
    if (!empty($_COOKIE[REMEMBER_COOKIE]) && str_contains($_COOKIE[REMEMBER_COOKIE], ':')) {
        $sel = clean_id(explode(':', $_COOKIE[REMEMBER_COOKIE], 2)[0]);
        db()->prepare('DELETE FROM auth_tokens WHERE selector = ?')->execute([$sel]);
        set_cookie(REMEMBER_COOKIE, '', 1);
    }
    $out = tb_enabled() ? tb_logout_url() : '/';
    $_SESSION = [];
    session_regenerate_id(true);
    redirect($out);
}
if ($path === '/api/favorite' && $method === 'POST') {
    check_csrf();
    $u = current_user();
    if (!$u) json_out(['error' => 'login'], 401);
    $id = clean_id($_POST['id'] ?? '');
    if (!find_pack($id)) json_out(['error' => 'not found'], 404);
    if (is_favorite((int)$u['id'], $id)) {
        db()->prepare('DELETE FROM favorites WHERE user_id = ? AND pack_id = ?')->execute([$u['id'], $id]);
        $on = false;
    } else {
        db()->prepare('INSERT IGNORE INTO favorites (user_id, pack_id) VALUES (?, ?)')->execute([$u['id'], $id]);
        $on = true;
    }
    $st = db()->prepare('SELECT COUNT(*) FROM favorites WHERE pack_id = ?');
    $st->execute([$id]);
    json_out(['ok' => true, 'favorite' => $on, 'count' => (int)$st->fetchColumn()]);
}

not_found();
