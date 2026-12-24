<?php
class ApartmentsControllers extends Controller {
    public function __construct() {
        Auth::requireRole(Auth::ADMIN, Auth::MANAGER);
        
        $this->apartmentModel = $this->model('Apartment');
        $this->buildingModel = $this->model('Building');
    }

    public function index() {

    $aptModel = $this->model('Apartment');
    $buildingModel = $this->model('Building');

    // 1. Lấy danh sách tòa nhà theo role
    if ($_SESSION['role'] == 'manager') {
        $user_id = $_SESSION['user_id'];
        $buildings = $buildingModel->getBuildingsAssignedToManager($user_id);
    } else {
        $buildings = $aptModel->getAllBuildings();
    }

    // 2. Lấy building_id từ URL
    $filter_building_id = Auth::id($_GET['building_id'] ?? null) ?? '';

    // 3. BẢO MẬT: Manager chỉ được xem building mình quản lý
    if ($_SESSION['role'] == 'manager' && !empty($filter_building_id)) {
        $allowed = false;
        foreach ($buildings as $b) {
            if ($b->id == $filter_building_id) {
                $allowed = true;
                break;
            }
        }
        if (!$allowed) {
            $filter_building_id = ''; // reset
        }
    }

    // 4. LẤY DỮ LIỆU PHÒNG
    $current_month = date('Y-m');

    if (!empty($filter_building_id)) {
        $apartments = $aptModel->getApartmentsWithStatus($filter_building_id, $current_month);
    } else {
        if ($_SESSION['role'] == 'manager') {
            // Manager: chỉ xem tòa đầu tiên được phân quyền
            if (!empty($buildings)) {
                $filter_building_id = $buildings[0]->id;
                $apartments = $aptModel->getApartmentsWithStatus($filter_building_id, $current_month);
            } else {
                $apartments = [];
            }
        } else {
            // Admin
            $apartments = $aptModel->getAllApartmentsWithStatus($current_month);
        }
    }

    // 5. LẤY THỐNG KÊ (sau khi đã có filter hợp lệ)
    $building_stats = null;
    if (!empty($filter_building_id)) {
        $building_stats = $aptModel->getBuildingStatsDetailed($filter_building_id);
    }

    // 6. Trả dữ liệu ra view
    $data = [
        'buildings' => $buildings,
        'apartments' => $apartments,
        'filter_id' => $filter_building_id,
        'stats' => $building_stats
    ];

   if (isset($_SESSION['role']) && $_SESSION['role'] == 'manager') {
    $this->view('apartments/index_manager', $data); // [QUAN TRỌNG] Gọi file vừa tạo
} else {
    $this->view('apartments/index', $data);
}
}


    // ... (Giữ nguyên các hàm add_bulk, edit, basement, dashboard... bên dưới) ...
    // Copy lại toàn bộ các hàm phía dưới từ file cũ của bạn vào đây
    // VÌ CHÚNG KHÔNG CẦN SỬA GÌ THÊM, CHỈ CẦN SỬA __CONSTRUCT VÀ INDEX Ở TRÊN
    
