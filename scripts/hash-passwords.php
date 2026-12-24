<?php
// CLI helper of scripts/seed-db.ps1: prints "SET @hash_<account>='...';" for the demo accounts.
// Reads the passwords from .local/demo-accounts.ini; never prints them.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/vanvo/helpers/PasswordHelper.php';

$demo = parse_ini_file(__DIR__ . '/../.local/demo-accounts.ini');
$seen = [];
foreach (['admin', 'manager_a', 'manager_b', 'resident1', 'resident2', 'resident3'] as $key) {
    $password = $demo[$key] ?? '';
    if ($password === '' || $password === 'CHANGE_ME' || isset($seen[$password])) {
        fwrite(STDERR, "demo-accounts.ini: '$key' needs its own password (see docs/LOCAL_DEVELOPMENT.md)\n");
        exit(1);
    }
    $seen[$password] = true;
    echo "SET @hash_$key='" . PasswordHelper::hash($password) . "';\n";
}
