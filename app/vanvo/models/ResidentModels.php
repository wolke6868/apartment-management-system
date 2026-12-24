<?php
class ResidentModels extends Database {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    // 1. Lấy danh sách cư dân (Scope theo tòa nhà - Many to Many)
    public function getResidentsByBuildingScope($building_id) {
        $sql = "SELECT r.*, 
                       CASE 
                           WHEN a.building_id = :bid THEN a.full_room_name 
                           ELSE NULL 
                       END as full_room_name
                FROM residents r
                JOIN resident_building rb ON r.id = rb.resident_id
                LEFT JOIN apartments a ON r.id = a.resident_id
                WHERE rb.building_id = :bid
                ORDER BY r.created_at DESC";
        
        $this->db->query($sql);
        $this->db->bind(':bid', $building_id);
        return $this->db->resultSet();
    }

    // 2. Tìm cư dân theo SĐT
    public function findResidentByPhone($phone) {
        $this->db->query("SELECT * FROM residents WHERE phone = :phone");
        $this->db->bind(':phone', $phone);
        return $this->db->single();
    }

    /** True if another resident profile (not $exceptId) uses this phone or non-empty e-mail. */
    public function identifierTaken($phone, $email, $exceptId = 0) {
        $this->db->query("SELECT id FROM residents WHERE id <> :id AND (phone = :phone OR (:e1 <> '' AND email = :e2)) LIMIT 1");
        $this->db->bind(':id', (int)$exceptId);
        $this->db->bind(':phone', $phone);
        $this->db->bind(':e1', $email);
        $this->db->bind(':e2', $email);
        return (bool)$this->db->single();
    }

    /** True if a resident profile belongs to this account. */
    public function hasProfile($user_id) {
        $this->db->query("SELECT id FROM residents WHERE user_id = :uid LIMIT 1");
        $this->db->bind(':uid', $user_id);
        return (bool)$this->db->single();
    }

    // 3. Kiểm tra xem cư dân đã ở trong tòa nhà chưa
    public function checkResidentInBuilding($resident_id, $building_id) {
        $this->db->query("SELECT id FROM resident_building WHERE resident_id = :rid AND building_id = :bid");
        $this->db->bind(':rid', $resident_id);
        $this->db->bind(':bid', $building_id);
        $row = $this->db->single();
        return ($row) ? true : false;
    }

    // 4. Thêm cư dân mới (Thông tin cơ bản)
    public function addResident($data) {
        $sql = "INSERT INTO residents (user_id, fullname, phone, id_card, email, dob, gender) 
                VALUES (:uid, :name, :phone, :card, :email, :dob, :gender)";
        $this->db->query($sql);
        
        $this->db->bind(':uid', $data['user_id']);
        $this->db->bind(':name', $data['fullname']);
        $this->db->bind(':phone', $data['phone']);
        $this->db->bind(':card', $data['id_card']);
        $this->db->bind(':email', $data['email']);
        $this->db->bind(':dob', $data['dob']);
        $this->db->bind(':gender', $data['gender']);
        
        if ($this->db->execute()) {
            return $this->db->lastInsertId();
        } else {
            return false;
        }
    }

    // 5. Liên kết cư dân vào tòa nhà (Bảng trung gian)
    public function linkResidentToBuilding($resident_id, $building_id) {
        // Kiểm tra trước
        if($this->checkResidentInBuilding($resident_id, $building_id)) return true;

        // Thêm liên kết
        $this->db->query("INSERT INTO resident_building (resident_id, building_id) VALUES (:rid, :bid)");
        $this->db->bind(':rid', $resident_id);
        $this->db->bind(':bid', $building_id);
        return $this->db->execute();
    }

    // Alias cho linkResidentToBuilding để khớp với một số logic cũ nếu có gọi nhầm
    public function addResidentToBuilding($user_id, $building_id) {
        // Hàm này xử lý dựa trên UserID (nếu Controller gọi theo UserID)
        // Tìm resident ID trước
        $this->db->query("SELECT id FROM residents WHERE user_id = :uid");
        $this->db->bind(':uid', $user_id);
        $res = $this->db->single();
        if($res) {
            return $this->linkResidentToBuilding($res->id, $building_id);
        }
        return false;
    }

    // 6. Lấy thông tin chi tiết
    public function getResidentById($id) {
        $this->db->query("SELECT * FROM residents WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    /** Held until the transaction ends; a bill cannot be issued to the profile meanwhile. */
    public function lockResident($id) {
        $this->db->query("SELECT id FROM residents WHERE id = :id FOR UPDATE");
        $this->db->bind(':id', $id);
        $this->db->single();
    }

    // 7. Cập nhật
    public function updateResident($data) {
        // A stored gender outside the ENUM (old data) cannot be written back: leave the column alone.
        $gender = in_array($data['gender'], ['Nam', 'Nữ'], true) ? ', gender = :gender' : '';
        $this->db->query("UPDATE residents SET fullname = :name, phone = :phone, id_card = :card, email = :email, dob = :dob$gender WHERE id = :id");
        $this->db->bind(':id', $data['id']);
        $this->db->bind(':name', $data['fullname']);
        $this->db->bind(':phone', $data['phone']);
        $this->db->bind(':card', $data['id_card']);
        $this->db->bind(':email', $data['email']);
        $this->db->bind(':dob', $data['dob']);
        if ($gender !== '') $this->db->bind(':gender', $data['gender']);
        return $this->db->execute();
    }

    // 8. Xóa
    public function deleteResident($id) {
        $this->db->query("DELETE FROM residents WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }
    
    // 9. Lấy tất cả (cho quyền Admin xem tổng)
    public function getAllResidents() {
        $this->db->query("SELECT * FROM residents ORDER BY created_at DESC");
        return $this->db->resultSet();
    }
}
?>