    // HÀM TẠO PHÒNG HÀNG LOẠT 
    public function add_bulk() {
        // Chỉ Admin mới được tạo phòng
        Auth::requireRole(Auth::ADMIN);

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();

            $building_id = $_POST['building_id'];
            $start_floor = (int)$_POST['start_floor'];
            $end_floor = (int)$_POST['end_floor'];
            $rooms_per_floor = (int)$_POST['rooms_per_floor'];
            $room_type = $_POST['room_type'];
            $area = $_POST['area'];
            
            // Lấy mảng giá theo tầng
            $prices = (array)($_POST['price_floor'] ?? []);
            $badPrice = array_filter($prices, function ($p) { return $p !== '' && Input::amount($p, 999999999999999) === null; });
            if (Auth::id($building_id) === null || $start_floor < 1 || $end_floor < $start_floor || $rooms_per_floor < 1
                    || $rooms_per_floor > 99 || Input::text($room_type, 100) === null
                    || Input::amount($area, 99999999) === null || $badPrice) {
                flash('msg_flash', 'Lỗi: dữ liệu tạo phòng không hợp lệ.', 'error');
                $this->redirect('/apartments/add_bulk');
            }

            // 1. Lấy thông tin tòa nhà
            $building = $this->buildingModel->getBuildingById($building_id);
            
            // 2. Kiểm tra xem tòa nhà có tồn tại không
            if (!$building) {
                flash('msg_flash', 'Tòa nhà không tồn tại!', 'error');
                header('location: ' . URLROOT . '/apartments/add_bulk');
                exit;
            }

            // 3. Kiểm tra logic số tầng (VALIDATION QUAN TRỌNG)
            // Lưu ý: Đảm bảo cột trong DB bảng buildings là 'total_floors'
            // Nếu DB bạn đặt là 'number_of_floors' hay gì khác thì sửa chữ ->total_floors bên dưới nhé
            if ($end_floor > $building->total_floors) {
                flash('msg_flash', "Lỗi logic: Tòa nhà " . $building->name . " chỉ có tối đa " . $building->total_floors . " tầng. Bạn không thể tạo phòng cho tầng " . $end_floor . ".", 'error');
                
                // Load lại view để user nhập lại
                $buildings = $this->buildingModel->getAllBuildings();
                $data = ['buildings' => $buildings];
                $this->view('apartments/add_bulk', $data);
                exit; 
            }

            // === 4. ĐOẠN CODE XỬ LÝ INSERT (PHẦN BẠN BỊ THIẾU) ===
            
            $prefix = $building->name; // Lấy tên tòa nhà làm tiền tố (VD: Block A)
            $count_success = 0;
            $count_skip = 0;

            // VÒNG LẶP TỪNG TẦNG
            for ($f = $start_floor; $f <= $end_floor; $f++) {
                
                // Lấy giá của tầng này (nếu không có thì lấy 0)
                $current_floor_price = isset($prices[$f]) && $prices[$f] !== '' ? $prices[$f] : 0;

                // VÒNG LẶP TỪNG PHÒNG
                for ($r = 1; $r <= $rooms_per_floor; $r++) {
                    // Tạo hậu tố: 01, 02... 
                    $suffix = str_pad($r, 2, '0', STR_PAD_LEFT);
                    
                    // Tạo tên phòng chuẩn: [TênTòa]-[Tầng][Hậu tố] -> VD: Block A-101
                    $full_name = $prefix . '-' . $f . $suffix;

                    // Kiểm tra trùng trong DB
                    if (!$this->apartmentModel->checkRoomExists($building_id, $full_name)) {
                        $dataInsert = [
                            'building_id' => $building_id,
                            'suffix' => $suffix,
                            'floor' => $f,
                            'full_room_name' => $full_name,
                            'room_type' => $room_type,
                            'area' => $area,
                            'rent_price' => $current_floor_price,

                            'status' => 'available'
                        ];
                        
                        if ($this->apartmentModel->createApartment($dataInsert)) {
                            $count_success++;
                        }
                    } else {
                        $count_skip++;
                    }
                }
            }

            // Thông báo kết quả
            flash('msg_flash', "Đã tạo thành công $count_success phòng! (Bỏ qua $count_skip phòng trùng tên)", 'success');
            header('location: ' . URLROOT . '/apartments');
            exit;
        }

        // Load View form nhập liệu (GET REQUEST)
        $buildings = $this->buildingModel->getAllBuildings();
        
        // 1. Kiểm tra xem có tòa nhà nào được chọn sẵn từ URL không
        $selected_id = Auth::id($_GET['building_id'] ?? null) ?? '';

        $data = [
            'buildings' => $buildings,
            'selected_id' => $selected_id 
        ];
        
