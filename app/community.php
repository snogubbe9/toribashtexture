<?php
declare(strict_types=1);

// Members, collections, site settings and small view helpers.

// ---------------------------------------------------------------- site settings (Admin CP)

const SITE_SETTINGS = [
    'announcement'      => '',
    'registration_open' => '1',
    'uploads_open'      => '1',
];

function setting(string $k): string {
    static $all = null;
    if ($all === null) {
        $all = SITE_SETTINGS;
        try {
            foreach (db()->query("SELECT k, v FROM site_settings WHERE k IN ('" . implode("','", array_keys(SITE_SETTINGS)) . "')") as $r) $all[$r['k']] = (string)$r['v'];
        } catch (Throwable $e) {}   // the layout must render even when the database is down
    }
    return $all[$k] ?? '';
}

function save_setting(string $k, string $v): void {
    if (!array_key_exists($k, SITE_SETTINGS)) return;
    db()->prepare('REPLACE INTO site_settings (k, v) VALUES (?, ?)')->execute([$k, $v]);
}

// ---------------------------------------------------------------- access

function require_login(): array {
    $u = current_user();
    if (!$u) redirect('/login?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/'));
    return $u;
}

function require_admin(): array {
    $u = current_user();
    if (!$u) redirect('/login?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/admin'));
    if ($u['role'] !== 'admin') not_found();
    return $u;
}

function post_str(string $k, int $max = 255): string {
    $v = $_POST[$k] ?? '';
    return is_string($v) ? trim(mb_substr($v, 0, $max)) : '';
}

function get_str(string $k, int $max = 100): string {
    $v = $_GET[$k] ?? '';
    return is_string($v) ? trim(mb_substr($v, 0, $max)) : '';
}

