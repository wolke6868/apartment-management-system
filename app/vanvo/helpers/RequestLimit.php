<?php
/**
 * When a POST body exceeds post_max_size PHP drops all fields and files, which would later look like a
 * missing CSRF token. Such a request is answered here, before the session and the controllers.
 */
class RequestLimit {
    public static function enforce() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
        $length = $_SERVER['CONTENT_LENGTH'] ?? '';
        if ($length === '') {
            // A chunked body has no size to check. Browsers always send Content-Length for forms.
            if (!empty($_SERVER['HTTP_TRANSFER_ENCODING'])) self::refuse(411, 'Yêu cầu thiếu độ dài nội dung.');
            return;
        }
        $limit = self::bytes(ini_get('post_max_size'));
        if ($limit > 0 && (int)$length > $limit) {
            self::refuse(413, 'Dữ liệu gửi lên quá lớn. Ảnh tối đa 5 MB, file CSV tối đa 1 MB.');
        }
    }

    /** A PHP size setting such as 8M in bytes. */
    public static function bytes($value) {
        $units = ['K' => 1024, 'M' => 1048576, 'G' => 1073741824];
        return (int)$value * ($units[strtoupper(substr(trim((string)$value), -1))] ?? 1);
    }

    private static function refuse($status, $message) {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        exit($message);
    }
}
