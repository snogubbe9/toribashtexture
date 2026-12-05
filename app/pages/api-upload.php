<?php
declare(strict_types=1);

// POST /api/upload — multipart: title, artist, tags, body_color, joint_color, bg, parts[], files[], thumbnail
$fail = fn(string $msg, int $code = 400) => json_out(['ok' => false, 'error' => $msg], $code);

$u = current_user();
if (!$u) $fail('Please sign in again.', 401);
check_csrf();
if (setting('uploads_open') !== '1' && !is_staff($u)) $fail('Uploads are closed right now. Please try again later.', 403);

// Too-large requests arrive with empty $_POST/$_FILES
if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    $fail('The upload is too large. Try fewer or smaller files.', 413);
}

// Rate limit: 20 uploads per 24 h (staff exempt)
if (!is_staff($u)) {
    $st = db()->prepare('SELECT COUNT(*) FROM texture_packs WHERE author_id = ? AND created_at > NOW() - INTERVAL 1 DAY');
    $st->execute([$u['id']]);
    if ((int)$st->fetchColumn() >= 20) $fail('Daily upload limit reached — try again tomorrow.', 429);
}

// ---------------------------------------------------------------- fields
$title  = trim(preg_replace('/\s+/u', ' ', (string)($_POST['title'] ?? '')));
$artist = trim(preg_replace('/\s+/u', ' ', (string)($_POST['artist'] ?? '')));
if ($title === '' || mb_strlen($title) > 100) $fail('Please give the texture a title (max 100 characters).');
if ($artist === '' || mb_strlen($artist) > 100) $fail('Please fill in the artist (max 100 characters).');
$hex = fn($v) => preg_match('/^#[0-9a-f]{6}$/i', (string)$v) ? strtolower((string)$v) : '#ffffff';
$body  = $hex($_POST['body_color'] ?? '');
$joint = $hex($_POST['joint_color'] ?? '');
$bg = in_array($_POST['bg'] ?? '', PACK_BACKGROUNDS, true) ? $_POST['bg'] : 'studio';
$tags = [];
foreach (explode(',', (string)($_POST['tags'] ?? '')) as $t) {
    $t = mb_strtolower(trim(preg_replace('/[^\p{L}\p{N} _-]+/u', '', $t)));
    if ($t !== '' && mb_strlen($t) <= 24 && !in_array($t, $tags, true)) $tags[] = $t;
    if (count($tags) >= 10) break;
}

// ---------------------------------------------------------------- files
$maxBytes = (int)config('max_upload_bytes', 20 * 1024 * 1024);
$parts = $_POST['parts'] ?? [];
$f = $_FILES['files'] ?? null;
if (!is_array($parts) || !$f || !is_array($f['name'] ?? null)) $fail('No texture files received.');
if (count($f['name']) > 40) $fail('Too many files — a pack has at most 39 parts.');

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mimeExt = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
$accepted = [];
foreach ($f['name'] as $i => $name) {
    $part = canonical_part((string)($parts[$i] ?? ''));
    $label = mb_substr((string)$name, 0, 60);
    if ($part === '') $fail("“{$label}” has no body part picked.");
    if (isset($accepted[$part])) $fail("Two files are set to the same part ({$part}).");
    if (($f['error'][$i] ?? 1) !== UPLOAD_ERR_OK) $fail("“{$label}” didn't upload completely — try again.");
    $tmp = $f['tmp_name'][$i];
    if (!is_uploaded_file($tmp)) $fail('Upload error.');
    $size = (int)$f['size'][$i];
    if ($size <= 0 || $size > $maxBytes) $fail("“{$label}” is too large (max " . round($maxBytes / 1048576) . ' MB).');

    $mime = $finfo->file($tmp) ?: '';
    if (isset($mimeExt[$mime])) {
        $info = @getimagesize($tmp);
        if (!$info || $info[0] < 4 || $info[1] < 4 || $info[0] > 8192 || $info[1] > 8192) $fail("“{$label}” isn't a valid image.");
        $ext = $mimeExt[$mime];
    } elseif (strtolower(pathinfo((string)$name, PATHINFO_EXTENSION)) === 'tga' && tga_ok($tmp)) {
        $ext = 'tga';
    } else {
        $fail("“{$label}” isn't a PNG, JPG, WEBP or TGA image.");
    }
    $accepted[$part] = ['tmp' => $tmp, 'ext' => $ext];
}
if (!$accepted) $fail('No texture files received.');

