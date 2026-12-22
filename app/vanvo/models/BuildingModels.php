<?php
class BuildingModels {
    private $db;

    public function __construct() {
        $this->db = new Database();
    }

    // 1. Lấy danh sách tất cả tòa nhà
    public function getBuildings() {
        $this->db->query("SELECT * FROM buildings ORDER BY created_at DESC");
        return $this->db->resultSet();
    }

    // 2. Thêm tòa nhà mới
    public function addBuilding($data) {
        $sql = "INSERT INTO buildings (name, address, total_floors, total_basements, room_prefix) 
                VALUES (:name, :address, :floors, :basements, :prefix)";
        
        $this->db->query($sql);
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':address', $data['address']);
        $this->db->bind(':floors', $data['total_floors']);
        $this->db->bind(':basements', $data['total_basements']);
        $this->db->bind(':prefix', $data['room_prefix']); // VD: "A" -> A101

        if ($this->db->execute()) {
            return true;
        } else {
            return false;
        }
    }
    
    // 3. Lấy thông tin 1 tòa nhà (để sửa hoặc xem chi tiết sau này)
    public function getBuildingById($id) {
        $this->db->query("SELECT * FROM buildings WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }
    // Hàm lấy danh sách tất cả tòa nhà (Sắp xếp theo tên A-Z)
    public function getAllBuildings() {
        $this->db->query("SELECT * FROM buildings ORDER BY name ASC");
        return $this->db->resultSet();
    }
    // 2. Cập nhật thông tin tòa nhà (ĐÃ SỬA room_prefix)
    // Cập nhật hàm updateBuilding
    public function updateBuilding($data) {
        // Nếu có ảnh mới thì update cả ảnh, không thì giữ nguyên ảnh cũ
        if (!empty($data['image'])) {
            $sql = "UPDATE buildings SET name = :name, room_prefix = :prefix, address = :address, 
                    total_floors = :floors, total_basements = :basements, image = :image 
                    WHERE id = :id";
        } else {
            $sql = "UPDATE buildings SET name = :name, room_prefix = :prefix, address = :address, 
                    total_floors = :floors, total_basements = :basements 
                    WHERE id = :id";
        }
        
        $this->db->query($sql);
        $this->db->bind(':id', $data['id']);
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':prefix', $data['prefix']);
        $this->db->bind(':address', $data['address']);
        $this->db->bind(':floors', $data['total_floors']);
        $this->db->bind(':basements', $data['total_basements']);
        
        // Chỉ bind image nếu có upload ảnh mới
        if (!empty($data['image'])) {
            $this->db->bind(':image', $data['image']);
        }
        
        return $this->db->execute();
    }

    // 3. Xóa tòa nhà
    public function deleteBuilding($id) {
        $this->db->query("DELETE FROM buildings WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }
    // Lấy danh sách tòa nhà được phân công cho Manager (dựa vào User ID)
public function getBuildingsAssignedToManager($user_id) {
    // Join trực tiếp vào bảng building_managers để lấy tòa nhà theo user_id
    $sql = "SELECT b.* FROM buildings b
            JOIN building_managers bm ON b.id = bm.building_id
            WHERE bm.manager_id = :uid";
            
    $this->db->query($sql);
    $this->db->bind(':uid', $user_id);
    return $this->db->resultSet();
}
}
?>