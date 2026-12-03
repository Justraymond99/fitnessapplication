<?php
// Loads settings and gives every endpoint one shared PDO connection.

function config(): array
{
    static $config = null;
    if ($config === null) {
        // The tests point TF_CONFIG_FILE at a temporary copy, so they never read the real key.
        $file = getenv('TF_CONFIG_FILE') ?: __DIR__ . '/config.php';
        if (!is_file($file)) {
            throw new RuntimeException('api/config.php is missing. Copy api/config.example.php to api/config.php.');
        }
        $config = require $file;
    }
    return $config;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = config();
        $dsn = "mysql:host={$c['db_host']};port={$c['db_port']};dbname={$c['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // real prepared statements
        ]);
    }
    return $pdo;
}
