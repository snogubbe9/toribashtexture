<?php
// For testing only, with PHP's built-in server:
//   TBT_ETC=~/texture-etc php -S 127.0.0.1:8899 -t ~/texture/public ~/texture/cli/dev-router.php
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$p = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (strpos($p, '..') !== false || strpos($p, "\0") !== false) { http_response_code(400); exit; }
if ($p !== '/' && substr($p, -4) !== '.php' && is_file(__DIR__ . '/../public' . $p)) return false;
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/../public/index.php';
