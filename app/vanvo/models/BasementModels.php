<?php
class BasementModels extends Database {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    // 1. HÀM MỚI: TỰ ĐỘNG TẠO HẦM DỰA TRÊN SỐ LƯỢNG ĐÃ KHAI BÁO
    public function syncBasements($building_id, $total_basements_declared) {
        // Lấy danh sách hầm hiện có trong DB
        $this->db->query("SELECT COUNT(*) as count FROM basements WHERE building_id = :bid");
        $this->db->bind(':bid', $building_id);
        $current = $this->db->single()->count;

        // Nếu số hầm trong DB ít hơn số hầm khai báo -> Tạo thêm
        if ($current < $total_basements_declared) {
            for ($i = $current + 1; $i <= $total_basements_declared; $i++) {
                $name = "Hầm B" . $i; // Tự đặt tên B1, B2...
                $this->db->query("INSERT INTO basements (building_id, name, max_motorbikes, max_cars) VALUES (:bid, :name, 0, 0)");
                $this->db->bind(':bid', $building_id);
                $this->db->bind(':name', $name);
                $this->db->execute();
            }
        }
        // (Tùy chọn: Nếu số khai báo giảm đi thì có thể xử lý xóa bớt, nhưng để an toàn ta chỉ thêm mới)
    }

    /** Declared number of basements, with the building row locked until the transaction ends. */
    public function lockDeclaredCount($building_id) {
        $this->db->query("SELECT total_basements FROM buildings WHERE id = :id FOR UPDATE");
        $this->db->bind(':id', $building_id);
        return (int)($this->db->single()->total_basements ?? 0);
    }

    // 2. Lấy danh sách (Giữ nguyên)
    public function getBasementsByBuilding($building_id) {
        $this->db->query("SELECT * FROM basements WHERE building_id = :bid ORDER BY name ASC");
        $this->db->bind(':bid', $building_id);
        return $this->db->resultSet();
    }

    // 3. Cập nhật cấu hình (Giữ nguyên)
    public function updateConfig($data) {
        $this->db->query("UPDATE basements SET 
                          max_motorbikes = :max_bike, max_cars = :max_car,
                          fee_motorbike = :fee_bike, fee_car = :fee_car
                          WHERE id = :id");
        $this->db->bind(':id', $data['id']);
        $this->db->bind(':max_bike', $data['max_motorbikes']);
        $this->db->bind(':max_car', $data['max_cars']);
        $this->db->bind(':fee_bike', $data['fee_motorbike']);
        $this->db->bind(':fee_car', $data['fee_car']);
        return $this->db->execute();
    }
}