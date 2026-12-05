<?php
declare(strict_types=1);

// What does this server have, and what is missing? Used by cli/check.php and Admin CP → Server.

/** List of [level ok|warn|bad, name, text] */
function server_check(bool $web = true): array {
    $out = [];
    $add = function (string $level, string $name, string $text) use (&$out) { $out[] = [$level, $name, $text]; };
    $add(PHP_VERSION_ID >= 80200 ? 'ok' : (PHP_VERSION_ID >= 70400 ? 'warn' : 'bad'), 'PHP', PHP_VERSION . (PHP_VERSION_ID < 80200 ? ' — works, but no longer gets security fixes' : ''));
    foreach (['pdo_mysql' => 'the database', 'openssl' => 'texture encryption', 'fileinfo' => 'upload checks', 'zlib' => 'picture checks'] as $x => $why) {
        $add(extension_loaded($x) ? 'ok' : 'bad', $x, extension_loaded($x) ? 'installed' : 'missing — needed for ' . $why);
    }
    $add(extension_loaded('mbstring') ? 'ok' : 'warn', 'mbstring', extension_loaded('mbstring') ? 'installed' : 'missing — using the built-in stand-in');
    $add(has_gd() ? 'ok' : 'warn', 'GD', has_gd() ? 'installed' : 'missing — thumbnails use the strict PNG check, avatars must be PNG up to 512 px');
    $add(extension_loaded('curl') ? 'ok' : 'warn', 'curl', extension_loaded('curl') ? 'installed' : 'missing — Discord messages are skipped');
    if ($web) {
        $bytes = function (string $v): int { return (int)$v * ([ 'k' => 1024, 'm' => 1048576, 'g' => 1073741824 ][strtolower((string)substr(trim($v), -1))] ?? 1); };
        $post = $bytes((string)ini_get('post_max_size')); $file = $bytes((string)ini_get('upload_max_filesize')); $n = (int)ini_get('max_file_uploads');
        $want = (int)config('max_upload_bytes', 20971520);
        $add($post === 0 || $post >= 100 * 1048576 ? 'ok' : 'warn', 'post_max_size', ini_get('post_max_size') . ($post && $post < 100 * 1048576 ? ' — large sets need about 400M' : ''));
        $add($file >= $want ? 'ok' : 'warn', 'upload_max_filesize', ini_get('upload_max_filesize') . ($file < $want ? ' — below the site’s limit per file' : ''));
        $add($n >= 41 ? 'ok' : 'bad', 'max_file_uploads', $n . ($n < 41 ? ' — a full set has 39 files plus the thumbnail' : ''));
    }
    try {
        $v = (string)db()->query('SELECT VERSION()')->fetchColumn();
        $add(version_compare($v, '5.7', '<') ? 'warn' : 'ok', 'Database', $v . (version_compare($v, '5.7', '<') ? ' — works, but no longer gets security fixes' : ''));
        $miss = array_diff(['users', 'texture_packs', 'favorites', 'collections', 'collection_items', 'reports', 'mod_actions', 'site_settings', 'user_profiles', 'auth_tokens', 'follows'], db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $add($miss ? 'bad' : 'ok', 'Tables', $miss ? 'missing: ' . implode(', ', $miss) . ' — import the data first' : 'all present');
        if (!$miss) {
            $ran = db()->query("SHOW COLUMNS FROM users LIKE 'pending_email'")->fetch() && db()->query("SHOW TABLES LIKE 'rate_hits'")->fetch();
            $add($ran ? 'ok' : 'bad', 'Migration', $ran ? 'has run' : 'run cli/migrate.php');
        }
    } catch (Throwable $e) { $add('bad', 'Database', 'cannot connect — check db.env'); }
    try { app_secret(); $add('ok', 'app.key', 'present'); } catch (Throwable $e) { $add('bad', 'app.key', 'missing — textures can’t be shown'); }
    $smtp = (string)config('smtp.host', '') !== '';
    $add($smtp ? 'ok' : 'warn', 'Email', $smtp ? 'SMTP is set' : 'SMTP is not set — verification and reset emails may not go out');

    foreach (['public', 'private'] as $kind) {
        $dir = storage_path($kind, 'uploads');
        $t = $dir . '/check-' . bin2hex(random_bytes(6)) . '.png';
        $ok = is_dir($dir) && @file_put_contents($t, 'check') === 5 && @file_get_contents($t) === 'check';
        $add($ok ? 'ok' : 'bad', "Storage ($kind)", $dir . ($ok ? ' — writable' : (is_dir($dir) ? ' — not writable by PHP' : ' — folder missing')));
        if ($ok && $kind === 'private') {   // must never be reachable by URL
            $u = site_link('/uploads/' . basename($t));
            $code = http_status($u);
            $add($code === 200 ? 'bad' : ($code === 0 ? 'warn' : 'ok'), 'Originals hidden', $code === 200 ? 'PRIVATE FILES ARE PUBLIC at ' . $u : ($code === 0 ? 'could not test ' . $u : 'a direct link is refused (' . $code . ')'));
        }
        @unlink($t);
        $free = $ok && $kind === 'public' ? @disk_free_space($dir) : false;
        if ($free !== false) $add($free > 5 * 1073741824 ? 'ok' : 'warn', 'Free space', round($free / 1073741824, 1) . ' GB');
    }
    $glb = storage_path('public', 'models/tori.glb');
    $add(is_file($glb) ? 'ok' : 'bad', '3D model', is_file($glb) ? 'present' : 'missing: ' . $glb);
    return $out;
}

/** HTTP status of a URL, 0 when it can't be reached. */
function http_status(string $url): int {
    $http_response_header = [];
    @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 6, 'ignore_errors' => true, 'follow_location' => 0]]), 0, 32);
    return preg_match('#\s(\d{3})\b#', (string)($http_response_header[0] ?? ''), $m) ? (int)$m[1] : 0;
}
