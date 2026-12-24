<?php
/** Session configuration and lifecycle (see docs/AUTHENTICATION.md). */
class Session {
    public static function start() {
        if (session_status() !== PHP_SESSION_NONE) return;
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', (string)SESSION_ABSOLUTE_TIMEOUT);
        session_set_cookie_params(self::cookieParams());
        session_start();
        // A cross-site POST arrives without the SameSite=Lax cookie. Answering it with a new session
        // cookie would overwrite the visitor's real one and sign them out.
        if (!isset($_COOKIE[session_name()]) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            header_remove('Set-Cookie');
        }
        self::expire(time());
    }

    /** Secure is set when the site is configured or reached over HTTPS; local HTTP keeps working. */
    public static function cookieParams() {
        $https = parse_url(URLROOT, PHP_URL_SCHEME) === 'https'
            || (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
        return [
            'lifetime' => 0,
            'path'     => rtrim((string)parse_url(URLROOT, PHP_URL_PATH), '/') ?: '/',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    private static function expire($now) {
        if (!isset($_SESSION['user_id'])) return;
        if (!isset($_SESSION['login_at'], $_SESSION['last_seen'])
            || $now - $_SESSION['last_seen'] >= SESSION_IDLE_TIMEOUT
            || $now - $_SESSION['login_at'] >= SESSION_ABSOLUTE_TIMEOUT) {
            self::reset();
            return;
        }
        $_SESSION['last_seen'] = $now;
    }

    /** Starts the authenticated session: new id, no data carried over, new CSRF token. */
    public static function login($user) {
        self::reset();
        $_SESSION['user_id'] = (int)$user->id;
        $_SESSION['auth_version'] = (int)$user->auth_version;
        $_SESSION['login_at'] = $_SESSION['last_seen'] = time();
        $_SESSION['user_email'] = $user->email;
        $_SESSION['user_name'] = $user->fullname;
        $_SESSION['role'] = $user->role;
        $_SESSION['user_avatar'] = $user->avatar;
    }

    /** Drops all data and replaces the id; the request keeps a usable (anonymous) session. */
    public static function reset() {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    /** Logout: data, server file and cookie are removed. */
    public static function destroy() {
        $_SESSION = [];
        if (isset($_COOKIE[session_name()])) { // never expire a cookie the request did not carry
            $params = self::cookieParams();
            unset($params['lifetime']);
            setcookie(session_name(), '', ['expires' => time() - 3600] + $params);
        }
        session_destroy();
    }
}

Session::start();

function flash($name = '', $message = '', $class = 'success'){
    if(!empty($name)){
        // 1. KHI GÁN THÔNG BÁO (Ở Controller)
        if(!empty($message) && empty($_SESSION[$name])){
            if(!empty($_SESSION[$name])){
                unset($_SESSION[$name]);
            }
            if(!empty($_SESSION[$name. '_class'])){
                unset($_SESSION[$name. '_class']);
            }
            $_SESSION[$name] = $message;
            $_SESSION[$name. '_class'] = $class;
        } 
        // 2. KHI HIỂN THỊ THÔNG BÁO (Ở View)
        elseif(empty($message) && !empty($_SESSION[$name])){
            $class = !empty($_SESSION[$name. '_class']) ? $_SESSION[$name. '_class'] : 'success';
            $msgContent = $_SESSION[$name];

            // --- [LOGIC MỚI] TỰ ĐỘNG PHÁT HIỆN LỖI ---
            // Nếu nội dung có chữ "Lỗi", "thất bại", "Warning", tự động chuyển sang màu đỏ/vàng
            // kể cả khi Controller quên truyền tham số 'error'
            $lowerMsg = mb_strtolower($msgContent, 'UTF-8');
            if (strpos($lowerMsg, 'lỗi') !== false || strpos($lowerMsg, 'thất bại') !== false || strpos($lowerMsg, 'error') !== false) {
                $class = 'error';
            } elseif (strpos($lowerMsg, 'chú ý') !== false || strpos($lowerMsg, 'cảnh báo') !== false) {
                $class = 'warning';
            }
            // ------------------------------------------
            
            // Cấu hình giao diện dựa trên Class
            if($class == 'error' || $class == 'danger'){
                $icon = '<i class="fas fa-times-circle"></i>';
                $color = '#dc3545'; // Đỏ
                $title = 'Thất bại!';
            } elseif($class == 'warning'){
                $icon = '<i class="fas fa-exclamation-circle"></i>';
                $color = '#ffc107'; // Vàng
                $title = 'Cảnh báo!';
            } else {
                $icon = '<i class="fas fa-check-circle"></i>';
                $color = '#28a745'; // Xanh lá
                $title = 'Thành công!';
            }

            // In ra HTML Modal
            echo '
            <div class="custom-modal" id="msg-flash-modal" style="display:flex; position: fixed; z-index: 99999; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); align-items: center; justify-content: center;">
                <div class="modal-content" style="background: #fff; text-align: center; width: 450px; padding: 30px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); position: relative; animation: popIn 0.3s ease-out;">
                    
                    <div style="font-size: 4.5em; color: '.$color.'; margin-bottom: 15px;">
                        '.$icon.'
                    </div>
                    
                    <h2 style="color: '.$color.'; margin: 0 0 15px 0; font-size: 1.8em;">'.$title.'</h2>
                    
                    <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; color: #555; margin-bottom: 25px; font-size: 1.1em; border: 1px solid #eee;">
                        '.e($msgContent).'
                    </div>
                    
                    <button onclick="document.getElementById(\'msg-flash-modal\').remove();" 
                            style="background: #CF4B00; color: white; border: none; padding: 12px 40px; border-radius: 25px; font-weight: bold; font-size: 1em; cursor: pointer; transition: 0.2s; box-shadow: 0 4px 10px rgba(207, 75, 0, 0.2);">
                        Đã hiểu
                    </button>
                </div>
            </div>
            <style>
                @keyframes popIn { from{transform: scale(0.8); opacity:0;} to{transform: scale(1); opacity:1;} }
            </style>
            ';

            // Xóa session
            unset($_SESSION[$name]);
            unset($_SESSION[$name. '_class']);
        }
    }
}
?>
