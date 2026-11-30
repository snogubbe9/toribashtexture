<?php
declare(strict_types=1);

const TBT_ROOT = __DIR__ . '/..';
const TBT_ETC  = '/etc/tbt';

function tbt_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $file = TBT_ETC . '/config.php';
    $cfg = is_file($file) ? require $file : require TBT_ROOT . '/config/config.example.php';
    return $cfg;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $env = parse_ini_file(TBT_ETC . '/db.env') ?: [];
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $env['DB_HOST'] ?? 'localhost', $env['DB_NAME'] ?? 'tbt');
    $pdo = new PDO($dsn, $env['DB_USER'] ?? '', $env['DB_PASS'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
