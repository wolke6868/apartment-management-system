<?php
class UserModels {
    private $db;

    public function __construct() {
        $this->db = new Database();
    }

    // 1. Tìm user bằng Email
    public function findUserByEmail($email) {
        $this->db->query("SELECT * FROM users WHERE email = :email");
        $this->db->bind(':email', $email);
        return $this->db->single();
    }

    // 2. Tìm user bằng Số điện thoại
    public function findUserByPhone($phone) {
        $this->db->query("SELECT * FROM users WHERE phone = :phone");
        $this->db->bind(':phone', $phone);
        return $this->db->single(); // Trả về object user hoặc false
    }

    // 3. Lấy thông tin user bằng ID
    public function getUserById($id) {
        $this->db->query("SELECT * FROM users WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    // 4. [QUAN TRỌNG] HÀM TẠO USER MỚI (Đã thêm Salt)
    public function createUser($data) {
        // Thêm cột 'salt' vào câu lệnh INSERT
        $this->db->query('INSERT INTO users (fullname, email, phone, password, salt, role, avatar) VALUES (:name, :email, :phone, :pass, :salt, :role, :avatar)');
        
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':email', $data['email']);
        $this->db->bind(':phone', $data['phone']);
        $this->db->bind(':pass', $data['password']);
        
        // Bind Salt (Cái mà file cũ của bạn bị thiếu)
        $this->db->bind(':salt', isset($data['salt']) ? $data['salt'] : ''); 
        
        $this->db->bind(':role', $data['role']);
        $this->db->bind(':avatar', $data['avatar']);

        if ($this->db->execute()) {
            return $this->db->lastInsertId(); // Trả về ID để dùng cho bảng residents
        } else {
            return false;
        }
    }

    // 5. Cập nhật Profile
    public function updateProfile($id, $fullname, $phone, $avatar = null) {
        if($avatar) {
            $sql = "UPDATE users SET fullname = :name, phone = :phone, avatar = :avatar WHERE id = :id";
        } else {
            $sql = "UPDATE users SET fullname = :name, phone = :phone WHERE id = :id";
        }
        $this->db->query($sql);
        $this->db->bind(':id', $id);
        $this->db->bind(':name', $fullname);
        $this->db->bind(':phone', $phone);
        if($avatar) {
            $this->db->bind(':avatar', $avatar);
        }
        return $this->db->execute();
    }

    // 6. Cập nhật mật khẩu
    public function updatePassword($id, $newPassword) {
        // Lưu ý: Nếu đổi pass ở đây mà muốn dùng MD5 thì controller phải xử lý hash trước
        $this->db->query('UPDATE users SET password = :password WHERE id = :id');
        $this->db->bind(':password', $newPassword);
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }
    
    // 7. Get User By Email (Giống hàm 1 nhưng giữ lại để tránh lỗi code cũ gọi)
    public function getUserByEmail($email) {
        $this->db->query("SELECT * FROM users WHERE email = :email");
        $this->db->bind(':email', $email);
        return $this->db->single();
    }
}
?>