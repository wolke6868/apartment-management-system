<?php
class BillModels {
    private $db;

    public function __construct() {
        $this->db = new Database;
    }

    // Lấy thông tin hóa đơn của phòng trong tháng
    public function getBill($room_id, $month) {
        $this->db->query("SELECT * FROM bills WHERE room_id = :room_id AND month = :month");
        $this->db->bind(':room_id', $room_id);
        $this->db->bind(':month', $month);
        return $this->db->single();
    }

    // Ghi nhận thanh toán: chỉ qua BillingService::confirmPayment.

    /** Bills that must stay reachable: a building or resident that has any cannot be deleted. */
    public function countByBuilding($building_id) {
        $this->db->query("SELECT COUNT(*) AS c FROM bills b JOIN apartments a ON a.id = b.room_id WHERE a.building_id = :id");
        $this->db->bind(':id', $building_id);
        return (int)$this->db->single()->c;
    }

    public function countByResident($resident_id) {
        $this->db->query("SELECT COUNT(*) AS c FROM bills WHERE billed_resident_id = :id");
        $this->db->bind(':id', $resident_id);
        return (int)$this->db->single()->c;
    }

    // Tính tổng tiền ĐÃ THU (Có lọc theo tòa nhà)
    public function getTotalRevenue($month, $building_id = null) {
        $sql = "SELECT SUM(b.total_money) as total 
                FROM bills b 
                JOIN apartments a ON b.room_id = a.id 
                WHERE b.month = :month AND b.status = 1";
        
        // Nếu có ID tòa nhà thì thêm điều kiện lọc
        if($building_id) {
            $sql .= " AND a.building_id = :building_id";
        }

        $this->db->query($sql);
        $this->db->bind(':month', $month);
        if($building_id) $this->db->bind(':building_id', $building_id);
        
        $row = $this->db->single();
        return $row->total ?? 0;
    }

    // Tính tổng tiền ĐANG NỢ (Có lọc theo tòa nhà)
    public function getTotalDebt($month, $building_id = null) {
        $sql = "SELECT SUM(b.total_money) as total 
                FROM bills b 
                JOIN apartments a ON b.room_id = a.id 
                WHERE b.month = :month AND b.status = 0";

        if($building_id) {
            $sql .= " AND a.building_id = :building_id";
        }

        $this->db->query($sql);
        $this->db->bind(':month', $month);
        if($building_id) $this->db->bind(':building_id', $building_id);

        $row = $this->db->single();
        return $row->total ?? 0;
    }

    // Danh sách nợ (Có lọc theo tòa nhà)
    public function getUnpaidRooms($month, $building_id = null) {
        $sql = "SELECT b.*, a.full_room_name, a.id as room_real_id 
                FROM bills b 
                JOIN apartments a ON b.room_id = a.id 
                WHERE b.month = :month AND b.status = 0";

        if($building_id) {
            $sql .= " AND a.building_id = :building_id";
        }

        $this->db->query($sql);
        $this->db->bind(':month', $month);
        if($building_id) $this->db->bind(':building_id', $building_id);

        return $this->db->resultSet();
    }
}