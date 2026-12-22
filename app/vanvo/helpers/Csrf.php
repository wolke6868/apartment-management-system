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
        echo '<input type="hidden" name="csrf_token" value="' . $token . '">';
    }
    public static function validate() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
                die('LỖI BẢO MẬT: CSRF Token không hợp lệ!');
            }
        }
    }
}
?>