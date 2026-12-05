<?php
declare(strict_types=1);

/** Pack types, derived from which body parts a pack textures. */
const KINDS = [
    'head'   => 'Head',
    'full'   => 'Full set',
    'body'   => 'Body parts',
    'joints' => 'Joints',
    'mixed'  => 'Mixed',
];

const SORTS = [
    'new'       => 'Newest',
    'views'     => 'Most viewed',
    'favorites' => 'Most favorited',
];

const PER_PAGE = 30;
const PACK_BACKGROUNDS = ['studio', 'dojo', 'aurora', 'nebula', 'synthwave', 'embers', 'void', 'light'];

/** Toribash body parts + joints = mesh names in tori.glb */
const BODY_PARTS = ['Head', 'BP_Breast', 'BP_Chest', 'BP_Stomach', 'BP_Groin', 'BP_R_Pec', 'BP_L_Pec', 'BP_R_Biceps', 'BP_L_Biceps',
    'BP_R_Triceps', 'BP_L_Triceps', 'BP_R_Hand', 'BP_L_Hand', 'BP_R_Thigh', 'BP_L_Thigh', 'BP_R_Leg', 'BP_L_Leg', 'BP_R_Foot', 'BP_L_Foot'];
const JOINT_PARTS = ['Neck', 'Chest', 'Lumbar', 'Abs', 'R_Pec', 'L_Pec', 'R_Shoulder', 'L_Shoulder', 'R_Elbow', 'L_Elbow',
    'R_Wrist', 'L_Wrist', 'R_Glute', 'L_Glute', 'R_Hip', 'L_Hip', 'R_Knee', 'L_Knee', 'R_Ankle', 'L_Ankle'];
const PART_ALIASES = ['JointChest' => 'Chest', 'L_Leg' => 'BP_L_Leg', 'R_Leg' => 'BP_R_Leg', 'Stomach' => 'BP_Stomach'];

/** Map a stored texture key (old uploads used a few aliases) to the mesh name, or '' if unknown. */
function canonical_part(string $key): string {
    if (isset(PART_ALIASES[$key])) return PART_ALIASES[$key];
    static $lookup = null;
    $lookup ??= array_change_key_case(array_combine(array_merge(BODY_PARTS, JOINT_PARTS), array_merge(BODY_PARTS, JOINT_PARTS)));
    return $lookup[strtolower($key)] ?? '';
}

/** Textures keyed by mesh name => stored path. */
function canonical_textures(array $textures): array {
    $out = [];
    foreach ($textures as $k => $path) {
        $c = canonical_part((string)$k);
        if ($c !== '' && !isset($out[$c])) $out[$c] = $path;
    }
    return $out;
}

/** Classify a pack from its texture keys (Head, BP_* = body parts, the rest = joints). */
function pack_kind(array $textures): string {
    $keys = array_keys(canonical_textures($textures));
    if (!$keys) return 'mixed';
    $head = in_array('Head', $keys, true);
    $bp = count(array_filter($keys, fn($k) => str_starts_with($k, 'BP_')));
    $joints = count($keys) - $bp - ($head ? 1 : 0);
    if ($keys === ['Head']) return 'head';
    if ($bp + ($head ? 1 : 0) >= 15 && $joints >= 15) return 'full';
    if ($joints === 0) return 'body';
    if ($bp === 0 && !$head) return 'joints';
    return 'mixed';
}

