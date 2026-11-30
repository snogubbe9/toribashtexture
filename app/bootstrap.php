<?php
declare(strict_types=1);

const TBT_ROOT = __DIR__ . '/..';
const TBT_ETC  = '/etc/tbt';
const SESSION_COOKIE  = '__Host-tt_s';
const REMEMBER_COOKIE = '__Host-tt_r';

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

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $env = parse_ini_file(TBT_ETC . '/db.env') ?: [];
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? 'localhost', $env['DB_NAME'] ?? 'tbt');
    $pdo = new PDO($dsn, $env['DB_USER'] ?? '', $env['DB_PASS'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

// ---------------------------------------------------------------- helpers

function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function url(string $path = '/', array $query = []): string {
    $query = array_filter($query, fn($v) => $v !== null && $v !== '' && $v !== false);
    return $path . ($query ? '?' . http_build_query($query) : '');
}

function redirect(string $to, int $code = 302): never {
    header('Location: ' . $to, true, $code);
    exit;
}

function json_out($data, int $status = 200): never {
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

function page(string $view, array $vars = [], int $status = 200): never {
    http_response_code($status);
    $content = render($view, $vars);
    echo render('layout', $vars + ['content' => $content]);
    exit;
}

function not_found(): never {
    page('404', ['title' => 'Not found'], 404);
}

function client_ip(): string {
    // Cloudflare in front: trust its header only when it is present
    $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    return substr((string)$ip, 0, 64);
}

function ads_enabled(): bool { return (bool) config('ads.enabled', true); }

// ---------------------------------------------------------------- session / auth

function is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    // Own cookie names: the old site sets TBSESSID / TBREM on the whole .toribashtexture.com domain,
    // and a browser sending two cookies with the same name made sessions flip (logouts, 419 errors).
    // __Host- cookies can't be set by other subdomains at all.
    session_name(SESSION_COOKIE);
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => true,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
    if (!isset($_SESSION['user_id'])) try_remember_login();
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
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int)$row['user_id'];
}

function load_user(int $id): ?array {
    $st = db()->prepare('SELECT u.id, u.username, u.email, u.role, u.banned_until, u.email_verified_at, u.created_at, p.avatar_url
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
            json_out(['ok' => false, 'error' => 'Your session expired — reload the page and try again.'], 419);
        }
        http_response_code(419);
        exit('Session expired — go back and try again.');
    }
}

function log_action(?int $actor, string $action, ?string $target = null, ?string $details = null): void {
    try {
        db()->prepare('INSERT INTO mod_actions (actor_id, action, target, details) VALUES (?,?,?,?)')
            ->execute([$actor, $action, $target, $details]);
    } catch (Throwable) {}
}

require __DIR__ . '/packs.php';
require __DIR__ . '/protect.php';
require __DIR__ . '/moderation.php';
