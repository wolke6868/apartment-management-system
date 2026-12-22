<?php
class UsersControllers extends Controller {
    public function __construct() {
        $this->userModel = $this->model('User');
    }

    public function login() {
        // Nếu đã đăng nhập thì chuyển hướng ngay
        if (isset($_SESSION['user_id'])) {
            $this->redirectBasedOnRole($_SESSION['role']);
            return;
        }

        // Xử lý khi Submit Form
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            
            // 1. Sanitize dữ liệu
            $_POST = filter_input_array(INPUT_POST, FILTER_SANITIZE_STRING);
            
            $data = [
                'email' => trim($_POST['email']),
                'password' => trim($_POST['password']),
                'email_err' => '',
                'password_err' => ''
            ];

            // 2. Validate
            if (empty($data['email'])) { $data['email_err'] = 'Vui lòng nhập email'; }
            if (empty($data['password'])) { $data['password_err'] = 'Vui lòng nhập mật khẩu'; }

            // 3. Tìm User
            $user = $this->userModel->getUserByEmail($data['email']);
            if (!$user) { $data['email_err'] = 'Email không tồn tại'; }

            // 4. Nếu không có lỗi form & tìm thấy user -> Check Pass
            if (empty($data['email_err']) && empty($data['password_err']) && $user) {
                
                $isPasswordCorrect = false;

                // TRƯỜNG HỢP 1: Tài khoản Resident (Hash mới - Bcrypt)
                // Dấu hiệu: Trong DB mật khẩu bắt đầu bằng $2y$...
                if (password_verify($data['password'], $user->password)) {
                    $isPasswordCorrect = true;
                } 
                
                // TRƯỜNG HỢP 2: Tài khoản cũ Admin/Manager (MD5 + Salt)
                // Dấu hiệu: Có salt trong DB
                elseif (!empty($user->salt) && md5($data['password'] . $user->salt) == $user->password) {
                    $isPasswordCorrect = true;
                    
                    // (Tùy chọn) Cập nhật lên bảo mật mới để lần sau đăng nhập nhanh hơn
                    $newHash = password_hash($data['password'], PASSWORD_DEFAULT);
                    // $this->userModel->updatePassword($user->id, $newHash); 
                }

                if ($isPasswordCorrect) {
                    // Đăng nhập thành công -> Tạo Session
                    $this->createUserSession($user);
                } else {
                    $data['password_err'] = 'Mật khẩu không đúng';
                    $this->view('users/login', $data);
                }

            } else {
                $this->view('users/login', $data);
            }

        } else {
            // Init data cho GET request
            $data = [
                'email' => '',
                'password' => '',
                'email_err' => '',
                'password_err' => ''
            ];
            $this->view('users/login', $data);
        }
    }

    public function createUserSession($user) {
        $_SESSION['user_id'] = $user->id;
        $_SESSION['user_email'] = $user->email;
        $_SESSION['user_name'] = $user->fullname;
        $_SESSION['role'] = $user->role;
        $_SESSION['user_avatar'] = $user->avatar;
        
        $this->redirectBasedOnRole($user->role);
    }

    public function redirectBasedOnRole($role) {
        // [QUAN TRỌNG] Tất cả đều đưa về Dashboard chung
        // DashboardControllers sẽ chịu trách nhiệm phân luồng (Admin, Manager hay Resident)
        header('location: ' . URLROOT . '/dashboard');
    }

    public function logout() {
        unset($_SESSION['user_id']);
        unset($_SESSION['user_email']);
        unset($_SESSION['user_name']);
        unset($_SESSION['role']);
        unset($_SESSION['user_avatar']);
        session_destroy();
        header('location: ' . URLROOT . '/users/login');
    }

    // ... (Giữ nguyên phần Profile và Change Password của bạn ở dưới) ...
    public function profile() {
        if (!isset($_SESSION['user_id'])) {
            header('location: ' . URLROOT . '/users/login');
            exit;
        }

        $user_id = $_SESSION['user_id'];
        $user = $this->userModel->getUserById($user_id);

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $fullname = trim($_POST['fullname']);
            $phone = trim($_POST['phone']);
            $avatarPath = null;

            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === 0) {
                $allowed = ['jpg', 'jpeg', 'png', 'gif'];
                $filename = $_FILES['avatar']['name'];
                $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

                if (in_array($ext, $allowed)) {
                    $newFilename = 'avatar_' . $user_id . '_' . time() . '.' . $ext;
                    $uploadDir = 'public/images/avatars/';
                    if (!file_exists($uploadDir)) mkdir($uploadDir, 0777, true);
                    if (move_uploaded_file($_FILES['avatar']['tmp_name'], $uploadDir . $newFilename)) {
                        $avatarPath = $newFilename;
                        $_SESSION['user_avatar'] = $newFilename; 
                    }
                }
            }

            if ($this->userModel->updateProfile($user_id, $fullname, $phone, $avatarPath)) {
                $_SESSION['user_name'] = $fullname;
                flash('msg_flash', 'Cập nhật hồ sơ thành công!', 'success');
                header('location: ' . URLROOT . '/users/profile');
                exit;
            } else {
                flash('msg_flash', 'Có lỗi xảy ra', 'error');
            }
        }

        $data = ['user' => $user];
        $this->view('users/profile', $data);
    }

    public function change_password() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $data = [
                'id' => $_SESSION['user_id'],
                'current_password' => trim($_POST['current_password']),
                'new_password' => trim($_POST['new_password']),
                'confirm_password' => trim($_POST['confirm_password'])
            ];

            if ($data['new_password'] != $data['confirm_password']) {
                flash('msg_flash', 'Mật khẩu xác nhận không khớp.', 'error');
                header('location: ' . URLROOT . '/users/profile');
                exit;
            }

            if (strlen($data['new_password']) < 6) {
                flash('msg_flash', 'Mật khẩu mới phải có ít nhất 6 ký tự.', 'error');
                header('location: ' . URLROOT . '/users/profile');
                exit;
            }

            $currentUser = $this->userModel->getUserById($data['id']);

            // Kiểm tra mật khẩu cũ (Hỗ trợ cả 2 loại)
            $checkOldPass = false;
            if (password_verify($data['current_password'], $currentUser->password)) {
                $checkOldPass = true;
            } elseif (!empty($currentUser->salt) && md5($data['current_password'] . $currentUser->salt) == $currentUser->password) {
                $checkOldPass = true;
            }

            if ($checkOldPass) {
                // Luôn lưu mật khẩu mới bằng Bcrypt
                $new_password_hash = password_hash($data['new_password'], PASSWORD_DEFAULT);

                if ($this->userModel->updatePassword($data['id'], $new_password_hash)) {
                    flash('msg_flash', 'Đổi mật khẩu thành công!');
                } else {
                    flash('msg_flash', 'Có lỗi xảy ra.', 'error');
                }
            } else {
                flash('msg_flash', 'Mật khẩu hiện tại không đúng.', 'error');
            }
            header('location: ' . URLROOT . '/users/profile');
        } else {
            header('location: ' . URLROOT . '/users/profile');
        }
    }
}
?>