function like(string $q): string { return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%'; }

/** Same rules as the uploader. */
function clean_tags(string $raw): array {
    $tags = [];
    foreach (explode(',', $raw) as $t) {
        $t = mb_strtolower(trim((string)preg_replace('/[^\p{L}\p{N} _-]+/u', '', $t)));
        if ($t !== '' && mb_strlen($t) <= 24 && !in_array($t, $tags, true)) $tags[] = $t;
        if (count($tags) >= 10) break;
    }
    return $tags;
}

// ---------------------------------------------------------------- packs

const CARD_COLS = 'p.id, p.title, p.artist, p.views, p.kind, p.thumbnail_path, p.textures_json, p.created_at';

/** Packs matching a fixed FROM/WHERE. Returns [rows, total]. */
function query_packs(string $from, string $where, array $args, string $order, int $page, int $per = PER_PAGE, string $extra = ''): array {
    $st = db()->prepare("SELECT COUNT(*) FROM $from WHERE $where");
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $off = max(0, ($page - 1) * $per);
    $st = db()->prepare('SELECT ' . CARD_COLS . $extra . " FROM $from WHERE $where ORDER BY $order LIMIT $per OFFSET $off");
    $st->execute($args);
    return [$st->fetchAll(), $total];
}

function page_no(): int { return max(1, min(10000, (int)(is_string($_GET['page'] ?? null) ? $_GET['page'] : 1))); }

/** Previous / next links, keeping the other query parameters. */
function pager(int $page, int $total, int $per): string {
    $last = (int)max(1, ceil($total / $per));
    if ($last < 2) return '';
    $path = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');
    $q = array_filter($_GET, 'is_string');
    $link = fn(int $n, string $label) => '<a class="btn btn-line btn-sm" href="' . e(url($path, ['page' => $n > 1 ? $n : null] + array_diff_key($q, ['page' => 1]))) . '">' . $label . '</a>';
    return '<nav class="pager" aria-label="Pages">' . ($page > 1 ? $link($page - 1, 'Previous') : '') . '<span class="muted">Page ' . $page . ' of ' . $last . '</span>' . ($page < $last ? $link($page + 1, 'Next') : '') . '</nav>';
}

/** Profile page when the artist has an account, otherwise the gallery filtered by artist name. */
function artist_url(string $artist): string {
    static $cache = [];
    return $cache[$artist] ??= (function () use ($artist) {
        $st = db()->prepare('SELECT username FROM users WHERE username = ? LIMIT 1');
        $st->execute([$artist]);
        $name = $st->fetchColumn();
        return $name !== false ? user_url((string)$name) : url('/', ['artist' => $artist]);
    })();
}

function user_url(string $name): string { return '/u/' . rawurlencode($name); }

/** A pack owned by the signed-in user, or 404. */
function own_pack(string $id, int $userId): array {
    $st = db()->prepare('SELECT * FROM texture_packs WHERE id = ? AND author_id = ? LIMIT 1');
    $st->execute([clean_id($id), $userId]);
    $p = $st->fetch();
    if (!$p) not_found();
    return $p;
}

// ---------------------------------------------------------------- members

function find_user(string $name): ?array {
    $st = db()->prepare('SELECT u.id, u.username, u.role, u.created_at, u.banned_until, p.avatar_url, p.bio, p.links_json
                         FROM users u LEFT JOIN user_profiles p ON p.user_id = u.id WHERE u.username = ? LIMIT 1');
    $st->execute([$name]);
    return $st->fetch() ?: null;
}

function save_profile(int $id, array $fields): void {
    $cols = array_keys($fields);   // fixed names from our own code
    db()->prepare('INSERT INTO user_profiles (user_id, ' . implode(', ', $cols) . ') VALUES (?' . str_repeat(', ?', count($cols)) . ')
                   ON DUPLICATE KEY UPDATE ' . implode(', ', array_map(fn($c) => "$c = VALUES($c)", $cols)))
        ->execute([$id, ...array_values($fields)]);
}

/** "Label | https://…" lines -> [['label'=>, 'url'=>]] */
function parse_links(string $raw): array {
    $out = [];
    foreach (preg_split('/\R/u', $raw) ?: [] as $line) {
        [$label, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
        if ($url === '') { $url = $label; $label = (string)parse_url($url, PHP_URL_HOST); }
        if (!preg_match('#^https?://[^\s<>"\']+$#i', $url) || strlen($url) > 255 || $label === '') continue;
        $out[] = ['label' => mb_substr($label, 0, 40), 'url' => $url];
        if (count($out) >= 10) break;
    }
    return $out;
}

function profile_links(?string $json): array {
    $out = [];
    foreach (json_decode((string)$json, true) ?: [] as $l) {
        if (is_array($l) && preg_match('#^https?://#i', (string)($l['url'] ?? '')) && ($l['label'] ?? '') !== '') $out[] = ['label' => (string)$l['label'], 'url' => (string)$l['url']];
    }
    return $out;
}

/** Store an uploaded avatar. Returns its URL or throws a RuntimeException with a message for the user. */
function store_avatar(int $userId, array $file): string {
    if (($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$file['tmp_name'])) throw new RuntimeException('The picture didn’t upload — try again.');
    if ((int)$file['size'] > 5 * 1024 * 1024) throw new RuntimeException('The picture is too large (max 5 MB).');
    [$bytes, $ext] = make_avatar((string)$file['tmp_name']);
    $dir = storage_path('public', 'uploads/avatars');
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = 'avatar_' . $userId . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (@file_put_contents($dir . '/' . $name, $bytes) !== strlen($bytes)) throw new RuntimeException('The picture could not be saved.');
    return '/uploads/avatars/' . $name;
}

/** Remove a stored avatar file (only our own files). */
function drop_avatar(?string $url): void {
    if ($url && preg_match('#^/uploads/avatars/(avatar_\d+_[A-Za-z0-9]+\.(webp|png|jpe?g))$#', $url, $m)) @unlink(storage_path('public', 'uploads/avatars/' . $m[1]));
}

/** Delete an account and its personal data. Uploads are deleted or kept without an owner. */
function delete_account(int $id, bool $withUploads): void {
    $pdo = db();
    $st = $pdo->prepare('SELECT avatar_url FROM user_profiles WHERE user_id = ?');
    $st->execute([$id]);
    $avatar = $st->fetchColumn() ?: null;
    if ($withUploads) {
        $st = $pdo->prepare('SELECT id FROM texture_packs WHERE author_id = ?');
        $st->execute([$id]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $pid) delete_pack((string)$pid);
    }
    $pdo->beginTransaction();
    try {
        $run = fn(string $sql, array $a = []) => $pdo->prepare($sql)->execute($a ?: [$id]);
        $run('DELETE ci FROM collection_items ci JOIN collections c ON c.id = ci.collection_id WHERE c.user_id = ?');
        foreach (['collections', 'favorites', 'auth_tokens', 'user_profiles'] as $t) $run("DELETE FROM $t WHERE user_id = ?");
        $run('DELETE FROM follows WHERE follower_id = ? OR followed_id = ?', [$id, $id]);
        $run('UPDATE texture_packs SET author_id = NULL WHERE author_id = ?');
        $run('UPDATE reports SET reporter_id = NULL WHERE reporter_id = ?');
        $run('UPDATE reports SET staff_id = NULL WHERE staff_id = ?');
        $run('UPDATE mod_actions SET actor_id = NULL, details = NULL WHERE actor_id = ?');   // details can hold IPs and old email addresses
        $run('DELETE FROM users WHERE id = ?');
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
    drop_avatar($avatar);
}

function admin_count(): int { return (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND (banned_until IS NULL OR banned_until < NOW())")->fetchColumn(); }

// ---------------------------------------------------------------- collections

function find_collection(int $id): ?array {
    $st = db()->prepare('SELECT c.*, u.username FROM collections c JOIN users u ON u.id = c.user_id WHERE c.id = ? LIMIT 1');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) return null;
    $me = current_user();
    $c['mine'] = $me && (int)$me['id'] === (int)$c['user_id'];
    return (int)$c['is_public'] === 1 || $c['mine'] || is_staff($me) ? $c : null;
}

/** Collections with item counts and up to three thumbnails. */
function list_collections(string $where, array $args, int $limit = 60): array {
    $st = db()->prepare("SELECT c.id, c.title, c.description, c.is_public, c.updated_at, u.username,
                                (SELECT COUNT(*) FROM collection_items ci JOIN texture_packs p ON p.id = ci.pack_id WHERE ci.collection_id = c.id AND " . public_where() . ") AS n
                         FROM collections c JOIN users u ON u.id = c.user_id WHERE $where ORDER BY c.updated_at DESC LIMIT $limit");
    $st->execute($args);
    $rows = $st->fetchAll();
    $th = db()->prepare('SELECT p.id, p.thumbnail_path FROM collection_items ci JOIN texture_packs p ON p.id = ci.pack_id
                         WHERE ci.collection_id = ? AND ' . public_where() . ' ORDER BY ci.position, ci.added_at DESC LIMIT 3');
    foreach ($rows as &$r) { $th->execute([$r['id']]); $r['thumbs'] = array_map('thumb_url', $th->fetchAll()); }
    return $rows;
}
