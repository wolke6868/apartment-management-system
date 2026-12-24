<?php
class ApartmentModels {
    private $db;

    public function __construct() {
        $this->db = new Database();
    }

    // 1. Lấy tất cả căn hộ (Khớp với tên cột trong DB của bạn)
    public function getAllApartments() {
        // Lưu ý: full_room_name và floor_number
        $sql = "SELECT apartments.*, buildings.name as building_name 
                FROM apartments 
                JOIN buildings ON apartments.building_id = buildings.id 
                ORDER BY apartments.building_id ASC, apartments.floor_number ASC, apartments.full_room_name ASC";
        $this->db->query($sql);
        return $this->db->resultSet();
    }

    // 2. Lấy căn hộ theo Tòa nhà
    public function getApartmentsByBuilding($building_id) {
        $sql = "SELECT apartments.*, buildings.name as building_name 
                FROM apartments 
                JOIN buildings ON apartments.building_id = buildings.id 
                WHERE apartments.building_id = :bid
                ORDER BY apartments.floor_number ASC, apartments.full_room_name ASC";
        $this->db->query($sql);
        $this->db->bind(':bid', $building_id);
        return $this->db->resultSet();
    }
    // 3. Thêm mới căn hộ
    public function createApartment($data) {
        // CÂU LỆNH SQL CHUẨN THEO ẢNH DATABASE CỦA BẠN:
        // floor -> floor_number
        // room_number -> room_number_suffix
        $sql = "INSERT INTO apartments (building_id, floor_number, room_number_suffix, full_room_name, room_type, area, rent_price, status) 
                VALUES (:bid, :floor, :suffix, :fullname, :type, :area, :price, :status)";
        
        $this->db->query($sql);
        
        // BIND DỮ LIỆU
        $this->db->bind(':bid', $data['building_id']);
        
        // Lưu tầng vào cột floor_number
        $this->db->bind(':floor', $data['floor']);
        
        // Lưu đuôi phòng (01, 02) vào cột room_number_suffix
        $this->db->bind(':suffix', $data['suffix']); 
        
        $this->db->bind(':fullname', $data['full_room_name']);
        $this->db->bind(':type', $data['room_type']);
        $this->db->bind(':area', $data['area']);
        $this->db->bind(':price', $data['rent_price']);
        
        $status = isset($data['status']) ? $data['status'] : 'available';
        $this->db->bind(':status', $status);
        
        return $this->db->execute();
    }
    // 4. Kiểm tra phòng tồn tại (Tránh tạo trùng P101 hai lần trong cùng 1 tòa)
    public function checkRoomExists($building_id, $full_room_name) {
        $this->db->query("SELECT id FROM apartments WHERE building_id = :bid AND full_room_name = :name");
        $this->db->bind(':bid', $building_id);
        $this->db->bind(':name', $full_room_name);
        return $this->db->single();
    }
    // ... (Giữ nguyên các hàm cũ) ...

    // 5. Lấy thông tin 1 căn hộ theo ID (Dùng cho trang Edit & Assign Resident)
    public function getApartmentById($id) {
        $this->db->query("SELECT * FROM apartments WHERE id = :id");
        $this->db->bind(':id', $id);
        return $this->db->single();
    }

    // 6. Cập nhật thông tin căn hộ
    public function updateApartment($data) {
        $sql = "UPDATE apartments 
                SET room_type = :type, 
                    area = :area, 
                    rent_price = :price, 
                    status = :status 
                WHERE id = :id";
        
        $this->db->query($sql);
        $this->db->bind(':id', $data['id']);
        $this->db->bind(':type', $data['room_type']);
        $this->db->bind(':area', $data['area']);
        $this->db->bind(':price', $data['rent_price']);
        $this->db->bind(':status', $data['status']);
        
        return $this->db->execute();
    }

    /** A room in maintenance, or registered to somebody else, cannot be given to a resident. */
    public function canReceiveResident($apartment_id, $resident_id = null, $lock = false) {
        $this->db->query("SELECT resident_id, status FROM apartments WHERE id = :id" . ($lock ? " FOR UPDATE" : ""));
        $this->db->bind(':id', $apartment_id);
        $room = $this->db->single();
        return $room && $room->status !== 'maintenance'
            && ($room->resident_id === null || (int)$room->resident_id === (int)$resident_id);
    }

    // 7. Gán cư dân vào phòng (Và tự động đổi trạng thái thành rented). False: phòng không nhận được.
    public function assignResident($apartment_id, $resident_id) {
        return Database::transaction(function () use ($apartment_id, $resident_id) {
            if (!$this->canReceiveResident($apartment_id, $resident_id, true)) return false;
            $this->db->query("UPDATE apartments SET resident_id = :res_id, status = 'rented' WHERE id = :apt_id");
            $this->db->bind(':res_id', $resident_id);
            $this->db->bind(':apt_id', $apartment_id);
            return $this->db->execute();
        });
    }

