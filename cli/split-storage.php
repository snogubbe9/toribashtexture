<?php
// Copy an old combined storage folder into the separate public / private folders from the config.
//   php cli/split-storage.php /path/to/old/storage          shows what would be copied
//   php cli/split-storage.php /path/to/old/storage --copy   copies it
// Only copies: the old folder is never changed, identical files are skipped, differing files are reported and left alone.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
$from = rtrim((string)($argv[1] ?? ''), '/');
$copy = in_array('--copy', $argv, true);
if ($from === '' || !is_dir($from . '/uploads')) { fwrite(STDERR, "Usage: php cli/split-storage.php <old storage folder> [--copy]\n"); exit(1); }
$n = ['public' => 0, 'private' => 0]; $size = 0; $same = 0; $clash = [];
$put = function (string $kind, string $rel) use ($from, $copy, &$n, &$size, &$same, &$clash) {
    $src = $from . '/' . $rel; $dst = storage_path($kind, $rel);
    if (is_link($src) || !is_file($src)) return;
    if (is_file($dst)) {
        if (filesize($dst) === filesize($src) && sha1_file($dst) === sha1_file($src)) $same++; else $clash[] = $dst;
        return;
    }
    $n[$kind]++; $size += filesize($src);
    if (!$copy) return;
    if (!is_dir(dirname($dst)) && !mkdir(dirname($dst), 0755, true)) { fwrite(STDERR, 'cannot create ' . dirname($dst) . "\n"); exit(1); }
    if (!copy($src, $dst . '.part') || sha1_file($dst . '.part') !== sha1_file($src) || !rename($dst . '.part', $dst)) { @unlink($dst . '.part'); fwrite(STDERR, "copy failed: $src\n"); exit(1); }
    chmod($dst, 0644);
};
foreach (scandir($from . '/uploads') ?: [] as $d) {
    if ($d[0] === '.' || !is_dir("$from/uploads/$d")) continue;
    $public = in_array($d, ['avatars', 'backgrounds'], true);
    foreach (scandir("$from/uploads/$d") ?: [] as $f) if ($f[0] !== '.') $put($public || $f === 'thumb.png' ? 'public' : 'private', "uploads/$d/$f");
}
$put('public', 'models/tori.glb');
printf("%s: %d public and %d private files (%.1f GB), %d already there.\n", $copy ? 'Copied' : 'Would copy', $n['public'], $n['private'], $size / 1073741824, $same);
foreach ($clash as $c) echo "DIFFERENT, left alone: $c\n";
exit($clash ? 2 : 0);
