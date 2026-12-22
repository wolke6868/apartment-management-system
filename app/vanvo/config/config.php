<?php
// LOCAL TEST ENVIRONMENT. See docs/LOCAL_DEVELOPMENT.md
// This file holds no secrets. They are read from the .local folder at the project root
// (not committed). Templates: config/*.example

// Stops with a generic message (details go to the PHP error log) if a setting is missing.
function loadLocalConfig($file, array $keys) {
    $path = dirname(__DIR__, 3) . '/.local/' . $file;
    $values = is_file($path) ? @parse_ini_file($path) : false;
    foreach ($keys as $key) {
        if ($values === false || empty($values[$key]) || $values[$key] === 'CHANGE_ME') {
            error_log("Local configuration: '$key' is not set in .local/$file");
            http_response_code(500);
            exit('Application is not configured. See docs/LOCAL_DEVELOPMENT.md.');
        }
    }
    return $values;
}

// DB Params
// The port is appended to DB_HOST because Database.php builds "mysql:host=<DB_HOST>;dbname=<DB_NAME>".
$localDb = loadLocalConfig('app-db.ini', ['user', 'password']);
define('DB_HOST', '127.0.0.1;port=3307');
define('DB_USER', $localDb['user']);
define('DB_PASS', $localDb['password']);
define('DB_NAME', 'apartment_test');

// Initial password given to newly created accounts (no built-in fallback).
$localDefaults = loadLocalConfig('app-defaults.ini', ['manager_password', 'resident_password']);
define('DEFAULT_MANAGER_PASSWORD', $localDefaults['manager_password']);
define('DEFAULT_RESIDENT_PASSWORD', $localDefaults['resident_password']);
unset($localDb, $localDefaults);

// App Root (Đường dẫn thư mục vanvo)
define('APPROOT', dirname(dirname(__FILE__)));

// URL Root (Đường dẫn trình duyệt)
define('URLROOT', 'http://127.0.0.1:8088/Apartment');

// Site Name
define('SITENAME', 'Hệ thống Quản lý Chung cư');
?>
