<?php
class ManagerModels {
    private $db;

    public function __construct() {
        $this->db = new Database();
    }

    // 1. Lấy tất cả Manager (User có role = manager)
//     public function getAllManagers() {
//     $this->db->query("
//         SELECT 
//             u.*,
//             GROUP_CONCAT(b.name SEPARATOR ', ') AS building_names
//         FROM users u
//         LEFT JOIN building_managers bm ON u.id = bm.manager_id
//         LEFT JOIN buildings b ON b.id = bm.building_id
//         WHERE u.role = 'manager'
//         GROUP BY u.id
//         ORDER BY u.id DESC
//     ");
//     return $this->db->resultSet();
// }
public function getAllManagers() {
    $this->db->query("
        SELECT 
            u.*,
            GROUP_CONCAT(b.name SEPARATOR ', ') AS building_names,
            COUNT(b.id) AS total_buildings
        FROM users u
        LEFT JOIN building_managers bm ON u.id = bm.manager_id
        LEFT JOIN buildings b ON b.id = bm.building_id
        WHERE u.role = 'manager'
        GROUP BY u.id
        ORDER BY u.id DESC
    ");
    return $this->db->resultSet();
}



    // 2. Tìm User theo số điện thoại (Dùng cho Import/Check trùng)
    public function findUserByPhone($phone) {
        $this->db->query("SELECT * FROM users WHERE phone = :phone");
        $this->db->bind(':phone', $phone);
        return $this->db->single();
    }

    // 3. Tạo Manager mới
    public function createManager($fullname, $email, $phone, $password) {
        $this->db->query("INSERT INTO users (fullname, email, phone, password, role, salt) 
                          VALUES (:name, :email, :phone, :pass, 'manager', :salt)");

        // Legacy MD5 + salt, kept to match the current login logic (to be replaced in P0 Authentication).
        // The salt is generated per account instead of being hardcoded.
        $salt = uniqid();
        $hashed_pass = md5($password . $salt);
        $this->db->bind(':salt', $salt);

        $this->db->bind(':name', $fullname);
        $this->db->bind(':email', $email);
        $this->db->bind(':phone', $phone);
        $this->db->bind(':pass', $hashed_pass);

        if ($this->db->execute()) {
            return $this->db->lastInsertId();
        } else {
            return false;
        }
    }

    // =========================================================
    // PHẦN QUAN TRỌNG: PHÂN CÔNG VÀO BẢNG 'building_managers'
    // =========================================================

    // 4. Gán Manager vào Tòa nhà
    public function assignManagerToBuilding($user_id, $building_id) {
        // Kiểm tra xem đã tồn tại chưa
        $this->db->query("SELECT id FROM building_managers WHERE manager_id = :uid AND building_id = :bid");
        $this->db->bind(':uid', $user_id);
        $this->db->bind(':bid', $building_id);
        
        if($this->db->single()) {
            return true; // Đã có rồi thì coi như thành công
        }

        // Nếu chưa có thì Insert vào bảng building_managers
        $this->db->query("INSERT INTO building_managers (manager_id, building_id) VALUES (:uid, :bid)");
        $this->db->bind(':uid', $user_id);
        $this->db->bind(':bid', $building_id);
        return $this->db->execute();
    }

    // 5. Gỡ Manager khỏi Tòa nhà
    public function removeManagerFromBuilding($user_id, $building_id) {
        $this->db->query("DELETE FROM building_managers WHERE manager_id = :uid AND building_id = :bid");
        $this->db->bind(':uid', $user_id);
        $this->db->bind(':bid', $building_id);
        return $this->db->execute();
    }

    // 6. Lấy danh sách ID các tòa nhà mà Manager đang quản lý (Dùng cho checkbox khi Edit)
    public function getBuildingIdsByManager($user_id) {
        $this->db->query("SELECT building_id FROM building_managers WHERE manager_id = :uid");
        $this->db->bind(':uid', $user_id);
        $rows = $this->db->resultSet();
        
        $ids = [];
        foreach($rows as $row) {
            $ids[] = $row->building_id;
        }
        return $ids;
    }
    
    // 7. Đồng bộ phân công (Dùng trong trang Edit Manager)
    // Xóa hết cái cũ, thêm cái mới
    public function syncAssignments($user_id, $building_ids_array) {
        // Xóa tất cả phân công cũ của ông này
        $this->db->query("DELETE FROM building_managers WHERE manager_id = :uid");
        $this->db->bind(':uid', $user_id);
        $this->db->execute();

        // Thêm lại các tòa nhà được chọn
        if(!empty($building_ids_array)) {
            foreach($building_ids_array as $bid) {
                $this->assignManagerToBuilding($user_id, $bid);
            }
        }
    }

    // 8. Lấy thông tin Manager theo ID
    public function getManagerById($id) {
        $this->db->query("SELECT * FROM users WHERE id = :id AND role = 'manager'");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    // 9. Cập nhật thông tin Manager
    public function updateManager($id, $fullname, $email, $phone, $avatar = null) {
        if($avatar) {
            $sql = "UPDATE users SET fullname = :name, email = :email, phone = :phone, avatar = :avatar WHERE id = :id";
        } else {
            $sql = "UPDATE users SET fullname = :name, email = :email, phone = :phone WHERE id = :id";
        }
        
        $this->db->query($sql);
        $this->db->bind(':id', $id);
        $this->db->bind(':name', $fullname);
        $this->db->bind(':email', $email);
        $this->db->bind(':phone', $phone);
        if($avatar) $this->db->bind(':avatar', $avatar);
        
        return $this->db->execute();
    }
    
    // 10. Lấy tất cả tòa nhà (Để hiển thị list checkbox)
    public function getAllBuildings() {
        $this->db->query("SELECT * FROM buildings");
        return $this->db->resultSet();
    }

    public function deleteManager($id) {
        $this->db->query("DELETE FROM users WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }
}
?>