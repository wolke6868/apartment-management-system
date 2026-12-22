<?php
class ServiceModels extends Database {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    // 1. Lấy danh sách dịch vụ của tòa nhà
    public function getServicesByBuilding($building_id) {
        $this->db->query("SELECT * FROM services WHERE building_id = :bid ORDER BY id DESC");
        $this->db->bind(':bid', $building_id);
        return $this->db->resultSet();
    }

    // 2. Thêm dịch vụ mới
    public function addService($data) {
        $this->db->query("INSERT INTO services (building_id, name, description, price, unit) 
                          VALUES (:bid, :name, :desc, :price, :unit)");
        $this->db->bind(':bid', $data['building_id']);
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':desc', $data['description']);
        $this->db->bind(':price', $data['price']);
        $this->db->bind(':unit', $data['unit']);
        return $this->db->execute();
    }

    // 3. Cập nhật dịch vụ
    public function updateService($data) {
        $this->db->query("UPDATE services SET name = :name, description = :desc, price = :price, unit = :unit WHERE id = :id");
        $this->db->bind(':id', $data['id']);
        $this->db->bind(':name', $data['name']);
        $this->db->bind(':desc', $data['description']);
        $this->db->bind(':price', $data['price']);
        $this->db->bind(':unit', $data['unit']);
        return $this->db->execute();
    }

    // 4. Xóa dịch vụ
    public function deleteService($id) {
        $this->db->query("DELETE FROM services WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }
    // ... (Các code cũ giữ nguyên) ...

    // [MỚI] 6. Lấy danh sách dịch vụ ĐÃ ĐĂNG KÝ của 1 phòng
    public function getRegisteredServices($room_id) {
        $this->db->query("SELECT s.*, asv.id as link_id 
                          FROM services s 
                          JOIN apartment_services asv ON s.id = asv.service_id 
                          WHERE asv.apartment_id = :rid");
        $this->db->bind(':rid', $room_id);
        return $this->db->resultSet();
    }

    // [MỚI] 7. Cập nhật dịch vụ cho phòng (Xóa hết cũ -> Thêm mới những cái được tick)
    public function updateRoomServices($room_id, $selected_services) {
        try {
            $this->db->beginTransaction();

            // B1: Xóa sạch các dịch vụ cũ của phòng này
            $this->db->query("DELETE FROM apartment_services WHERE apartment_id = :rid");
            $this->db->bind(':rid', $room_id);
            $this->db->execute();

            // B2: Thêm lại các dịch vụ được chọn (nếu có)
            if (!empty($selected_services)) {
                foreach ($selected_services as $service_id) {
                    $this->db->query("INSERT INTO apartment_services (apartment_id, service_id) VALUES (:rid, :sid)");
                    $this->db->bind(':rid', $room_id);
                    $this->db->bind(':sid', $service_id);
                    $this->db->execute();
                }
            }

            $this->db->commit();
            return true;
        } catch (Exception $e) {
            $this->db->rollBack();
            return false;
        }
    }
// Thêm vào ServiceModels.php
public function updatePriceOnly($id, $price) {
    $this->db->query("UPDATE services SET price = :p WHERE id = :id");
    $this->db->bind(':id', $id);
    $this->db->bind(':p', $price);
    return $this->db->execute();
}
    
}