<?php
// Command line unit checks of PasswordHelper and the session cookie settings. Called by test-authentication.ps1.
// Prints "PASS|FAIL<tab>group<tab>case". All values are throwaway; no password or hash is printed.
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__ . '/../app/vanvo/helpers/PasswordHelper.php';

function check($group, $case, $ok) { echo ($ok ? 'PASS' : 'FAIL') . "\t$group\t$case\n"; }
$g = 'password';

$plain = 'correct otter paints blue fences';
$hash = PasswordHelper::hash($plain);
check($g, 'new hashes use argon2id', password_get_info($hash)['algoName'] === 'argon2id' && strlen($hash) > 32);
check($g, 'classified as modern', PasswordHelper::classify($hash, '') === 'modern');
check($g, 'right password verifies', PasswordHelper::verify($plain, $hash, '') === 'modern');
check($g, 'wrong password fails', PasswordHelper::verify($plain . 'x', $hash, '') === false);
check($g, 'two hashes of one password differ (random salt)', PasswordHelper::hash($plain) !== $hash);

$special = "  Mật khẩu dài 🐘 <b>'\"&;\\ %20 +  ";
$h = PasswordHelper::hash($special);
check($g, 'unicode, spaces and special characters verify exactly', PasswordHelper::verify($special, $h, '') === 'modern');
check($g, 'surrounding spaces are part of the password', PasswordHelper::verify(trim($special), $h, '') === false);
check($g, 'unicode password passes the policy', PasswordHelper::policyError($special) === null);

$long = str_repeat('abcdefghij', 10) . 'END-1';
$h = PasswordHelper::hash($long);
check($g, 'no silent truncation (difference after byte 100)', PasswordHelper::verify(substr($long, 0, -1) . '2', $h, '') === false);
check($g, '64 characters accepted', PasswordHelper::policyError(substr(bin2hex(random_bytes(40)), 0, 64)) === null);
check($g, '128 characters accepted', PasswordHelper::policyError(substr(bin2hex(random_bytes(70)), 0, 128)) === null);
check($g, '129 characters rejected', PasswordHelper::policyError(substr(bin2hex(random_bytes(70)), 0, 129)) !== null);
check($g, 'input over 1024 bytes never verified', PasswordHelper::verify(str_repeat('a', 1025), $h, '') === false);
check($g, '14 characters rejected', PasswordHelper::policyError('Zq8#kLm2!pRt5w') !== null);
check($g, '15 characters accepted without composition rules', PasswordHelper::policyError('plmzaqokwsxijue') === null);
foreach (['aaaaaaaaaaaaaaaa', 'abcabcabcabcabcabc', '123456789012345', 'passwordpassword', 'Password123456!!',
          'qwertyuiopasdfgh', 'matkhau123456789'] as $i => $weak) {
    check($g, "common or trivial password #$i rejected", PasswordHelper::policyError($weak) !== null);
}
check($g, 'password made of the own e-mail name rejected', PasswordHelper::policyError('nguyenvanan2026', ['nguyenvanan']) !== null);
check($g, 'NUL byte rejected', PasswordHelper::policyError("abcdefgh\0ijklmnopq") !== null);

$salt = 'fixture_salt';
$md5 = md5($plain . $salt);
check($g, 'legacy md5+salt recognised and verified', PasswordHelper::classify($md5, $salt) === 'legacy'
    && PasswordHelper::verify($plain, $md5, $salt) === 'legacy');
check($g, 'legacy wrong password fails', PasswordHelper::verify('nope', $md5, $salt) === false);
check($g, 'md5 without salt is not accepted', PasswordHelper::classify($md5, '') === 'invalid');
$bcrypt = password_hash($plain, PASSWORD_BCRYPT, ['cost' => 4]);
check($g, 'truncated bcrypt is invalid and never verifies', PasswordHelper::classify(substr($bcrypt, 0, 32), 'x') === 'invalid'
    && PasswordHelper::verify($plain, substr($bcrypt, 0, 32), 'x') === false);
check($g, 'truncated argon2 is invalid', PasswordHelper::verify($plain, substr($hash, 0, 60), '') === false);
foreach (['', PasswordHelper::UNUSABLE, $plain, 'garbage'] as $i => $bad) {
    check($g, "malformed stored value #$i never verifies", PasswordHelper::verify($plain, $bad, 'x') === false);
}
check($g, 'older parameters are flagged for rehash', PasswordHelper::needsRehash($bcrypt) && !PasswordHelper::needsRehash($hash));
$temps = [];
for ($i = 0; $i < 200; $i++) $temps[PasswordHelper::temporary()] = true;
check($g, 'temporary passwords are unique, 20 characters', count($temps) === 200 && strlen(array_key_first($temps)) === 20);

// cookie settings per environment
define('URLROOT', 'http://127.0.0.1:8088/Apartment');
define('SESSION_IDLE_TIMEOUT', 1800);
define('SESSION_ABSOLUTE_TIMEOUT', 43200);
$source = file_get_contents(__DIR__ . '/../app/vanvo/helpers/SessionHelper.php');
eval(substr($source, strpos($source, 'class Session'), strpos($source, 'Session::start();') - strpos($source, 'class Session')));
$_SERVER['HTTPS'] = 'off';
$p = Session::cookieParams();
check('session', 'local HTTP: HttpOnly, SameSite=Lax, not Secure', $p['httponly'] && $p['samesite'] === 'Lax' && !$p['secure'] && $p['path'] === '/Apartment');
$_SERVER['HTTPS'] = 'on';
check('session', 'HTTPS request: cookie is Secure', Session::cookieParams()['secure'] === true);
