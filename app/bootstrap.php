<?php
declare(strict_types=1);

const TBT_ROOT = __DIR__ . '/..';
/** Settings folder (config.php, db.env, app.key): TBT_ETC in the server config, else /etc/tbt, else config/local */
define('TBT_ETC', (string)(getenv('TBT_ETC') ?: ($_SERVER['TBT_ETC'] ?? $_SERVER['REDIRECT_TBT_ETC'] ?? (is_dir('/etc/tbt') ? '/etc/tbt' : TBT_ROOT . '/config/local'))));
const SESSION_COOKIE  = '__Host-tt_s';
const REMEMBER_COOKIE = '__Host-tt_r';

require __DIR__ . '/compat.php';

ini_set('display_errors', '0');
error_reporting(E_ALL);

// ---------------------------------------------------------------- config / db

function config(?string $key = null, $default = null) {
    static $cfg = null;
    if ($cfg === null) {
        $file = TBT_ETC . '/config.php';
        $cfg = is_file($file) ? require $file : require TBT_ROOT . '/config/config.example.php';
    }
    if ($key === null) return $cfg;
    $v = $cfg;
    foreach (explode('.', $key) as $k) {
        if (!is_array($v) || !array_key_exists($k, $v)) return $default;
        $v = $v[$k];
    }
    return $v;
}

function no_database(): bool { return config('no_database', false) && !is_file(TBT_ETC . '/db.env'); }

/** The forum's includes/config.php, when db.env names it (FORUM_CONFIG=/path/to/it). Empty otherwise. */
function forum_config(): array {
    static $c = null;
    if ($c !== null) return $c;
    $env = is_file(TBT_ETC . '/db.env') ? (parse_ini_file(TBT_ETC . '/db.env') ?: []) : [];
    $file = (string)($env['FORUM_CONFIG'] ?? '');
    if ($file === '') return $c = [];
    $read = function (string $file): array {
        $config = [];
        require $file;
        return is_array($config) ? $config : [];
    };
    return $c = $read($file);
}

/**
 * Database login taken from the forum's config, so the password isn't copied anywhere.
 * Only the server and login are used; DB_NAME in db.env still picks the database.
 */
function forum_db_login(): array {
    $m = forum_config()['MasterServer'] ?? [];
    if (empty($m['username'])) throw new RuntimeException('No database login found in the forum config (FORUM_CONFIG)');
    $host = (string)($m['servername'] ?? 'localhost');
    if (!empty($m['port']) && (int)$m['port'] !== 3306) $host .= ';port=' . (int)$m['port'];
    return ['DB_HOST' => $host, 'DB_USER' => (string)$m['username'], 'DB_PASS' => (string)($m['password'] ?? '')];
}

