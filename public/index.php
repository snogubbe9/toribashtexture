<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

set_exception_handler(function (Throwable $e) {
    error_log('[tbt] ' . $e);
    http_response_code(500);
    echo 'Something went wrong. Please try again in a moment.';
});

start_session();

$method = $_SERVER['REQUEST_METHOD'];
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$path = '/' . trim($path, '/');

// ------------------------------------------------------------ old URLs
// Forum embeds and old share links must keep working.
$legacyId = clean_id($_GET['tid'] ?? $_GET['id'] ?? '');
if (in_array($path, ['/embed.php', '/preview.php', '/index-embed.html'], true)) {
    $legacyId !== '' ? redirect('/t/' . $legacyId, 301) : redirect('/', 301);
}
if (($path === '/' || $path === '/index.html') && isset($_GET['tid']) && $legacyId !== '') {
    redirect('/texture/' . $legacyId, 301);
}
$oldPages = ['/index.html' => '/', '/login.html' => '/login', '/register.html' => '/register',
             '/upload.html' => '/upload', '/favorites.html' => '/favorites', '/my_uploads.html' => '/my-uploads',
             '/collections.html' => '/collections', '/profile.html' => '/settings'];
if (isset($oldPages[$path])) redirect($oldPages[$path], 301);
if ($path === '/artist.html' && !empty($_GET['name'])) redirect(url('/', ['artist' => $_GET['name']]), 301);

// ------------------------------------------------------------ routes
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
if ($path === '/login') {
    require __DIR__ . '/../app/pages/login.php';
}
if ($path === '/logout' && $method === 'POST') {
    check_csrf();
    if (!empty($_COOKIE[REMEMBER_COOKIE]) && str_contains($_COOKIE[REMEMBER_COOKIE], ':')) {
        $sel = clean_id(explode(':', $_COOKIE[REMEMBER_COOKIE], 2)[0]);
        db()->prepare('DELETE FROM auth_tokens WHERE selector = ?')->execute([$sel]);
        set_cookie(REMEMBER_COOKIE, '', 1);
    }
    $_SESSION = [];
    session_regenerate_id(true);
    redirect('/');
}
if ($path === '/api/favorite' && $method === 'POST') {
    check_csrf();
    $u = current_user() ?? json_out(['error' => 'login'], 401);
    $id = clean_id($_POST['id'] ?? '');
    find_pack($id) ?? json_out(['error' => 'not found'], 404);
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

// Pages from later phases: friendly placeholder instead of a 404.
$soon = ['/register' => 'Create account', '/forgot-password' => 'Reset password',
         '/favorites' => 'Favorites', '/my-uploads' => 'My uploads', '/collections' => 'Collections',
         '/settings' => 'Settings', '/artists' => 'Artists', '/hall-of-fame' => 'Hall of Fame',
         '/rules' => 'Rules', '/admin' => 'Admin CP'];
if (isset($soon[$path])) {
    page('soon', ['title' => $soon[$path]]);
}

not_found();
