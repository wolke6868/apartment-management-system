<?php
class Csrf {
    public static function getToken() {
        if (!isset($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    public static function field() {
        $token = self::getToken();
        echo '<input type="hidden" name="csrf_token" value="' . e($token) . '">';
    }
    public static function validate() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $sent = $_POST['csrf_token'] ?? null;
            $expected = $_SESSION['csrf_token'] ?? null;
            if (!is_string($sent) || !is_string($expected) || !hash_equals($expected, $sent)) {
                http_response_code(403);
                header('Content-Type: text/html; charset=utf-8');
                die('LỖI BẢO MẬT: CSRF Token không hợp lệ!');
            }
        }
    }
}
?>
