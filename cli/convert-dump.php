<?php
// Make a MySQL 8 / MariaDB dump importable on MySQL 5.6:  php cli/convert-dump.php in.sql out.sql
// Changes table definitions only (never row data). The output holds members' data: keep it private.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
[$in, $out] = [$argv[1] ?? '', $argv[2] ?? ''];
if (!is_file($in) || $out === '' || is_file($out)) { fwrite(STDERR, "Usage: php cli/convert-dump.php in.sql out.sql   (out.sql must not exist)\n"); exit(1); }
$r = fopen($in, 'rb'); $w = fopen($out, 'xb'); chmod($out, 0600);
$inTable = ''; $longest = 0;
while (($line = fgets($r)) !== false) {
    $l = rtrim($line, "\r\n");
    if (preg_match('/^CREATE TABLE `(\w+)`/', $l, $m)) $inTable = $m[1];
    if (strncmp($l, 'INSERT INTO `users` ', 20) === 0 && preg_match_all("/'((?:[^'\\\\@]|\\\\.)+@(?:[^'\\\\]|\\\\.)+)'/", $l, $mm)) foreach ($mm[1] as $e) $longest = max($longest, strlen($e));
    if (preg_match('/^(\/\*!999999|\/\*M!)/', $l)) continue;                       // MariaDB sandbox line
    if ($inTable !== '' || preg_match('/^(\/\*!50003|ALTER|CREATE|\/\*!\d+ SET|SET)/', $l)) {
        $l = preg_replace(['/utf8mb4_0900_\w+/', '/utf8mb4_(?:uca1400|general1400)_\w+/'], 'utf8mb4_unicode_ci', $l);
        $l = preg_replace('/DEFAULT (?:current_timestamp\(\))/i', 'DEFAULT CURRENT_TIMESTAMP', $l);
        $l = preg_replace('/ON UPDATE current_timestamp\(\)/i', 'ON UPDATE CURRENT_TIMESTAMP', $l);
        $l = preg_replace('/\s*\/\*!80\d{3} [^*]*\*\//', '', $l);
        if ($inTable === 'users') $l = preg_replace('/^(\s*`email` varchar\()255\)/', '${1}191)', $l);   // 767-byte index limit
        if ($inTable === 'users') $l = preg_replace('/^(\s*`pending_email` varchar\()255\)/', '${1}191)', $l);
    }
    if ($inTable !== '' && substr($l, -1) === ';') $inTable = '';
    fwrite($w, $l . "\n");
}
fclose($w);
if ($longest > 191) { unlink($out); fwrite(STDERR, "An email address is longer than 191 characters; nothing was written.\n"); exit(1); }
echo "Wrote $out\n";
