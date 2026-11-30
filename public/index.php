<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

// Placeholder until the real router lands (phase 2).
try {
    $packs = (int) db()->query('SELECT COUNT(*) FROM texture_packs WHERE approved = 1 AND hidden = 0')->fetchColumn();
    $users = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $status = "{$packs} textures · {$users} artists & players";
} catch (Throwable $e) {
    http_response_code(500);
    $status = 'Database not reachable';
}
$build = @trim((string) file_get_contents(TBT_ROOT . '/BUILD')) ?: 'dev';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Toribash Texture</title>
<style>
  :root { color-scheme: dark; --bg:#0f1115; --fg:#e7e9ee; --muted:#8a90a0; --accent:#e8b04b; }
  body { margin:0; min-height:100vh; display:grid; place-items:center; background:var(--bg); color:var(--fg);
         font: 16px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
  main { text-align:center; padding:2rem; }
  h1 { font-weight:650; letter-spacing:-.02em; margin:0 0 .25rem; font-size:clamp(1.8rem,4vw,2.6rem); }
  h1 span { color:var(--accent); }
  p { color:var(--muted); margin:.25rem 0; }
  small { color:#5b6070; font-family: ui-monospace, monospace; }
</style>
</head>
<body>
<main>
  <h1>Toribash <span>Texture</span></h1>
  <p>The new site is being built.</p>
  <p><?= e($status) ?></p>
  <small>build <?= e($build) ?></small>
</main>
</body>
</html>