    // 8. Gỡ cư dân khỏi phòng. Phòng đang bảo trì giữ nguyên trạng thái; hóa đơn cũ được giữ.
    public function removeResidentFromApartment($resident_id) {
        $this->db->query("UPDATE apartments
                          SET resident_id = NULL, status = IF(status = 'maintenance', 'maintenance', 'available')
                          WHERE resident_id = :res_id");
        $this->db->bind(':res_id', $resident_id);
        return $this->db->execute();
    }
   // 9. Lấy danh sách phòng trống THEO TÒA NHÀ
    public function getAvailableApartments($building_id) {
        $sql = "SELECT * FROM apartments 
                WHERE status = 'available' 
                AND building_id = :bid 
                ORDER BY full_room_name ASC";
        
        $this->db->query($sql);
        $this->db->bind(':bid', $building_id);
        return $this->db->resultSet();
    }
    // Các tòa nhà có phòng đang đứng tên cư dân này (dùng cho kiểm tra quyền)
    public function getApartmentBuildingIdsOfResident($resident_id) {
        $this->db->query("SELECT DISTINCT building_id FROM apartments WHERE resident_id = :rid");
        $this->db->bind(':rid', $resident_id);
        return array_map(function ($row) { return (int)$row->building_id; }, $this->db->resultSet());
    }
    // Cập nhật đơn giá quản lý cho phòng
    public function updateManagementPrice($id, $price) {
        $this->db->query("UPDATE apartments SET management_price = :price WHERE id = :id");
        $this->db->bind(':price', $price);
        $this->db->bind(':id', $id);
        return $this->db->execute();
    }
    public function getApartmentsWithStatus($building_id, $month) {
    // Sửa 'ORDER BY a.room_number' thành 'ORDER BY a.full_room_name'
    $sql = "SELECT a.*, b.status as payment_status 
            FROM apartments a 
            LEFT JOIN bills b ON a.id = b.room_id AND b.month = :month
            WHERE a.building_id = :building_id
            ORDER BY a.full_room_name ASC"; // <--- Đã sửa dòng này
            
    $this->db->query($sql);
    $this->db->bind(':building_id', $building_id);
    $this->db->bind(':month', $month);
    return $this->db->resultSet();
}
// Lấy danh sách tất cả tòa nhà
    public function getAllBuildings() {
        $this->db->query("SELECT * FROM buildings");
        return $this->db->resultSet();
    }
    // Lấy TẤT CẢ phòng kèm trạng thái thanh toán (Cho trường hợp không chọn tòa nhà)
    public function getAllApartmentsWithStatus($month) {
        $sql = "SELECT a.*, b.status as payment_status, bl.name as building_name
                FROM apartments a 
                LEFT JOIN bills b ON a.id = b.room_id AND b.month = :month
                LEFT JOIN buildings bl ON a.building_id = bl.id
                ORDER BY a.building_id ASC, a.full_room_name ASC";
                
        $this->db->query($sql);
        $this->db->bind(':month', $month);
        return $this->db->resultSet();
    }
// Đếm tổng số phòng
    public function countByStatus($status) {
        if($status == 'all') {
            $this->db->query("SELECT COUNT(*) as count FROM apartments");
        } else {
            $this->db->query("SELECT COUNT(*) as count FROM apartments WHERE status = :status");
            $this->db->bind(':status', $status);
        }
        $row = $this->db->single();
        return $row->count ?? 0;
    }
// Đếm số tòa nhà
    public function countBuildings() {
        $this->db->query("SELECT COUNT(*) as count FROM buildings");
        $row = $this->db->single();
        return $row->count ?? 0;
    }

// Đếm số user (trừ admin)
    public function countUsers() {
        $this->db->query("SELECT COUNT(*) as count FROM users WHERE role != 'admin'");
        $row = $this->db->single();
        return $row->count ?? 0;
    }
// Lấy dữ liệu biểu đồ
    public function getRoomsCountByBuilding() {
        $this->db->query("SELECT b.name as building_name, COUNT(a.id) as room_count 
                          FROM buildings b 
                          LEFT JOIN apartments a ON b.id = a.building_id 
                          GROUP BY b.id, b.name");
        return $this->db->resultSet();
    }
    // Lấy thống kê chi tiết của 1 tòa nhà để vẽ biểu đồ Manager
    public function getBuildingStatsDetailed($building_id) {
        $current_month = date('Y-m');
        
        // 1. Tổng số phòng
        $this->db->query("SELECT COUNT(*) as c FROM apartments WHERE building_id = :bid");
        $this->db->bind(':bid', $building_id);
        $total = $this->db->single()->c;

        // 2. Phòng trống
        $this->db->query("SELECT COUNT(*) as c FROM apartments WHERE building_id = :bid AND status = 'available'");
        $this->db->bind(':bid', $building_id);
        $empty = $this->db->single()->c;

        // 3. Phòng bảo trì
        $this->db->query("SELECT COUNT(*) as c FROM apartments WHERE building_id = :bid AND status = 'maintenance'");
        $this->db->bind(':bid', $building_id);
        $maintenance = $this->db->single()->c;

        // 4. Phòng đã đóng tiền (Phải là status='rented' VÀ có bill status=1 trong tháng này)
        $sqlPaid = "SELECT COUNT(*) as c FROM apartments a 
                    JOIN bills b ON a.id = b.room_id 
                    WHERE a.building_id = :bid AND a.status = 'rented' 
                    AND b.month = :m AND b.status = 1";
        $this->db->query($sqlPaid);
        $this->db->bind(':bid', $building_id);
        $this->db->bind(':m', $current_month);
        $paid = $this->db->single()->c;

        // 5. Phòng chưa đóng tiền (Rented - Paid)
        // Đếm tổng số đang thuê
        $this->db->query("SELECT COUNT(*) as c FROM apartments WHERE building_id = :bid AND status = 'rented'");
        $this->db->bind(':bid', $building_id);
        $total_rented = $this->db->single()->c;
        
        $unpaid = $total_rented - $paid;

        return [
            'total' => $total,
            'empty' => $empty,
            'maintenance' => $maintenance,
            'paid' => $paid,
            'unpaid' => $unpaid
        ];
    }
}
?>