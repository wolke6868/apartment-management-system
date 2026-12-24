<?php
// Command line checks of the shared connection, transactions, the e-mail rule and the UNIQUE index, on the
// TEST database. Called by test-authentication.ps1. Prints "PASS|FAIL<tab>group<tab>case".
// Rows it creates use phones 0000009xxx and are removed at the end.
if (PHP_SAPI !== 'cli') exit(1);
$app = __DIR__ . '/../app/vanvo';
require $app . '/config/config.php';
require $app . '/config/Database.php';
require $app . '/helpers/PasswordHelper.php';
require $app . '/helpers/Email.php';
require $app . '/models/UserModels.php';

$db = new Database();
function run($sql, array $params = []) {
    global $db;
    $db->query($sql);
    foreach ($params as $k => $v) $db->bind($k, $v);
    return $db->resultSet();
}
function insert($phone, $email) {
    run("INSERT INTO users (fullname, email, phone, password, role) VALUES ('DbTest', :e, :p, '!unset', 'resident')",
        [':e' => $email, ':p' => $phone]);
}
function rows($phone) { return (int)run('SELECT COUNT(*) AS n FROM users WHERE phone = :p', [':p' => $phone])[0]->n; }

// Child mode: die in the middle of a transaction.
if (($argv[1] ?? '') === 'die') {
    Database::transaction(function () { insert('0000009009', 'die@example.test'); exit(0); });
}
// Child mode: an uncaught exception while a function holds a secret argument.
if (($argv[1] ?? '') === 'trace') {
    function login_like($password) { throw new RuntimeException('boom'); }
    login_like('canary-secret-argument');
}

function check($group, $case, $ok) { echo ($ok ? 'PASS' : 'FAIL') . "\t$group\t$case\n"; }
function refused(callable $work) {
    try { $work(); } catch (PDOException $e) { return Database::isDuplicate($e); }
    return false;
}

try {
    $g = 'database';
    $other = new Database();
    $other->query('SELECT CONNECTION_ID() AS id');
    check($g, 'all models of a request share one connection', $other->single()->id == run('SELECT CONNECTION_ID() AS id')[0]->id);
    Database::transaction(function () { insert('0000009001', 'commit@example.test'); });
    check($g, 'a transaction commits', rows('0000009001') === 1);
    try {
        Database::transaction(function () {
            insert('0000009002', 'rollback@example.test');
            Database::transaction(function () { insert('0000009003', 'nested@example.test'); });
            throw new RuntimeException('stop');
        });
    } catch (RuntimeException $e) {}
    check($g, 'an exception rolls back, including the nested step', rows('0000009002') === 0 && rows('0000009003') === 0);
    Database::transaction(function () { insert('0000009004', 'after@example.test'); });
    check($g, 'the connection is usable after a rollback', rows('0000009004') === 1);
    exec('"' . PHP_BINARY . '" "' . __FILE__ . '" die');
    check($g, 'a request that dies inside a transaction leaves nothing and no lock', rows('0000009009') === 0);
    $out = [];
    exec('"' . PHP_BINARY . '" -d zend.exception_ignore_args=0 -d display_errors=1 "' . __FILE__ . '" trace 2>&1', $out);
    $text = implode("\n", $out);
    check($g, 'stack traces carry no call arguments (no password in the error log)',
        strpos($text, 'boom') !== false && strpos($text, 'canary-secret') === false);

    $g = 'email';
    check($g, 'blank address is stored as NULL', Email::normalize('   ') === null && Email::normalize(' a@example.test ') === 'a@example.test');
    check($g, 'non-ASCII, blanks and over-long addresses are refused',
        !Email::isValid('mánager@example.test') && !Email::isValid('a b@example.test') && !Email::isValid(str_repeat('a', 60) . '@' . str_repeat('b', 40) . '.test'));
    check($g, 'letter case does not make a different address', Email::key('A@Example.TEST') === Email::key('a@example.test'));
    insert('0000009011', 'dup@example.test');
    check($g, 'index refuses the same address', refused(function () { insert('0000009012', 'dup@example.test'); }));
    check($g, 'index refuses another letter case', refused(function () { insert('0000009013', 'DUP@Example.Test'); }));
    check($g, 'index refuses an accented variant (collation equivalence)', refused(function () { insert('0000009014', 'dúp@example.test'); }));
    check($g, 'index refuses a trailing blank', refused(function () { insert('0000009015', 'dup@example.test '); }));
    $users = new UserModels();
    $a = $users->createAccount('DbTest', '', '0000009016', 'resident', false);
    $b = $users->createAccount('DbTest', '  ', '0000009017', 'resident', false);
    check($g, 'several accounts without an address are allowed', $a['id'] > 0 && $b['id'] > 0
        && (int)run('SELECT COUNT(*) AS n FROM users WHERE id IN (:a, :b) AND email IS NULL', [':a' => $a['id'], ':b' => $b['id']])[0]->n === 2);
    check($g, 'duplicate inside a transaction leaves no partial data', refused(function () use ($users) {
        Database::transaction(function () use ($users) {
            $users->createAccount('DbTest', 'first@example.test', '0000009018', 'resident', false);
            $users->createAccount('DbTest', 'Dup@example.test', '0000009019', 'resident', false);
        });
    }) && rows('0000009018') === 0);
    try { $users->createAccount('DbTest', 'bad address', '0000009020', 'resident', false); $invalid = false; }
    catch (InvalidArgumentException $e) { $invalid = true; }
    check($g, 'the model refuses an invalid address', $invalid && rows('0000009020') === 0);
    check($g, 'NULL-address accounts cannot be found for login', $users->findLoginAccount('') === false);
} finally {
    run("DELETE FROM users WHERE phone LIKE '0000009%'");
}
