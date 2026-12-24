<?php
/**
 * Command line only, run by test-upload-security.ps1: storage containment and CSV rules that cannot be
 * reached through HTTP. Uses a throwaway directory given as argument; prints one line per check.
 *   php scripts/test-media-storage.php <work directory> <case>
 * Cases: storage, webroot, relative, junction (needs <work>/root/avatars to be a junction).
 */
if (PHP_SAPI !== 'cli') exit(1);
[, $work, $case] = $argv + [1 => '', 2 => ''];
$app = realpath(__DIR__ . '/../app/vanvo');
define('APPROOT', $app);
define('URLROOT', 'http://127.0.0.1:8088/Apartment');
$roots = ['storage' => "$work/root", 'junction' => "$work/root", 'webroot' => dirname($app) . '/public', 'relative' => 'media'];
define('MEDIA_ROOT', $roots[$case]);
require "$app/helpers/MediaStorage.php";
require "$app/helpers/UploadHelper.php";
require "$app/helpers/CsvHelper.php";

function check($name, $ok) {
    echo ($ok ? 'PASS' : 'FAIL'), "|$name\n";
}
function throws($work) {
    try { $work(); } catch (Exception $e) { return $e->getMessage(); }
    return null;
}

if ($case === 'webroot' || $case === 'relative') {
    check("$case media root is refused", throws(function () { MediaStorage::directory('avatars'); }) !== null);
    exit;
}
if ($case === 'junction') {
    check('a junction instead of the avatars directory is refused',
        throws(function () { MediaStorage::directory('avatars'); }) !== null);
    exit;
}

$a = MediaStorage::save('avatars', 'first', 'jpg');
$b = MediaStorage::save('avatars', 'second', 'jpg');
check('saved names are random and managed', $a !== $b && MediaStorage::isManaged($a) && MediaStorage::isManaged($b));
check('saving does not overwrite another file', file_get_contents(MediaStorage::path('avatars', $a)) === 'first');
check('a file of one kind is not found in the other', MediaStorage::path('buildings', $a) === null);

file_put_contents("$work/root/secret.txt", 'outside the kind directory');
file_put_contents("$work/root/avatars/legacy_1.jpg", 'legacy');
$bad = ['../secret.txt', '..\\secret.txt', "../avatars/$a", "$a/..", "$a\0.png", "$a\n", "$a.", "$a ", "$a::\$DATA",
        strtoupper($a), 'legacy_1.jpg', 'default_user.png', '', null, ['x']];
$found = 0;
foreach ($bad as $name) if (MediaStorage::path('avatars', $name) !== null) $found++;
check('traversal, Windows name variants and old names resolve to nothing', $found === 0);
check('unknown kind is refused', throws(function () { MediaStorage::directory('../x'); }) !== null);
check('delete leaves unmanaged files alone',
    !MediaStorage::delete('avatars', 'legacy_1.jpg') && !MediaStorage::delete('avatars', '../secret.txt')
    && is_file("$work/root/avatars/legacy_1.jpg") && is_file("$work/root/secret.txt"));
check('delete removes a managed file', MediaStorage::delete('avatars', $a) && MediaStorage::path('avatars', $a) === null);
check('old names get the placeholder URL, managed names the endpoint',
    MediaStorage::avatarUrl(4, 'avatar_4_1.jpg') === MediaStorage::avatarPlaceholder()
    && MediaStorage::avatarUrl(4, $b) === URLROOT . '/media/avatar/4'
    && MediaStorage::buildingUrl(1, null) === MediaStorage::buildingPlaceholder());

$columns = [CsvHelper::NAME, CsvHelper::PHONE, CsvHelper::EMAIL];
$rows = CsvHelper::parse("\xEF\xBB\xBFHọ và Tên;Số điện thoại;Email\r\n\"Nguyễn A\";912345678;a@example.test\r\n;;\r\nB;0900000000;b@example.test;extra\r\n", $columns, 3);
check('CSV: BOM, semicolon, blank rows and extra cells', count($rows) === 2 && $rows[0][0] === 'Nguyễn A' && $rows[1] === null);
check('CSV: non UTF-8 is refused', throws(function () use ($columns) { CsvHelper::parse("name,phone,email\nA\xC3,1,a", $columns, 3); }) !== null);
check('CSV: NUL bytes are refused', throws(function () use ($columns) { CsvHelper::parse("name,phone,email\nA\0,1,a", $columns, 3); }) !== null);
check('CSV: wrong column order is refused', throws(function () use ($columns) { CsvHelper::parse("phone,name,email\n1,A,a", $columns, 3); }) !== null);
check('CSV: header without data is refused', throws(function () use ($columns) { CsvHelper::parse("name,phone,email\n", $columns, 3); }) !== null);
$many = "name,phone,email\n" . str_repeat("x,1,y\n", CsvHelper::MAX_ROWS);
check('CSV: the row limit is inclusive', count(CsvHelper::parse($many, $columns, 3)) === CsvHelper::MAX_ROWS
    && throws(function () use ($columns, $many) { CsvHelper::parse($many . "x,1,y\n", $columns, 3); }) !== null);
check('CSV: names with markup or formulas are refused', CsvHelper::validName("Trần Thị B")
    && !CsvHelper::validName('=1+1') && !CsvHelper::validName('@x') && !CsvHelper::validName('<b>x') && !CsvHelper::validName('')
    && !CsvHelper::validName(str_repeat('a', 101)));
check('CSV: phone cells', CsvHelper::phone('912345678') === '0912345678' && CsvHelper::phone('0912.345.678') === '0912345678'
    && CsvHelper::phone('09ab') === '');
check('CSV: dates and gender', CsvHelper::date('2000-02-29') === '2000-02-29' && CsvHelper::date('2001-02-29') === null
    && CsvHelper::date('29/02/2000') === null && CsvHelper::date('') === '' && CsvHelper::gender('NỮ') === 'Nữ'
    && CsvHelper::gender('x') === null);
