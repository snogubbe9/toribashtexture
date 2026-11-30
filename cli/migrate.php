<?php
// Run on the server after deploys / data syncs:  php cli/migrate.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/bootstrap.php';
ensure_schema();
echo "schema ok\n";
