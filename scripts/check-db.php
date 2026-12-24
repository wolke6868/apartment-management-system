<?php
// CLI only. Shows which database server the application's own config + Database class reach.
// Usage: php scripts/check-db.php
if (PHP_SAPI !== 'cli') { exit(1); }

$app = dirname(__DIR__) . '/app/vanvo';
require $app . '/config/config.php';
require $app . '/config/Database.php';

$db = new Database();
$db->query('SELECT DATABASE() AS db, CURRENT_USER() AS usr, @@port AS port, @@datadir AS datadir');
$row = $db->single();
foreach ((array) $row as $key => $value) {
    echo str_pad($key, 8), ': ', $value, PHP_EOL;
}
$envFile = dirname(__DIR__) . '/.local/env.ini';
$env = is_file($envFile) ? (parse_ini_file($envFile) ?: []) : [];
$dir = function ($path) { return strtolower(rtrim(str_replace('\\', '/', $path), '/')); };
$expected = $env['db_datadir'] ?? dirname(__DIR__) . '/.data/mariadb';
$ok = $row->db === 'apartment_test' && (int) $row->port === (int) ($env['db_port'] ?? 3307) && $dir($row->datadir) === $dir($expected);
echo $ok ? 'OK: test database' : 'FAIL: NOT the test database', PHP_EOL;
exit($ok ? 0 : 1);