/** Minimal TGA sanity check: a type three.js can decode (colour-mapped, true-colour, greyscale, RLE or not), sane size. */
function tga_ok(string $path): bool {
    $h = @file_get_contents($path, false, null, 0, 18);
    if ($h === false || strlen($h) < 18) return false;
    $type = ord($h[2]); $w = unpack('v', substr($h, 12, 2))[1]; $hgt = unpack('v', substr($h, 14, 2))[1]; $bpp = ord($h[16]);
    return in_array($type, [1, 2, 3, 9, 10, 11], true) && $w >= 4 && $hgt >= 4 && $w <= 8192 && $hgt <= 8192 && in_array($bpp, [8, 15, 16, 24, 32], true);
}

// Thumbnail rendered in the browser: re-encode server-side (validates it and strips metadata)
$thumb = null;
if (($_FILES['thumbnail']['error'] ?? 1) === UPLOAD_ERR_OK && is_uploaded_file($_FILES['thumbnail']['tmp_name'])
    && ($_FILES['thumbnail']['size'] ?? 0) < 8 * 1024 * 1024 && $finfo->file($_FILES['thumbnail']['tmp_name']) === 'image/png') {
    $thumb = clean_png($_FILES['thumbnail']['tmp_name'], 2048);
}

// ---------------------------------------------------------------- store
$storage = storage_path('private', 'uploads');
$pub = storage_path('public', 'uploads');
do { $id = random_id(12); } while (is_dir("$storage/$id") || is_dir("$pub/$id") || $id[0] === '-');
if (!@mkdir("$storage/$id", 0755) || ($pub !== $storage && !@mkdir("$pub/$id", 0755))) $fail('Could not save the upload. Please try again.', 500);

$textures = [];
foreach ($accepted as $part => $a) {
    $dest = "$storage/$id/$part.{$a['ext']}";
    if (!move_uploaded_file($a['tmp'], $dest)) { array_map('unlink', glob("$storage/$id/*") ?: []); @rmdir("$storage/$id"); if ($pub !== $storage) @rmdir("$pub/$id"); $fail('Could not save the upload. Please try again.', 500); }
    chmod($dest, 0644);
    $textures[$part] = "/uploads/$id/$part.{$a['ext']}";
}
$thumbPath = null;
if ($thumb !== null && @file_put_contents("$pub/$id/thumb.png", $thumb) === strlen($thumb)) { chmod("$pub/$id/thumb.png", 0644); $thumbPath = "/uploads/$id/thumb.png"; }

$autoApprove = in_array($u['role'], ['artist', 'mod', 'admin'], true) || !config('require_approval', true);
db()->prepare('INSERT INTO texture_packs (id, title, artist, kind, author_id, approved, views, body_color, joint_color, bg, thumbnail_path, textures_json, unlisted, tags_json, hidden)
               VALUES (?,?,?,?,?,?,0,?,?,?,?,?,0,?,0)')
    ->execute([$id, $title, $artist, pack_kind($textures), $u['id'], $autoApprove ? 1 : 0, $body, $joint, $bg, $thumbPath,
               json_encode($textures, JSON_UNESCAPED_SLASHES), $tags ? json_encode($tags, JSON_UNESCAPED_UNICODE) : null]);
log_action((int)$u['id'], 'upload_pack', $id, 'title=' . $title . '; parts=' . count($textures) . '; approved=' . ($autoApprove ? 1 : 0));

// Respond first, then tell Discord (never let a webhook slow down or break an upload)
$url = '/texture/' . $id;
ignore_user_abort(true);
http_response_code(200);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'id' => $id, 'url' => base_url($url), 'approved' => $autoApprove]);
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

$hook = config($autoApprove ? 'discord.submissions' : 'discord.mod_queue');
if ($hook && function_exists('curl_init')) {
    $embed = ['title' => $title, 'url' => site_link($url), 'color' => 0xd71e28, 'fields' => [
        ['name' => 'Artist', 'value' => $artist, 'inline' => true],
        ['name' => 'Uploaded by', 'value' => $u['username'], 'inline' => true],
        ['name' => 'Parts', 'value' => (string)count($textures), 'inline' => true],
    ]];
    if ($thumbPath) $embed['thumbnail'] = ['url' => site_link($thumbPath)];
    $payload = json_encode(['content' => $autoApprove ? '✅ **New texture**' : '📦 **New texture waiting for approval** — ' . site_link('/mod'), 'embeds' => [$embed]]);
    $ch = curl_init($hook);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 8, CURLOPT_RETURNTRANSFER => true]);
    curl_exec($ch);
    curl_close($ch);
}
exit;
