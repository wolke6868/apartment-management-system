<?php
class UtilityModels extends Database {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    // 1. Lấy chỉ số của tháng cụ thể
    public function getReadingByMonth($apartment_id, $month) {
        $this->db->query("SELECT * FROM utility_readings WHERE apartment_id = :aid AND month = :m");
        $this->db->bind(':aid', $apartment_id);
        $this->db->bind(':m', $month);
        return $this->db->single();
    }

    // 2. Lấy chỉ số mới nhất (để làm chỉ số cũ cho tháng sau)
    public function getLatestReading($apartment_id) {
        $this->db->query("SELECT * FROM utility_readings WHERE apartment_id = :aid ORDER BY month DESC LIMIT 1");
        $this->db->bind(':aid', $apartment_id);
        return $this->db->single();
    }

    // 3. Lưu hoặc Cập nhật chỉ số
    public function saveReading($data) {
        // Kiểm tra xem tháng này đã có chưa
        $exists = $this->getReadingByMonth($data['apartment_id'], $data['month']);

        if($exists) {
            // Update
            $this->db->query("UPDATE utility_readings SET elec_old=:eo, elec_new=:en, water_old=:wo, water_new=:wn WHERE id=:id");
            $this->db->bind(':id', $exists->id);
        } else {
            // Insert
            $this->db->query("INSERT INTO utility_readings (apartment_id, month, elec_old, elec_new, water_old, water_new) 
                              VALUES (:aid, :m, :eo, :en, :wo, :wn)");
            $this->db->bind(':aid', $data['apartment_id']);
            $this->db->bind(':m', $data['month']);
        }
        
        $this->db->bind(':eo', $data['elec_old']);
        $this->db->bind(':en', $data['elec_new']);
        $this->db->bind(':wo', $data['water_old']);
        $this->db->bind(':wn', $data['water_new']);

        return $this->db->execute();
    }
    // Lấy cấu hình giá nước hiện tại
    public function getWaterPrices() {
        $this->db->query("SELECT * FROM utility_prices ORDER BY id DESC LIMIT 1");
        $row = $this->db->single();
        if ($row) return $row;
        // Trả về mặc định nếu chưa có DB
        return (object)['price_lv1'=>9206, 'price_lv2'=>17725, 'price_lv3'=>19786];
    }

    // Cập nhật giá nước mới
    public function updateWaterPrices($p1, $p2, $p3) {
        // Kiểm tra xem đã có dòng nào chưa
        $this->db->query("SELECT id FROM utility_prices LIMIT 1");
        if($this->db->single()){
            // Update dòng đầu tiên
            $this->db->query("UPDATE utility_prices SET price_lv1=:p1, price_lv2=:p2, price_lv3=:p3");
        } else {
            // Insert mới
            $this->db->query("INSERT INTO utility_prices (price_lv1, price_lv2, price_lv3) VALUES (:p1, :p2, :p3)");
        }
        $this->db->bind(':p1', $p1);
        $this->db->bind(':p2', $p2);
        $this->db->bind(':p3', $p3);
        return $this->db->execute();
    }
}