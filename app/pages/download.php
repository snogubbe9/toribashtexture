<?php
declare(strict_types=1);

// Zip of the pack's texture files, named the way the game expects (Head.png, BP_Chest.jpg, ...).
$p = find_pack($m[1]) ?? not_found();
$root = realpath('/var/www/tbt/storage');
$zipPath = tempnam(sys_get_temp_dir(), 'tbt');
$zip = new ZipArchive();
$zip->open($zipPath, ZipArchive::OVERWRITE);
$n = 0;
foreach ($p['textures'] as $part => $rel) {
    $file = realpath($root . '/' . ltrim((string)$rel, '/'));
    if (!$file || !str_starts_with($file, $root . '/uploads/') || !is_file($file)) continue;
    $zip->addFile($file, clean_id($part) . '.' . strtolower(pathinfo($file, PATHINFO_EXTENSION)));
    $n++;
}
$zip->close();
if ($n === 0) { @unlink($zipPath); not_found(); }

$name = trim(preg_replace('/[^A-Za-z0-9 _.-]+/', '', (string)$p['title'])) ?: $p['id'];
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $name . '.zip"');
header('Content-Length: ' . filesize($zipPath));
header('X-Robots-Tag: noindex');
readfile($zipPath);
@unlink($zipPath);
exit;
