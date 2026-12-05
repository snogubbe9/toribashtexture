<?php
declare(strict_types=1);

const REPORT_REASONS = [
    'plagiarism'    => 'Stolen / not made by the uploader',
    'broken'        => 'Broken or wrong parts',
    'inappropriate' => 'Inappropriate content',
    'other'         => 'Something else',
];

/** One-shot message shown on the next page. */
function flash(?string $msg = null, string $kind = 'ok'): ?array {
    if ($msg !== null) { $_SESSION['flash'] = ['msg' => $msg, 'kind' => $kind]; return null; }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

function require_staff(): array {
    $u = current_user();
    if (!$u) redirect('/login?next=' . rawurlencode($_SERVER['REQUEST_URI'] ?? '/mod'));
    if (!is_staff($u)) { http_response_code(403); page('404', ['title' => 'Not found'], 403); }
    return $u;
}

/** Post to a Discord webhook from config (discord.<key>); silently skipped when not configured. */
function discord_post(string $key, string $content, array $embed = []): void {
    $hook = config('discord.' . $key);
    if (!$hook || !function_exists('curl_init')) return;
    $payload = ['content' => $content];
    $embed = array_filter($embed, fn($v) => $v !== null);
    if ($embed) $payload['embeds'] = [$embed + ['color' => 0xd71e28]];
    $ch = curl_init($hook);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 6, CURLOPT_RETURNTRANSFER => true]);
    curl_exec($ch);
    curl_close($ch);
}

function site_link(string $path): string { return rtrim((string)config('site_url', 'https://toribashtexture.com'), '/') . page_prefix($path) . $path; }

function pending_count(): int {
    return (int)db()->query("SELECT COUNT(*) FROM texture_packs WHERE approved = 0 AND COALESCE(hidden,0) = 0")->fetchColumn();
}
function open_report_count(): int {
    return (int)db()->query("SELECT COUNT(*) FROM reports WHERE status <> 'closed'")->fetchColumn();
}

/** Permanently remove a pack: files, row and everything pointing at it. */
function delete_pack(string $id): void {
    $id = clean_id($id);
    if ($id === '') return;
    foreach (['private', 'public'] as $kind) {
        $dir = storage_path($kind, 'uploads/' . $id);
        if (!is_dir($dir) || is_link($dir)) continue;
        foreach (glob($dir . '/*') ?: [] as $f) @unlink($f);
        @rmdir($dir);
    }
    $pdo = db();
    foreach (['favorites', 'collection_items', 'comments', 'reports'] as $t) {
        $pdo->prepare("DELETE FROM $t WHERE pack_id = ?")->execute([$id]);
    }
    $pdo->prepare('DELETE FROM texture_packs WHERE id = ?')->execute([$id]);
}