/** @return PDO */
function db() {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (no_database()) { require_once __DIR__ . '/nodb.php'; return $pdo = new NoDb(); }
    $env = parse_ini_file(TBT_ETC . '/db.env') ?: [];
    if (!empty($env['FORUM_CONFIG'])) $env = forum_db_login() + $env;
    if (isset($env['DB_SOCKET'])) $env['DB_HOST'] = ($env['DB_HOST'] ?? 'localhost') . ';unix_socket=' . $env['DB_SOCKET'];
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? 'localhost', $env['DB_NAME'] ?? 'tbt');
    $pdo = new PDO($dsn, $env['DB_USER'] ?? '', $env['DB_PASS'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

require __DIR__ . '/basepath.php';

// ---------------------------------------------------------------- helpers

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function url(string $path = '/', array $query = []): string {
    $query = array_filter($query, fn($v) => $v !== null && $v !== '' && $v !== false);
    return $path . ($query ? '?' . http_build_query($query) : '');
}

function redirect(string $to, int $code = 302) /* never returns */ {
    header('Location: ' . base_url($to), true, $code);
    exit;
}

function json_out($data, int $status = 200) /* never returns */ {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function num($n): string { return number_format((int)$n); }

function clean_id($s): string { return preg_replace('/[^A-Za-z0-9_-]/', '', (string)$s); }

function render(string $view, array $vars = []): string {
    extract($vars, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/views/' . $view . '.php';
    return (string)ob_get_clean();
}

function page(string $view, array $vars = [], int $status = 200) /* never returns */ {
    http_response_code($status);
    $content = render($view, $vars);
    echo render('layout', $vars + ['content' => $content]);
    exit;
}

function not_found() /* never returns */ {
    page('404', ['title' => 'Not found'], 404);
}

/** Sent with every page. Forum embeds (/t/<id>) may be framed by other sites, nothing else may. */
function security_headers(): void {
    $embed = str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/t/');
    header("Content-Security-Policy: base-uri 'self'; object-src 'none'; form-action 'self'" . ($embed ? '' : "; frame-ancestors 'self'"));
    header('X-Content-Type-Options: nosniff');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=()');
    if (TBT_BASE !== '') header('X-Robots-Tag: noindex');   // shared host: leave its HTTPS policy alone
    elseif (is_https()) header('Strict-Transport-Security: max-age=31536000');
}

function client_ip(): string {
    // Cloudflare in front: trust its header only when it is present
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    return (string)substr((string)$ip, 0, 64);
}

/** Absolute path in the public (thumbnails, avatars, model) or private (original textures) storage folder. */
function storage_path(string $kind, string $rel = ''): string {
    $base = rtrim((string)config('storage.' . $kind, '/var/www/tbt/storage'), '/');
    return $rel === '' ? $base : $base . '/' . ltrim($rel, '/');
}

function ads_enabled(): bool { return (bool) config('ads.enabled', true); }

/** The ads to rotate through: config ads.items, or the two built-in examples. [] = empty placeholders. */
function ad_items(): array {
    $items = config('ads.items');
    if ($items === null) {
        if (array_key_exists('house', (array)config('ads', [])) && config('ads.house') === null) return [];
        $items = [
            [
                'name'  => 'Crypt Swarm',
                'tag'   => 'Survive the horde. Slay the boss. Free pixel roguelite with 4-player co-op.',
                'meta'  => 'Free roguelite · co-op',
                'cta'   => 'Play free',
                'url'   => 'https://cryptswarm.com/?utm_source=toribashtexture&utm_medium=house_ad',
                'icon'  => '/assets/ads/cs-knight.webp',
                'bg'    => '/assets/ads/cs-strip.webp',
                'theme' => 'cs',
            ],
            [
                'name'   => 'Toribash',
                'tag'    => 'The turn-based physics fighting game. Free to play on PC, Mac, Linux and mobile.',
                'meta'   => 'Free fighting game',
                'cta'    => 'Play free',
                'url'    => 'https://www.toribash.com/',
                'icon'   => '/assets/img/logo-160.webp',
                'accent' => '#d71e28',
                'theme'  => 'plain',
            ],
        ];
    }
    return array_values(array_filter((array)$items, static function ($a) {
        return is_array($a) && trim((string)($a['name'] ?? '')) !== '' && preg_match('#^(https?://|/)#', (string)($a['url'] ?? ''));
    }));
}

// ---------------------------------------------------------------- session / auth

function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    // Own cookie names: the old site sets TBSESSID / TBREM on the whole .toribashtexture.com domain,
    // and a browser sending two cookies with the same name made sessions flip (logouts, expired-session errors).
    // __Host- cookies can't be set by other subdomains at all.
    session_name(SESSION_COOKIE);
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => true,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
    if (tb_enabled()) tb_sync();
    elseif (!isset($_SESSION['user_id'])) try_remember_login();
}

function token_hash(string $t): string { return hash('sha256', $t); }

function random_id(int $len): string {
    return substr(rtrim(strtr(base64_encode(random_bytes($len)), '+/', '-_'), '='), 0, $len);
}

function set_cookie(string $name, string $value, int $expires): void {
    setcookie($name, $value, [
        'expires' => $expires, 'path' => '/', 'secure' => true,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
}

/** Same token format as the old site (TBREM = selector:validator, sha256 in auth_tokens). */
function try_remember_login(): void {
    $cookie = (string)($_COOKIE[REMEMBER_COOKIE] ?? '');
    if (!str_contains($cookie, ':')) return;
    [$selector, $validator] = explode(':', $cookie, 2);
    $selector = clean_id($selector);
    if (strlen($selector) < 6 || strlen($validator) < 10) { set_cookie(REMEMBER_COOKIE, '', 1); return; }
    $st = db()->prepare('SELECT id, user_id, validator_hash, expires_at FROM auth_tokens WHERE selector = ? LIMIT 1');
    $st->execute([$selector]);
    $row = $st->fetch();
    if (!$row || strtotime($row['expires_at']) < time() || !hash_equals((string)$row['validator_hash'], token_hash($validator))) {
        if ($row) db()->prepare('DELETE FROM auth_tokens WHERE id = ?')->execute([$row['id']]);
        set_cookie(REMEMBER_COOKIE, '', 1);
        return;
    }
    $user = load_user((int)$row['user_id']);
    if (!$user || is_banned($user)) return;
    $new = random_id(24);
    db()->prepare('UPDATE auth_tokens SET validator_hash = ?, last_used_at = NOW() WHERE id = ?')->execute([token_hash($new), $row['id']]);
    set_cookie(REMEMBER_COOKIE, $selector . ':' . $new, strtotime($row['expires_at']));
    sign_in((int)$row['user_id']);
}

function load_user(int $id): ?array {
    $st = db()->prepare('SELECT u.id, u.username, u.email, u.role, u.banned_until, u.email_verified_at, u.created_at, p.avatar_url, u.toribash_id, LENGTH(u.password_hash) > 0 AS has_pw,
                                LEFT(SHA2(u.password_hash, 256), 16) AS pw_v
                         FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id WHERE u.id = ? LIMIT 1');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function is_banned(array $u): bool {
    return !empty($u['banned_until']) && strtotime($u['banned_until']) > time();
}

function current_user(): ?array {
    static $cache = false;
    if ($cache !== false) return $cache;
    $id = (int)($_SESSION['user_id'] ?? 0);
    $cache = $id ? load_user($id) : null;
    if ($cache && is_banned($cache)) { $cache = null; unset($_SESSION['user_id']); }
    if ($cache) {
        $_SESSION['pw'] ??= $cache['pw_v'];   // sessions from before this check existed
        if (!hash_equals($_SESSION['pw'], $cache['pw_v'])) { $cache = null; unset($_SESSION['user_id'], $_SESSION['pw']); }
    }
    return $cache;
}

function is_staff(?array $u = null): bool {
    $u ??= current_user();
    return $u && in_array($u['role'], ['mod', 'admin'], true);
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(20));
    return $_SESSION['csrf'];
}

function check_csrf(): void {
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        if (str_starts_with((string)($_SERVER['REQUEST_URI'] ?? ''), '/api/')) {
            json_out(['ok' => false, 'error' => 'Your session expired — reload the page and try again.'], 403);   // not 419: Apache turns unknown codes into 500
        }
        http_response_code(403);
        exit('Session expired — go back and try again.');
    }
}

function log_action(?int $actor, string $action, ?string $target = null, ?string $details = null): void {
    try {
        db()->prepare('INSERT INTO mod_actions (actor_id, action, target, details) VALUES (?,?,?,?)')
            ->execute([$actor, $action, $target, $details]);
    } catch (Throwable $e) {}
}

require __DIR__ . '/images.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/accounts.php';
require __DIR__ . '/toribash.php';
require __DIR__ . '/packs.php';
require __DIR__ . '/protect.php';
require __DIR__ . '/moderation.php';
require __DIR__ . '/community.php';
require __DIR__ . '/doctor.php';
