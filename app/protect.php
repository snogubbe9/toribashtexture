<?php
declare(strict_types=1);

/*
 * Texture protection.
 * Original texture files are never served by a public URL. The 3D viewer gets a
 * short-lived signed token per page view and fetches each texture through
 * /tex/<pack>/<part>, which returns it AES-256-CTR encrypted with a key that only
 * that page knows. The viewer decrypts in memory and hands it straight to WebGL.
 */

const TEX_TOKEN_TTL = 900; // 15 minutes

function app_secret(): string {
    static $s = null;
    $s = $s ?? trim((string)@file_get_contents(TBT_ETC . '/app.key'));
    if ($s === '') { $s = null; throw new RuntimeException('missing app.key'); }
    return $s;
}

function b64url(string $raw): string { return rtrim(strtr(base64_encode($raw), '+/', '-_'), '='); }

/** Token + decryption key for one pack, for one page view. */
function tex_grant(string $packId): array {
    $payload = $packId . '.' . (time() + TEX_TOKEN_TTL) . '.' . random_id(10);
    $token = $payload . '.' . substr(hash_hmac('sha256', $payload, app_secret()), 0, 32);
    return ['token' => $token, 'key' => b64url(tex_key($token))];
}

function tex_key(string $token): string {
    return hash_hmac('sha256', 'key:' . $token, app_secret(), true);
}

function tex_token_valid(string $token, string $packId): bool {
    $parts = explode('.', $token);
    if (count($parts) !== 4) return false;
    [$id, $exp, $nonce, $sig] = $parts;
    $expect = substr(hash_hmac('sha256', "$id.$exp.$nonce", app_secret()), 0, 32);
    return hash_equals($expect, $sig) && $id === $packId && (int)$exp >= time();
}

/** Viewer config: part names and file types only, never file paths. */
function viewer_config(array $p): array {
    $parts = [];
    foreach ($p['textures'] as $part => $path) {
        $ext = strtolower(pathinfo((string)$path, PATHINFO_EXTENSION));
        $parts[clean_id($part)] = in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'tga'], true) ? $ext : 'png';
    }
    return [
        'model' => base_url('/models/tori.glb'),
        'base'  => base_url('/tex/' . $p['id'] . '/'),
        'parts' => $parts,
        'body'  => $p['body_color'] ?: '#ffffff',
        'joint' => $p['joint_color'] ?: '#ffffff',
        'bg'    => $p['bg'] ?? null,
    ] + tex_grant($p['id']);
}

/**
 * Thumbnails, avatars, profile backgrounds and the 3D model, read from the public storage folder.
 * Lets the site work without any links or Aliases to that folder. Returns false for any other address.
 */
function serve_public_file(string $path): bool {
    if (!preg_match('#^/(uploads/(avatars|backgrounds)/[A-Za-z0-9_.-]+\.(png|webp|jpe?g)|uploads/[A-Za-z0-9_-]+/thumb\.png|models/[a-z]+\.glb)$#', $path)) return false;
    while (ob_get_level()) ob_end_clean();
    $f = storage_path('public', $path);
    if (!is_file($f)) { http_response_code(404); header('Cache-Control: no-store'); exit; }
    $mtime = (int)filemtime($f);
    $size = (int)filesize($f);
    $etag = '"' . dechex($mtime) . '-' . dechex($size) . '"';
    $type = ['png' => 'image/png', 'webp' => 'image/webp', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'glb' => 'model/gltf-binary'][strtolower(pathinfo($f, PATHINFO_EXTENSION))];
    header('Content-Type: ' . $type);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=3600');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) { http_response_code(304); exit; }
    header('Content-Length: ' . $size);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') readfile($f);
    exit;
}

/** GET /tex/<pack>/<part>?t=<token> */
function serve_texture(string $packId, string $part) /* never returns */ {
    $deny = function (int $code) { http_response_code($code); header('Cache-Control: no-store'); exit; };

    // Only the viewer's fetch() may call this — not a typed-in URL, <img> tag or other site.
    $dest = $_SERVER['HTTP_SEC_FETCH_DEST'] ?? '';
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
    if ($dest !== '' && $dest !== 'empty') $deny(403);
    if ($site !== '' && $site !== 'same-origin') $deny(403);

    $token = (string)($_GET['t'] ?? '');
    if (!tex_token_valid($token, $packId)) $deny(403);

    $p = find_pack($packId) ?? $deny(404);
    $rel = $p['textures'][$part] ?? null;
    if (!$rel) $deny(404);
    $root = realpath(storage_path('private', 'uploads'));
    $file = realpath(storage_path('private', (string)$rel));
    if (!$file || !$root || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) $deny(404);

    $iv = random_bytes(16);
    $data = openssl_encrypt((string)file_get_contents($file), 'aes-256-ctr', tex_key($token), OPENSSL_RAW_DATA, $iv);

    header('Content-Type: application/octet-stream');
    header('Cache-Control: no-store, private');
    header('X-Robots-Tag: noindex, nofollow');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('Content-Length: ' . (16 + strlen($data)));
    echo $iv, $data;
    exit;
}
