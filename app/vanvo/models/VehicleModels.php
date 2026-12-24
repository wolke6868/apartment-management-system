<?php
class VehicleModels extends Database {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    // 1. Lấy danh sách xe của 1 cư dân
    public function getVehiclesByResident($resident_id) {
    // SỬA LẠI CÂU QUERY:
    // Dùng "AS" để đổi tên 'fee_...' thành 'price_...' cho khớp với Controller
    $this->db->query("SELECT vehicles.*, 
                             basements.name as basement_name,
                             basements.building_id as basement_building_id,
                             basements.fee_motorbike as price_motorbike, 
                             basements.fee_car as price_car 
                      FROM vehicles 
                      LEFT JOIN basements ON vehicles.basement_id = basements.id 
                      WHERE vehicles.resident_id = :id");
    
    $this->db->bind(':id', $resident_id);
    return $this->db->resultSet();
}

    // 2. [ĐÃ SỬA] Lấy danh sách xe trong hầm
    // Thay apartment_id thành room_id (hoặc tên cột khóa ngoại đúng trong DB của bạn)
    public function getVehiclesByBasement($basement_id) {
        // [SỬA LỖI SQL]
        // Vì bảng residents không có cột apartment_id, ta dùng cột resident_id của bảng apartments
        // Logic: Tìm căn hộ nào mà người này đang đứng tên (a.resident_id = r.id)
        
        $this->db->query("SELECT v.*, r.fullname, r.phone, a.full_room_name 
                          FROM vehicles v 
                          LEFT JOIN residents r ON v.resident_id = r.id 
                          LEFT JOIN apartments a ON a.resident_id = r.id AND a.building_id = v.building_id
                          WHERE v.basement_id = :bid 
                          ORDER BY v.created_at DESC");
        
        $this->db->bind(':bid', $basement_id);
        return $this->db->resultSet();
    }

    // 3. Đếm số xe trong 1 hầm cụ thể
    public function countVehiclesInBasement($basement_id, $type) {
        $this->db->query("SELECT COUNT(*) as total FROM vehicles WHERE basement_id = :bid AND vehicle_type = :type");
        $this->db->bind(':bid', $basement_id);
        $this->db->bind(':type', $type);
        $row = $this->db->single();
        return $row->total;
    }

    // 4. Kiểm tra xem Hầm có đầy chưa?
    public function isBasementFull($basement_id, $type) {
        $this->db->query("SELECT max_motorbikes, max_cars FROM basements WHERE id = :bid");
        $this->db->bind(':bid', $basement_id);
        $basement = $this->db->single();

        if (!$basement) return true; 

        $current = $this->countVehiclesInBasement($basement_id, $type);
        $max_limit = ($type == 'motorbike') ? $basement->max_motorbikes : $basement->max_cars;

        if ($max_limit <= 0) return true;

        return ($current >= $max_limit);
    }

    // 5. Đăng ký xe. Một khóa đặt tên tuần tự hóa việc kiểm tra biển số + sức chứa với việc ghi,
    //    vì schema chưa có UNIQUE trên license_plate. Returns OK, DUPLICATE, FULL, BUSY or ERROR.
    public function register($data) {
        $this->db->query("SELECT GET_LOCK('apartment.vehicle', 5) AS locked");
        if ((int)$this->db->single()->locked !== 1) return 'BUSY';
        try {
            $this->db->query("SELECT id FROM vehicles WHERE license_plate = :plate LIMIT 1");
            $this->db->bind(':plate', $data['license_plate']);
            if ($this->db->single()) return 'DUPLICATE';
            if ($this->isBasementFull($data['basement_id'], $data['vehicle_type'])) return 'FULL';

            $this->db->query("INSERT INTO vehicles (resident_id, building_id, basement_id, vehicle_type, license_plate, brand)
                              VALUES (:rid, :bid, :base_id, :type, :plate, :brand)");
            $this->db->bind(':rid', $data['resident_id']);
            $this->db->bind(':bid', $data['building_id']);
            $this->db->bind(':base_id', $data['basement_id']);
            $this->db->bind(':type', $data['vehicle_type']);
            $this->db->bind(':plate', $data['license_plate']);
            $this->db->bind(':brand', $data['brand']);
            return $this->db->execute() ? 'OK' : 'ERROR';
        } finally {
            $this->db->query("SELECT RELEASE_LOCK('apartment.vehicle')");
            $this->db->single();
        }
    }
    // 6. Xóa xe
    public function deleteVehicle($id) {
        $this->db->query("DELETE FROM vehicles WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }
}