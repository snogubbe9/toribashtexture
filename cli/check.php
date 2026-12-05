<?php
// Server check:  php cli/check.php   (Admin CP → Server runs the same checks through the web server)
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
$bad = 0;
foreach (server_check(false) as [$level, $name, $text]) {
    if ($level === 'bad') $bad++;
    printf("%-5s %-20s %s\n", ['ok' => 'ok', 'warn' => 'WARN', 'bad' => 'BAD'][$level], $name, $text);
}
echo $bad ? "\n$bad problem(s) to fix.\n" : "\nReady.\n";
exit($bad ? 1 : 0);