/** Idempotent schema additions the new site needs. Run from cli/migrate.php. */
function ensure_schema(): void {
    $pdo = db();
    $cols = $pdo->query("SHOW COLUMNS FROM texture_packs LIKE 'kind'")->fetch();
    if (!$cols) {
        $pdo->exec("ALTER TABLE texture_packs ADD COLUMN kind VARCHAR(12) NULL AFTER artist, ADD INDEX idx_kind (kind)");
    }
    $idx = $pdo->query("SHOW INDEX FROM texture_packs WHERE Key_name = 'idx_listing'")->fetch();
    if (!$idx) {
        $pdo->exec("ALTER TABLE texture_packs ADD INDEX idx_listing (approved, hidden, unlisted, created_at)");
    }
    if (!$pdo->query("SHOW COLUMNS FROM texture_packs LIKE 'bg'")->fetch()) {
        $pdo->exec("ALTER TABLE texture_packs ADD COLUMN bg VARCHAR(20) NULL AFTER joint_color");
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS rate_hits (
        bucket CHAR(64) NOT NULL, at INT UNSIGNED NOT NULL, KEY idx_bucket (bucket, at), KEY idx_at (at)
    ) ENGINE=InnoDB DEFAULT CHARSET=ascii');
    foreach (['pending_email' => 'VARCHAR(191) NULL', 'pending_email_hash' => 'CHAR(64) NULL', 'pending_email_expires' => 'DATETIME NULL'] as $col => $type) {
        if (!$pdo->query("SHOW COLUMNS FROM users LIKE '$col'")->fetch()) $pdo->exec("ALTER TABLE users ADD COLUMN $col $type");
    }
    // Toribash logins: forum user ID; accounts made that way have no email or password
    if (!$pdo->query("SHOW COLUMNS FROM users LIKE 'toribash_id'")->fetch()) {
        $pdo->exec('ALTER TABLE users ADD COLUMN toribash_id INT UNSIGNED NULL, ADD UNIQUE KEY uq_toribash_id (toribash_id)');
    }
    $email = $pdo->query("SHOW COLUMNS FROM users LIKE 'email'")->fetch();
    if ($email && $email['Null'] === 'NO') $pdo->exec('ALTER TABLE users MODIFY email ' . $email['Type'] . ' NULL');
    // v2 of the type rules (aliases understood): recompute once
    $ver = (int)($pdo->query("SELECT v FROM site_settings WHERE k = 'kind_version'")->fetchColumn() ?: 0);
    if ($ver < 2) {
        $pdo->exec("UPDATE texture_packs SET kind = NULL");
        $pdo->prepare("REPLACE INTO site_settings (k, v) VALUES ('kind_version', '2')")->execute();
    }
    $rows = $pdo->query("SELECT id, textures_json FROM texture_packs WHERE kind IS NULL")->fetchAll();
    $up = $pdo->prepare('UPDATE texture_packs SET kind = ? WHERE id = ?');
    foreach ($rows as $r) {
        $t = json_decode((string)$r['textures_json'], true) ?: [];
        $up->execute([pack_kind($t), $r['id']]);
    }
}

function public_where(string $a = 'p'): string {
    return "$a.approved = 1 AND COALESCE($a.hidden,0) = 0 AND COALESCE($a.unlisted,0) = 0";
}

/** Browse query. Returns [rows, total]. */
function list_packs(array $f, int $page = 1, int $per = PER_PAGE): array {
    $where = [public_where()];
    $args = [];
    if (!empty($f['kind']) && isset(KINDS[$f['kind']])) { $where[] = 'p.kind = ?'; $args[] = $f['kind']; }
    if (!empty($f['artist'])) { $where[] = 'p.artist = ?'; $args[] = $f['artist']; }
    if (!empty($f['q'])) {
        $where[] = '(p.title LIKE ? OR p.artist LIKE ? OR p.tags_json LIKE ?)';
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
        array_push($args, $like, $like, $like);
    }
    $w = implode(' AND ', $where);
    $order = ['views' => 'p.views DESC, p.created_at DESC', 'favorites' => 'favs DESC, p.views DESC'][$f['sort'] ?? 'new'] ?? 'p.created_at DESC';
    $offset = max(0, ($page - 1) * $per);
    $st = db()->prepare("SELECT COUNT(*) FROM texture_packs p WHERE $w");
    $st->execute($args);
    $total = (int)$st->fetchColumn();
    $st = db()->prepare("SELECT p.id, p.title, p.artist, p.views, p.kind, p.thumbnail_path, p.textures_json, p.created_at,
                                (SELECT COUNT(*) FROM favorites f WHERE f.pack_id = p.id) AS favs
                         FROM texture_packs p WHERE $w ORDER BY $order LIMIT $per OFFSET $offset");
    $st->execute($args);
    return [$st->fetchAll(), $total];
}

/** Most viewed uploads of the last 14 days, topped up with all-time favourites. */
function hall_of_fame(int $n = 6): array {
    $sql = "SELECT p.id, p.title, p.artist, p.views, p.kind, p.thumbnail_path, p.textures_json FROM texture_packs p
            WHERE " . public_where() . " %s ORDER BY p.views DESC LIMIT $n";
    $rows = db()->query(sprintf($sql, 'AND p.created_at >= NOW() - INTERVAL 14 DAY'))->fetchAll();
    if (count($rows) < $n) {
        $have = array_column($rows, 'id');
        foreach (db()->query(sprintf($sql, ''))->fetchAll() as $r) {
            if (count($rows) >= $n) break;
            if (!in_array($r['id'], $have, true)) $rows[] = $r;
        }
    }
    return $rows;
}

function kind_counts(): array {
    $out = [];
    foreach (db()->query("SELECT p.kind, COUNT(*) c FROM texture_packs p WHERE " . public_where() . " GROUP BY p.kind") as $r) {
        $out[$r['kind']] = (int)$r['c'];
    }
    return $out;
}

function site_stats(): array {
    return [
        'packs' => (int)db()->query("SELECT COUNT(*) FROM texture_packs p WHERE " . public_where())->fetchColumn(),
        'users' => (int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn(),
    ];
}

/** One pack, or null if missing / not visible to the viewer. */
function find_pack(string $id): ?array {
    $st = db()->prepare("SELECT p.*, u.username AS uploader, pr.avatar_url,
                                (SELECT COUNT(*) FROM favorites f WHERE f.pack_id = p.id) AS favs
                         FROM texture_packs p
                         LEFT JOIN users u ON u.id = p.author_id
                         LEFT JOIN user_profiles pr ON pr.user_id = p.author_id
                         WHERE p.id = ? LIMIT 1");
    $st->execute([clean_id($id)]);
    $p = $st->fetch();
    if (!$p) return null;
    $visible = (int)$p['approved'] === 1 && (int)$p['hidden'] === 0;
    $u = current_user();
    if (!$visible && !is_staff($u) && !($u && (int)$u['id'] === (int)$p['author_id'])) return null;
    $p['textures'] = canonical_textures(json_decode((string)$p['textures_json'], true) ?: []);
    $p['tags'] = json_decode((string)$p['tags_json'], true) ?: [];
    $p['kind'] = $p['kind'] ?: pack_kind($p['textures']);
    return $p;
}

function related_packs(array $p, int $n = 6): array {
    $st = db()->prepare("SELECT p.id, p.title, p.artist, p.views, p.kind, p.thumbnail_path, p.textures_json FROM texture_packs p
                         WHERE " . public_where() . " AND p.id <> ? AND (p.kind = ? OR p.artist = ?)
                         ORDER BY (p.artist = ?) DESC, p.views DESC LIMIT $n");
    $st->execute([$p['id'], $p['kind'], $p['artist'], $p['artist']]);
    return $st->fetchAll();
}

function artist_pack_count(string $artist): int {
    $st = db()->prepare("SELECT COUNT(*) FROM texture_packs p WHERE " . public_where() . " AND p.artist = ?");
    $st->execute([$artist]);
    return (int)$st->fetchColumn();
}

function count_view(string $id): void {
    $seen = $_SESSION['seen'] ?? [];
    if (isset($seen[$id])) return;
    $seen[$id] = 1;
    $_SESSION['seen'] = array_slice($seen, -300, null, true);
    db()->prepare('UPDATE texture_packs SET views = views + 1 WHERE id = ?')->execute([$id]);
}

function is_favorite(int $userId, string $packId): bool {
    $st = db()->prepare('SELECT 1 FROM favorites WHERE user_id = ? AND pack_id = ?');
    $st->execute([$userId, $packId]);
    return (bool)$st->fetchColumn();
}

function thumb_url(array $p): string {
    return $p['thumbnail_path'] ?: '/uploads/' . $p['id'] . '/thumb.png';
}

function kind_label(?string $k): string { return KINDS[$k ?? ''] ?? 'Texture'; }

function bbcode(string $id): string { return '[texturepreview]' . $id . '[/texturepreview]'; }
