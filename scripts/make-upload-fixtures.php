<?php
/**
 * Command line only: writes the harmless fake files used by test-upload-security.ps1.
 *   php scripts/make-upload-fixtures.php <output directory>
 * Nothing here is executable code; the "script" fixtures contain only a PHP comment.
 */
if (PHP_SAPI !== 'cli') exit(1);
$dir = $argv[1] ?? '';
if ($dir === '' || (!is_dir($dir) && !mkdir($dir, 0700, true))) exit(1);

function picture($width, $height, $noise = false) {
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
    if ($noise) {
        mt_srand(1);
        for ($i = 0; $i < $width * $height; $i++) imagesetpixel($image, $i % $width, intdiv($i, $width), mt_rand(0, 0xFFFFFF));
    }
    return $image;
}
function encoded($function, $image) {
    ob_start();
    $function($image);
    return ob_get_clean();
}
function put($name, $bytes) {
    global $dir;
    file_put_contents("$dir/$name", $bytes);
}

$marker = '<?php /* ZZ-APPENDED-MARKER harmless */ ?>';
$jpeg = encoded('imagejpeg', picture(60, 40));

// EXIF block: orientation 6 (rotate 90) and a fake "personal" text
$artist = "ZZ-PERSONAL-METADATA\0";
$tiff = "II*\0" . pack('V', 8) . pack('v', 2)
      . pack('vvVvv', 0x0112, 3, 1, 6, 0)
      . pack('vvVV', 0x013B, 2, strlen($artist), 8 + 2 + 2 * 12 + 4)
      . pack('V', 0) . $artist;
$app1 = "\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\0\0" . $tiff;
put('ok.jpg', substr($jpeg, 0, 2) . $app1 . substr($jpeg, 2) . $marker);

$image = picture(32, 32);
imagealphablending($image, false);
imagesavealpha($image, true);
imagefilledrectangle($image, 0, 0, 15, 15, imagecolorallocatealpha($image, 0, 0, 0, 127));
$png = encoded('imagepng', $image);
$text = "Comment\0ZZ-PERSONAL-METADATA";
$chunk = pack('N', strlen($text)) . 'tEXt' . $text . pack('N', crc32('tEXt' . $text));
put('ok.png', substr($png, 0, 33) . $chunk . substr($png, 33) . $marker);
put('ok.webp', encoded('imagewebp', picture(48, 32)));
put('limit.png', encoded('imagepng', picture(4000, 2000)));

put('empty.jpg', '');
put('text.jpg', 'This is not an image. ' . str_repeat('abc ', 50));
put('wrongext.png', $jpeg);
put('image.gif', encoded('imagegif', picture(20, 20)));
put('vector.svg', '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');
put('page.html', '<!DOCTYPE html><html><body>fixture</body></html>');
put('script.php', $marker);
put('script.jpg', $marker);
put('archive.zip', "PK\x05\x06" . str_repeat("\0", 18));
$noisy = encoded('imagejpeg', picture(120, 120, true));
put('truncated.jpg', substr($noisy, 0, intdiv(strlen($noisy), 2)));
$noisyPng = encoded('imagepng', picture(120, 120, true));
put('truncated.png', substr($noisyPng, 0, intdiv(strlen($noisyPng), 2)));
$noisyWebp = encoded('imagewebp', picture(120, 120, true));
put('truncated.webp', substr($noisyWebp, 0, intdiv(strlen($noisyWebp), 2)));
// WebP is refused before decoding (Lead decision, PROMPT 008B): complete container with damaged data
put('corrupt.webp', substr($noisyWebp, 0, 30) . str_repeat("\xFF", strlen($noisyWebp) - 30));
put('header-only.jpg', substr($jpeg, 0, 24));
put('exact5mb.jpg', $jpeg . str_repeat("\0", 5 * 1024 * 1024 - strlen($jpeg)));
put('toolarge.jpg', $jpeg . str_repeat("\0", 5 * 1024 * 1024));
put('toowide.png', encoded('imagepng', picture(4097, 10)));
put('toomanypixels.png', encoded('imagepng', picture(3000, 3000)));
echo "ok\n";
