<?php
/**
 * Command line only: gives an ADMIN account a new temporary password (recovery when nobody can log in).
 *   php scripts/reset-password.php admin@example.test
 * The password is printed once; it must be changed at the first login.
 */
if (PHP_SAPI !== 'cli') exit(1);
$app = __DIR__ . '/../app/vanvo';
require $app . '/config/config.php';
require $app . '/config/Database.php';
require $app . '/helpers/PasswordHelper.php';
require $app . '/helpers/Email.php';
require $app . '/models/UserModels.php';

$email = $argv[1] ?? '';
$users = new UserModels();
$user = $email === '' ? false : $users->findLoginAccount($email);
if (!$user || $user->role !== 'admin') {
    fwrite(STDERR, "No single admin account with that e-mail. Nothing changed.\n");
    exit(1);
}
$password = $users->issueTemporaryPassword($user->id);
echo "Temporary password (shown once, valid " . TEMP_PASSWORD_HOURS . " hours):\n$password\n";