        $this->view('apartments/add_bulk', $data);
    }
    // SỬA CĂN HỘ (Thay đổi giá, loại, trạng thái)
    // SỬA CĂN HỘ
    public function edit($id) {
        // Lấy thông tin phòng hiện tại để check resident_id
        $currentApartment = Auth::requireApartment($id);
        $id = (int)$currentApartment->id;

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();
            
            $newStatus = Input::oneOf($_POST['status'] ?? null, ['available', 'rented', 'maintenance', 'debt']);
            $roomType = Input::text($_POST['room_type'] ?? null, 100);
            $area = Input::amount($_POST['area'] ?? null, 99999999);
            $rentPrice = Input::amount($_POST['rent_price'] ?? null, 999999999999999);
            if ($newStatus === null || $roomType === null || $area === null || $rentPrice === null) {
                flash('msg_flash', 'Lỗi: dữ liệu phòng không hợp lệ.', 'error');
                $this->redirect('/apartments/edit/' . $id);
            }
            $hasResident = !empty($currentApartment->resident_id);

            // --- VALIDATE LOGIC NGHIỆP VỤ ---
            // 1. Nếu không có dân mà cố tình set là Debt hoặc Rented -> Chặn lại
            if (!$hasResident && ($newStatus == 'debt' || $newStatus == 'rented')) {
                flash('msg_flash', 'Lỗi logic: Phòng trống không thể set trạng thái Nợ hoặc Đã thuê!', 'error');
                // Redirect lại trang edit
                header('location: ' . URLROOT . '/apartments/edit/' . $id);
                exit;
            }

            // 2. Nếu có dân mà cố tình set là Available -> Chặn lại (Phải xóa dân trước)
            if ($hasResident && $newStatus == 'available') {
                flash('msg_flash', 'Lỗi logic: Phòng đang có người ở không thể set là Trống. Hãy xóa cư dân trước!', 'error');
                header('location: ' . URLROOT . '/apartments/edit/' . $id);
                exit;
            }
            // --------------------------------

            $data = [
                'id' => $id,
                'room_type' => $roomType,
                'area' => $area,
                'rent_price' => $rentPrice,
                'status' => $newStatus 
            ];

            if ($this->apartmentModel->updateApartment($data)) { 
                flash('msg_flash', 'Cập nhật phòng thành công', 'success');
                header('location: ' . URLROOT . '/apartments?building_id=' . $currentApartment->building_id);
                exit;
            }
        }
        
        // GET Request
        $data = ['apartment' => $currentApartment];
        if ($_SESSION['role'] == 'manager') {
        $this->view('apartments/edit_manager', $data);
    } else {
        $this->view('apartments/edit', $data); // View cũ Admin
    }
    }
    // Quản lý Tầng Hầm (Parking)
    // File: vanvo/controllers/ApartmentsControllers.php

    public function basement() {
        if ((!isset($_GET['building_id']) || empty($_GET['building_id'])) && $_SESSION['role'] == 'manager') {
            $buildingModel = $this->model('Building');
            $assigned = $buildingModel->getBuildingsAssignedToManager($_SESSION['user_id']);
            if (!empty($assigned)) {
                header('location: ' . URLROOT . '/apartments/basement?building_id=' . $assigned[0]->id); exit;
            } else {
                flash('msg_flash', 'Bạn chưa quản lý tòa nhà nào.', 'error');
                header('location: ' . URLROOT . '/dashboard'); exit;
            }
        }
        if (!isset($_GET['building_id'])) {
            header('location: ' . URLROOT . '/apartments'); exit;
        }
        // Kiểm tra quyền TRƯỚC khi syncBasements (có ghi DB)
        $building = Auth::requireBuilding($_GET['building_id']);
        $building_id = (int)$building->id;
        $posted_basement = null;
        if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_config'])) {
            $posted_basement = Auth::requireBasement($_POST['basement_id'] ?? null);
            Auth::allow((int)$posted_basement->building_id === $building_id);
        }

        $basementModel = $this->model('Basement');
        $vehicleModel = $this->model('Vehicle');
        $buildingModel = $this->model('Building');

        $back = '/apartments/basement?building_id=' . $building_id;

        // Khởi tạo/đồng bộ hầm: chỉ khi người dùng bấm nút (POST). GET chỉ đọc.
        if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['sync_basements'])) {
            // Khóa dòng tòa nhà để hai lần gửi đồng thời không tạo hầm trùng.
            Database::transaction(function () use ($basementModel, $building_id) {
                $declared = $basementModel->lockDeclaredCount($building_id);
                $basementModel->syncBasements($building_id, $declared);
            });
            flash('msg_flash', 'Đã đồng bộ hầm xe.', 'success');
            $this->redirect($back);
        }

        if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_config'])) {
            $dataConfig = [
                'id' => (int)$posted_basement->id,
                'max_motorbikes' => Input::int($_POST['max_bikes'] ?? null),
                'max_cars' => Input::int($_POST['max_cars'] ?? null),
                'fee_motorbike' => Input::amount($_POST['fee_bike'] ?? null),
                'fee_car' => Input::amount($_POST['fee_car'] ?? null)
            ];
            if (in_array(null, $dataConfig, true)) {
                flash('msg_flash', 'Lỗi: sức chứa và giá vé phải là số không âm.', 'error');
                $this->redirect($back);
            }
            $basementModel->updateConfig($dataConfig);
            flash('msg_flash', 'Cập nhật thành công!', 'success');
            $this->redirect($back);
        }

        // LẤY DỮ LIỆU HIỂN THỊ
        $basements = $basementModel->getBasementsByBuilding($building_id);

        foreach($basements as $b) {
            // Đếm số lượng (Code cũ)
            $b->current_bikes = $vehicleModel->countVehiclesInBasement($b->id, 'motorbike');
            $b->current_cars = $vehicleModel->countVehiclesInBasement($b->id, 'car');
            
            // Tính % (Code cũ)
            $b->percent_bikes = ($b->max_motorbikes > 0) ? round(($b->current_bikes / $b->max_motorbikes) * 100) : 0;
            $b->percent_cars = ($b->max_cars > 0) ? round(($b->current_cars / $b->max_cars) * 100) : 0;

            // [MỚI] LẤY DANH SÁCH XE CHI TIẾT ĐỂ HIỂN THỊ KHI CLICK
            // Gán thẳng list xe vào object hầm luôn để tí nữa dùng JS xử lý
            $b->list_vehicles = Auth::filterVehicles($vehicleModel->getVehiclesByBasement($b->id));
            // Chủ xe không có liên kết với tòa này: manager không được xem thông tin cá nhân
            if (!Auth::isAdmin()) {
                foreach ($b->list_vehicles as $v) {
                    if (!in_array($building_id, Auth::residentBuildingIds($v->resident_id), true)) {
                        $v->fullname = 'Cần Admin kiểm tra';
                        $v->phone = '';
                        $v->full_room_name = null;
                    }
                }
            }
        }

        $data = [
            'building' => $building,
            'basements' => $basements
        ];

        if (isset($_SESSION['role']) && $_SESSION['role'] == 'manager') {
            $this->view('apartments/basement_manager', $data);
        } else {
            $this->view('apartments/basement', $data); // View cũ Admin
        }
    }
    // DASHBOARD QUẢN LÝ HỘ (CHI TIẾT PHÒNG)
    public function dashboard($room_id) {
        // 1. Load các Models cần thiết
        $aptModel = $this->model('Apartment');
        $residentModel = $this->model('Resident');
        $vehicleModel = $this->model('Vehicle');
        $this->utilityModel = $this->model('Utility'); // (Cần tạo Model này - xem Bước 3)
        
        // 2. Lấy thông tin cơ bản
        $room = Auth::requireApartment($room_id);
        $room_id = (int)$room->id;
        
        // 3. Lấy chủ hộ (Người đầu tiên trong danh sách hoặc người được đánh dấu)
        // Tạm thời lấy danh sách cư dân, người đầu tiên coi là đại diện
        $residents = $residentModel->getResidentsByRoom($room_id); // Bạn cần viết hàm này trong ResidentModel
        $head_of_household = !empty($residents) ? $residents[0] : null;

        // 4. Lấy thông tin Xe
        // Cần lấy danh sách xe thuộc phòng này (Logic hơi phức tạp vì xe gắn với Resident)
        // Ta sẽ lấy xe của tất cả cư dân trong phòng
        $vehicle_count = 0;
        $vehicle_fee = 0;
        $vehicles = [];
        
        // Giả lập dữ liệu xe (Logic thực tế bạn cần query JOIN bảng vehicles và residents)
        // $vehicles = $vehicleModel->getVehiclesByRoom($room_id); 
        // Tạm thời để trống hoặc query sau

        // 5. Lấy chỉ số Điện Nước tháng này (Giả sử tháng hiện tại)
        $current_month = date('Y-m');
        $utilities = $this->utilityModel->getReadingByMonth($room_id, $current_month);
        
        // Giá điện nước mặc định (Nên lưu trong bảng buildings)
        $price_elec = 3500; 
        $price_water = 15000;

        $elec_usage = ($utilities) ? ($utilities->elec_new - $utilities->elec_old) : 0;
        $water_usage = ($utilities) ? ($utilities->water_new - $utilities->water_old) : 0;
        
        $bill_elec = $elec_usage * $price_elec;
        $bill_water = $water_usage * $price_water;

        // 6. Tổng hợp Bill tạm tính
        $total_bill = $room->rent_price + $vehicle_fee + $bill_elec + $bill_water;

        $data = [
            'room' => $room,
            'head' => $head_of_household,
            'residents_count' => count($residents),
            'vehicle_count' => $vehicle_count,
            'utilities' => $utilities,
            'usage' => ['elec' => $elec_usage, 'water' => $water_usage],
            'bill' => [
                'rent' => $room->rent_price,
                'elec' => $bill_elec,
                'water' => $bill_water,
                'vehicle' => $vehicle_fee,
                'total' => $total_bill
            ]
        ];

        $this->view('apartments/dashboard', $data);
    }
    // Cập nhật giá quản lý cho phòng
    public function updateManagementPrice($id, $price) {
        $this->db->query("UPDATE apartments SET management_price = :price WHERE id = :id");
        
        // Gán giá trị
        $this->db->bind(':price', $price);
        $this->db->bind(':id', $id);
        
        // Thực thi
        return $this->db->execute();
    }
}
?>