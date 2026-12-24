<?php
class UsersControllers extends Controller {
    // One message for unknown e-mail, wrong password and unusable account.
    const LOGIN_FAILED = 'Thông tin đăng nhập chưa đúng';
    const LOGIN_THROTTLED = 'Bạn đã thử quá nhiều lần. Vui lòng đợi một lúc rồi thử lại.';

    public function __construct() {
        $this->userModel = $this->model('User');
        $this->throttle = $this->model('LoginThrottle');
    }

    public function login() {
        // Nếu đã đăng nhập thì chuyển hướng ngay
        if (Auth::user()) {
            $this->redirect('/dashboard');
        }

        $data = ['email' => '', 'email_err' => '', 'password_err' => '', 'login_err' => ''];

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();
            $data['email'] = trim($this->post('email'));
            $password = $this->post('password'); // used exactly as typed

            if ($data['email'] === '') { $data['email_err'] = 'Vui lòng nhập email'; }
            if ($password === '') { $data['password_err'] = 'Vui lòng nhập mật khẩu'; }

            if ($data['email_err'] === '' && $data['password_err'] === '') {
                $keys = LoginThrottleModels::loginKeys($data['email']);
                if (!$this->throttle->attempt($keys)) {
                    http_response_code(429);
                    $data['login_err'] = self::LOGIN_THROTTLED;
                } elseif ($user = $this->authenticate($data['email'], $password)) {
                    $this->throttle->succeeded($keys);
                    Session::login($user);
                    $this->redirect($user->must_change_password ? '/users/change_password' : '/dashboard');
                } else {
                    $data['login_err'] = self::LOGIN_FAILED;
                }
            }
        }
        $this->view('users/login', $data);
    }

    /** The account after any hash upgrade, or null. */
    private function authenticate($email, $password) {
        $user = $this->userModel->findLoginAccount($email);
        if (!$user || $user->reset_required || ($user->must_change_password && $user->temp_expired)) {
            PasswordHelper::dummyVerify($password);
            return null;
        }
        $type = PasswordHelper::verify($password, $user->password, $user->salt);
        if ($type === false) {
            if (PasswordHelper::classify($user->password, $user->salt) !== 'modern') PasswordHelper::dummyVerify($password);
            return null;
        }
        // Legacy MD5: store a modern hash now and require a new password.
        if ($type === 'legacy' || PasswordHelper::needsRehash($user->password)) {
            if (strlen($password) <= PasswordHelper::BCRYPT_MAX_BYTES || PasswordHelper::algorithm() !== PASSWORD_BCRYPT) {
                $this->userModel->upgradeHash($user->id, $user->password, $password, $type === 'legacy');
            } elseif ($type === 'legacy') {
                $this->userModel->requirePasswordChange($user->id); // bcrypt fallback cannot store it
            }
            $user = $this->userModel->getUserById($user->id);
        }
        return $user;
    }

    public function logout() {
        $this->requirePost();
        // Nothing to protect once the session has expired; a logged-in user must send a valid token.
        if (Auth::user()) Csrf::validate();
        Session::destroy();
        $this->redirect('/users/login');
    }

    // ... (Giữ nguyên phần Profile và Change Password của bạn ở dưới) ...
    public function profile() {
        $user_id = Auth::requireLogin()->id;
        $user = $this->userModel->getUserById($user_id);

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();
            $fullname = trim($this->post('fullname'));
            $phone = trim($this->post('phone'));

            if ($this->userModel->identifierTaken($phone, '', $user_id)) {
                flash('msg_flash', 'Lỗi: số điện thoại đã được dùng cho tài khoản khác.', 'error');
                $this->redirect('/users/profile');
            }

            try {
                $newAvatar = UploadHelper::storeImage('avatar', 'avatars'); // always the current account
            } catch (UploadException $e) {
                flash('msg_flash', 'Lỗi: ' . $e->getMessage(), 'error');
                $this->redirect('/users/profile');
            }

            $media = $this->model('Media');
            try {
                $oldAvatar = Database::transaction(function () use ($media, $user_id, $fullname, $phone, $newAvatar) {
                    $old = $media->lockAvatar($user_id);
                    $this->userModel->updateProfile($user_id, $fullname, $phone, $newAvatar);
                    return $old;
                });
            } catch (Throwable $e) {
                $this->removeMedia('avatars', $newAvatar);
                if (!($e instanceof PDOException) || !Database::isDuplicate($e)) {
                    error_log('Profile not updated, SQLSTATE ' . $e->getCode());
                    flash('msg_flash', 'Lỗi: không cập nhật được hồ sơ.', 'error');
                } else {
                    flash('msg_flash', 'Lỗi: số điện thoại đã được dùng cho tài khoản khác.', 'error');
                }
                $this->redirect('/users/profile');
            }
            if ($newAvatar !== null) {
                $_SESSION['user_avatar'] = $newAvatar;
                $this->removeMedia('avatars', $oldAvatar);
            }
            $_SESSION['user_name'] = $fullname;
            flash('msg_flash', 'Cập nhật hồ sơ thành công!', 'success');
            $this->redirect('/users/profile');
        }

        $data = ['user' => $user];
        $this->view('users/profile', $data);
    }

    /** Only ever changes the account of the current session; no user id is read from the request. */
    public function change_password() {
        $current = Auth::requireLogin();
        $forced = (bool)$current->must_change_password;
        $back = $forced ? '/users/change_password' : '/users/profile';

        if ($_SERVER['REQUEST_METHOD'] != 'POST') {
            if (!$forced) $this->redirect('/users/profile');
            $this->view('users/change_password');
            return;
        }
        Csrf::validate();
        $old = $this->post('current_password');
        $new = $this->post('new_password');
        $confirm = $this->post('confirm_password');
        $user = $this->userModel->getUserById($current->id);
        $keys = ['pw' => (string)$current->id];

        if (!$this->throttle->attempt($keys)) {
            http_response_code(429);
            $error = self::LOGIN_THROTTLED;
        } elseif (PasswordHelper::verify($old, $user->password, $user->salt) === false) {
            $error = 'Mật khẩu hiện tại không đúng.';
        } else {
            $this->throttle->succeeded($keys);
            if ($new !== $confirm) {
                $error = 'Mật khẩu xác nhận không khớp.';
            } elseif ($new === $old) {
                $error = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
            } else {
                $error = PasswordHelper::policyError($new,
                    [explode('@', (string)$user->email)[0], (string)$user->phone, (string)$user->fullname]);
            }
        }

        if ($error !== null) {
            flash('msg_flash', $error, 'error');
            if (http_response_code() === 429) {
                $this->view('users/change_password');
                return;
            }
            $this->redirect($back);
        }

        $this->userModel->changePassword($user->id, $new);
        Session::login($this->userModel->getUserById($user->id)); // new id; other sessions are now invalid
        flash('msg_flash', 'Đổi mật khẩu thành công!');
        $this->redirect($forced ? '/dashboard' : '/users/profile');
    }

    private function post($name) {
        $value = $_POST[$name] ?? '';
        return is_string($value) ? $value : '';
    }

}
?>
