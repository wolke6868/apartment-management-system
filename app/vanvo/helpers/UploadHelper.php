<?php
/** A rejected upload. The message is shown to the user and never contains a server path. */
class UploadException extends Exception {}

/**
 * The only way an uploaded image is stored: checked, decoded with GD and written again as a new file.
 * The bytes and the file name sent by the client are never kept.
 */
class UploadHelper {
    const MAX_BYTES = 5242880;      // 5 MiB
    const MAX_SIDE = 4096;          // pixels
    const MAX_PIXELS = 8000000;

    const EXTENSIONS = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    private static $decoding = false;

    /**
     * One file of $_FILES, checked for shape, PHP upload error, origin and size. Null if the field is absent
     * or no file was chosen.
     */
    public static function received($field, $maxBytes) {
        if (!isset($_FILES[$field])) return null;
        $file = $_FILES[$field];
        foreach (['name', 'tmp_name', 'error', 'size'] as $key) {
            // Arrays here mean a crafted or multi-file request.
            if (!isset($file[$key]) || is_array($file[$key])) throw new UploadException('Dữ liệu tải lên không hợp lệ.');
        }
        $error = (int)$file['error'];
        if ($error === UPLOAD_ERR_NO_FILE) return null;
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) throw new UploadException(self::tooLarge($maxBytes));
        if ($error !== UPLOAD_ERR_OK) {
            error_log('Upload failed with PHP error code ' . $error);
            throw new UploadException('Tải file lên không thành công. Vui lòng thử lại.');
        }
        if (!is_uploaded_file($file['tmp_name'])) throw new UploadException('Dữ liệu tải lên không hợp lệ.');
        clearstatcache(true, $file['tmp_name']);
        $size = filesize($file['tmp_name']);
        if (!$size) throw new UploadException('File rỗng.');
        if ($size > $maxBytes) throw new UploadException(self::tooLarge($maxBytes));
        return $file;
    }

    public static function extension($name) {
        if (preg_match('/[\x00-\x1f]/', $name)) throw new UploadException('Tên file không hợp lệ.');
        return strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    /**
     * Stores the image of a form field. Returns the new file name, or null when no file was chosen.
     * Throws UploadException for a rejected file; nothing is stored in that case.
     */
    public static function storeImage($field, $kind) {
        $file = self::received($field, self::MAX_BYTES);
        if ($file === null) return null;

        $extension = self::extension($file['name']);
        $allowed = 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.';
        if (!isset(self::EXTENSIONS[$extension])) throw new UploadException($allowed);

        $path = $file['tmp_name'];
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path); // never the type the client sent
        if (!in_array($mime, self::EXTENSIONS, true)) throw new UploadException($allowed);
        if (self::EXTENSIONS[$extension] !== $mime) throw new UploadException('Phần mở rộng không khớp với nội dung ảnh.');

        // Header only: refuse large dimensions before anything is decoded.
        $info = @getimagesize($path);
        if (!$info || $info['mime'] !== $mime || $info[0] < 1 || $info[1] < 1) {
            throw new UploadException('File ảnh bị lỗi hoặc không đọc được.');
        }
        [$width, $height] = $info;
        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            throw new UploadException('Ảnh quá lớn: tối đa ' . self::MAX_SIDE . ' pixel mỗi cạnh và '
                . (self::MAX_PIXELS / 1000000) . ' triệu pixel.');
        }
        // libgd ends the request with a fatal error for some incomplete WebP files: check the container first.
        if ($mime === 'image/webp' && !self::completeWebp(file_get_contents($path))) {
            throw new UploadException('File ảnh bị lỗi hoặc không đọc được.');
        }
        if (!self::enoughMemory($width * $height)) throw new UploadException('Máy chủ không đủ bộ nhớ để xử lý ảnh này.');

        $format = array_search($mime, MediaStorage::TYPES, true);
        $bytes = self::reencode($path, $format);
        try {
            return MediaStorage::save($kind, $bytes, $format);
        } catch (RuntimeException $e) {
            error_log('Image not stored: ' . $e->getMessage());
            throw new UploadException('Không lưu được ảnh. Vui lòng liên hệ quản trị viên.');
        }
    }

    /** Decoded pixels written as a new file: EXIF and any other extra content are gone. */
    private static function reencode($path, $format) {
        // A damaged JPEG must fail instead of being padded with grey.
        ini_set('gd.jpeg_ignore_warning', '0');
        $display = self::guardFatal();
        set_error_handler(function () { return true; }); // GD warnings contain the temporary path
        try {
            $decoders = ['jpg' => 'imagecreatefromjpeg', 'png' => 'imagecreatefrompng', 'webp' => 'imagecreatefromwebp'];
            $image = $decoders[$format]($path);
            if (!$image) throw new UploadException('File ảnh bị lỗi hoặc không đọc được.');
            if ($format === 'jpg') {
                $image = self::orient($image, $path);
            } else {
                imagepalettetotruecolor($image);
                imagealphablending($image, false);
                imagesavealpha($image, true);
            }
            ob_start();
            $ok = $format === 'jpg' ? imagejpeg($image, null, 85)
                : ($format === 'png' ? imagepng($image, null, 6) : imagewebp($image, null, 85));
            $bytes = ob_get_clean();
            if (!$ok || $bytes === '') throw new UploadException('Không xử lý được ảnh.');
            return $bytes;
        } finally {
            self::$decoding = false;
            ini_set('display_errors', $display);
            restore_error_handler();
        }
    }

    /** A still WebP whose RIFF container and chunks are all present in the file. */
    private static function completeWebp($data) {
        if (strlen($data) < 20 || substr($data, 0, 4) !== 'RIFF' || substr($data, 8, 4) !== 'WEBP') return false;
        $end = unpack('V', substr($data, 4, 4))[1] + 8;
        if ($end > strlen($data)) return false;
        $found = false;
        for ($at = 12; $at + 8 <= $end; $at += 8 + $size + ($size & 1)) {
            $type = substr($data, $at, 4);
            $size = unpack('V', substr($data, $at + 4, 4))[1];
            if ($at + 8 + $size > $end || $type === 'ANIM' || $type === 'ANMF') return false;
            if ($type === 'VP8 ' || $type === 'VP8L') $found = true;
        }
        return $found;
    }

    /**
     * A fatal error while decoding cannot be caught. Nothing has been stored or written to the database at
     * that point; answer with a plain message instead of a page that would show server paths.
     */
    private static function guardFatal() {
        self::$decoding = true;
        register_shutdown_function(function () {
            if (!self::$decoding || headers_sent()) return;
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'File ảnh bị lỗi hoặc không đọc được. Chưa thay đổi gì.';
        });
        return ini_set('display_errors', '0');
    }

    /** Applies the EXIF orientation of a phone photo, which is lost with the metadata. */
    private static function orient($image, $path) {
        if (!function_exists('exif_read_data')) return $image;
        $exif = @exif_read_data($path);
        $orientation = (int)($exif['Orientation'] ?? 1);
        $angles = [3 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90];
        if (isset($angles[$orientation])) $image = imagerotate($image, $angles[$orientation], 0);
        if (in_array($orientation, [2, 5, 7], true)) imageflip($image, IMG_FLIP_HORIZONTAL);
        if ($orientation === 4) imageflip($image, IMG_FLIP_VERTICAL);
        return $image;
    }

    /** About 5 bytes per pixel, twice (rotation makes a copy), plus room for the encoded result. */
    private static function enoughMemory($pixels) {
        $limit = ini_get('memory_limit');
        if ($limit === '-1') return true;
        $units = ['K' => 1024, 'M' => 1048576, 'G' => 1073741824];
        $bytes = (int)$limit * ($units[strtoupper(substr($limit, -1))] ?? 1);
        return $pixels * 5 * 2 + 16 * 1048576 < $bytes - memory_get_usage();
    }

    private static function tooLarge($maxBytes) {
        return 'File quá lớn (tối đa ' . round($maxBytes / 1048576) . ' MB).';
    }
}
