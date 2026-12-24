<?php
// LOCAL TEST ENVIRONMENT. See docs/LOCAL_DEVELOPMENT.md
// This file holds no secrets. They are read from the .local folder at the project root
// (not committed). Templates: config/*.example

// A stack trace in the error log must not contain call arguments: they can be passwords.
ini_set('zend.exception_ignore_args', '1');

// Billing months and payment times follow Vietnam time, whatever php.ini says.
date_default_timezone_set('Asia/Ho_Chi_Minh');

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

// Ports of this project's own instances (.local/env.ini, optional). The database and the web server are
// always on 127.0.0.1, and 3306 is refused so the application never reaches the installed MariaDB/MySQL.
$localEnvFile = dirname(__DIR__, 3) . '/.local/env.ini';
$localEnv = is_file($localEnvFile) ? (@parse_ini_file($localEnvFile) ?: []) : [];
$dbPort = (int) ($localEnv['db_port'] ?? 3307);
$webPort = (int) ($localEnv['web_port'] ?? 8088);
if ($dbPort === 3306 || $dbPort < 1024 || $dbPort > 65535 || $webPort < 1024 || $webPort > 65535) {
    error_log('Local configuration: db_port or web_port in .local/env.ini is not allowed');
    http_response_code(500);
    exit('Application is not configured. See docs/LOCAL_DEVELOPMENT.md.');
}

// DB Params
// The port is appended to DB_HOST because Database.php builds "mysql:host=<DB_HOST>;dbname=<DB_NAME>".
$localDb = loadLocalConfig('app-db.ini', ['user', 'password']);
define('DB_HOST', '127.0.0.1;port=' . $dbPort);
define('DB_USER', $localDb['user']);
define('DB_PASS', $localDb['password']);
define('DB_NAME', 'apartment_test');

unset($localDb);

// Authentication (see docs/AUTHENTICATION.md)
define('SESSION_IDLE_TIMEOUT', 30 * 60);
define('SESSION_ABSOLUTE_TIMEOUT', 12 * 60 * 60);
define('TEMP_PASSWORD_HOURS', 72);

// Uploaded images are stored outside the web root (see docs/UPLOAD_SECURITY.md).
// .local/media.ini may name another absolute directory; the default is .local/media in the project.
$localMedia = is_file(dirname(__DIR__, 3) . '/.local/media.ini') ? parse_ini_file(dirname(__DIR__, 3) . '/.local/media.ini') : [];
define('MEDIA_ROOT', !empty($localMedia['root']) ? $localMedia['root'] : dirname(__DIR__, 3) . '/.local/media');
unset($localMedia);

// App Root (Đường dẫn thư mục vanvo)
define('APPROOT', dirname(dirname(__FILE__)));

// URL Root (Đường dẫn trình duyệt)
define('URLROOT', 'http://127.0.0.1:' . $webPort . '/Apartment');
unset($localEnvFile, $localEnv, $dbPort, $webPort);

// Site Name
define('SITENAME', 'Hệ thống Quản lý Chung cư');
?>
