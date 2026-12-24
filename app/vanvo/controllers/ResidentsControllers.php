<?php
class ResidentsControllers extends Controller {
    
    public function __construct() {
        Auth::requireRole(Auth::ADMIN, Auth::MANAGER);
        
        $this->residentModel = $this->model('Resident'); 
        $this->apartmentModel = $this->model('Apartment');
        $this->userModel = $this->model('User'); // Đảm bảo tên file Model User đúng
    }

    // =========================================================================
    // 1. TRANG QUẢN LÝ DANH SÁCH (HIỂN THỊ)
    // =========================================================================
    public function index() {
        if (!isset($_GET['building_id']) || empty($_GET['building_id'])) {
            flash('msg_flash', 'Vui lòng chọn Tòa nhà trước.', 'error');
            header('location: ' . URLROOT . '/apartments'); exit;
        }

        $building_id = (int)Auth::requireBuilding($_GET['building_id'])->id;

        // Lấy danh sách cư dân (Theo scope tòa nhà)
        $residents = $this->residentModel->getResidentsByBuildingScope($building_id);
        
        // Lấy phòng trống & hầm
        $available_rooms = $this->apartmentModel->getAvailableApartments($building_id);
        $basements_list = $this->model('Basement')->getBasementsByBuilding($building_id);
        
        $data = [
            'residents' => $residents,
            'available_rooms' => $available_rooms,
            'building_id' => $building_id,
            'basements_list' => $basements_list
        ];
        
        // PHÂN QUYỀN VIEW
        if (isset($_SESSION['role']) && $_SESSION['role'] == 'manager') {
            $this->view('residents/index_manager', $data);
        } else {
            $this->view('residents/index', $data);
        }
    }

    // =========================================================================
    // 2. GÁN CƯ DÂN VÀO PHÒNG (ASSIGN)
    // =========================================================================
    public function assign($apartment_id = null) {
        if (!$apartment_id) {
            flash('msg_flash', 'Không xác định được phòng cần gán.', 'error');
            header('location: ' . URLROOT . '/apartments'); exit;
        }

        $apartment = Auth::requireApartment($apartment_id);
        $apartment_id = (int)$apartment->id;
        
        $current_building_id = $apartment->building_id;
        $waiting_list = $this->residentModel->getResidentsByBuildingScope($current_building_id);

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $action_type = $_POST['action_type'] ?? '';

            if ($action_type == 'manual_create') {
                $this->handleCreateOrLinkUser($current_building_id, $_POST, 'assign', $apartment_id);
            }
            elseif ($action_type == 'choose_from_list') {
                $resident_id = (int)Auth::requireResidentInBuilding($_POST['resident_id'] ?? null, $current_building_id)->id;
                if ($this->apartmentModel->assignResident($apartment_id, $resident_id)) {
                    flash('msg_flash', 'Gán phòng thành công!', 'success');
                    header('location: ' . URLROOT . '/apartments?building_id=' . $current_building_id); exit;
                }
            }
        }
        $data = ['apartment' => $apartment, 'waiting_list' => $waiting_list];
        $this->view('residents/assign_manager', $data);
    }

    // [Action] Gán trực tiếp từ Popup trang Index
    public function assign_direct() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $apartment = Auth::requireApartment($_POST['apartment_id'] ?? null);
            $apartment_id = (int)$apartment->id;
            $building_id = (int)$apartment->building_id; // không tin current_building_id từ client
            $resident_id = (int)Auth::requireResidentInBuilding($_POST['resident_id'] ?? null, $building_id)->id;

            if ($this->apartmentModel->assignResident($apartment_id, $resident_id)) {
                flash('msg_flash', 'Đã thêm cư dân vào phòng thành công!', 'success');
            } else {
                flash('msg_flash', 'Có lỗi xảy ra.', 'error');
            }
            header('location: ' . URLROOT . '/residents?building_id=' . $building_id);
        }
    }

    // =========================================================================
    // 3. THÊM CƯ DÂN THỦ CÔNG (ADD)
    // =========================================================================
    public function add() {
        $building_id = $this->scopedBuildingId($_GET['building_id'] ?? '', $_SERVER['REQUEST_METHOD'] == 'POST');
        
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $this->handleCreateOrLinkUser($building_id, $_POST, 'add');
        }

        // Phân quyền View
        if (isset($_SESSION['role']) && $_SESSION['role'] == 'manager') {
            $this->view('residents/add_manager');
        } else {
            $this->view('residents/add');
        }
    }

    // =========================================================================
    // [CORE LOGIC] XỬ LÝ TẠO USER (CÓ SALT) VÀ LIÊN KẾT
    // =========================================================================
    private function handleCreateOrLinkUser($building_id, $postData, $context, $apartment_id = null) {
        $fullname = trim($postData['fullname']);
        $phone = trim($postData['phone']);
        $id_card = trim($postData['id_card']);
        $email = trim($postData['email']);
        $dob = $postData['dob'];
        $gender = $postData['gender'];

        if (!preg_match('/^[0-9]{9,11}$/', $phone)) {
            flash('msg_flash', 'SĐT không hợp lệ', 'error'); 
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        // Manager không được kéo cư dân của tòa khác về phạm vi của mình (kiểm tra trước khi ghi)
        $known = $this->residentModel->findResidentByPhone($phone);
        Auth::allow(!$known || Auth::residentInScope($known->id));
        // ...và không được gắn hồ sơ mới vào tài khoản sẵn có (chưa có cơ chế xác minh)
        Auth::allow($known || Auth::isAdmin() || !$this->userModel->findUserByPhone($phone));

        // BƯỚC 1: XỬ LÝ USER (LOGIN) - FIX MD5 + SALT
        $existingUser = $this->userModel->findUserByPhone($phone);
        $user_id = null;

        if ($existingUser) {
            $user_id = $existingUser->id;
        } else {
            // [FIX] Tạo Salt và Hash MD5
            $salt = uniqid();
            $hashedPass = md5(DEFAULT_RESIDENT_PASSWORD . $salt);

            $dataUser = [
                'name' => $fullname, 
                'email' => $email, 
                'phone' => $phone, 
                'password' => $hashedPass,
                'salt' => $salt, // Lưu salt vào DB
                'role' => 'resident',
                'avatar' => 'default_user.png'
            ];
            $user_id = $this->userModel->createUser($dataUser);
        }

        if (!$user_id) {
            flash('msg_flash', 'Lỗi: SĐT/Email đã tồn tại hoặc lỗi hệ thống.', 'error'); 
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        // BƯỚC 2: XỬ LÝ RESIDENT INFO
        $resident_id = null;
        $existingResident = $this->residentModel->findResidentByPhone($phone);

        if ($existingResident) {
            $resident_id = $existingResident->id;
            // Kiểm tra đã ở trong tòa nhà chưa
            if ($this->residentModel->checkResidentInBuilding($resident_id, $building_id)) {
                flash('msg_flash', 'Cư dân này đã có trong danh sách tòa nhà rồi!', 'warning');
                $this->redirectBack($context, $building_id, $apartment_id);
            }
        } else {
            $dataResident = [
                'user_id' => $user_id,
                'fullname' => $fullname, 'phone' => $phone, 'id_card' => $id_card,
                'email' => $email, 'dob' => $dob, 'gender' => $gender
            ];
            $resident_id = $this->residentModel->addResident($dataResident);
        }

        if (!$resident_id) {
            flash('msg_flash', 'Lỗi không tạo được hồ sơ Resident.', 'error');
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        // BƯỚC 3: LIÊN KẾT VÀO TÒA NHÀ
        if ($this->residentModel->linkResidentToBuilding($resident_id, $building_id)) {
            
            if ($context == 'assign' && $apartment_id) {
                // Nếu đang gán phòng -> Gán luôn
                $this->apartmentModel->assignResident($apartment_id, $resident_id);
                flash('msg_flash', 'Thành công! Đã tạo và thêm vào phòng.', 'success');
                header('location: ' . URLROOT . '/apartments?building_id=' . $building_id);
            } else {
                // Nếu chỉ Add vào danh sách
                flash('msg_flash', 'Thêm cư dân thành công!', 'success');
                header('location: ' . URLROOT . '/residents?building_id=' . $building_id);
            }
            exit;
        } else {
            flash('msg_flash', 'Lỗi khi liên kết cư dân vào tòa nhà.', 'error');
            $this->redirectBack($context, $building_id, $apartment_id);
        }
    }

    private function redirectBack($context, $building_id, $apartment_id) {
        if ($context == 'assign') {
            header('location: ' . URLROOT . '/residents/assign_manager/' . $apartment_id);
        } else {
            header('location: ' . URLROOT . '/residents/add?building_id=' . $building_id); 
        }
        exit;
    }

    // =========================================================================
    // 4. IMPORT EXCEL (BẤT TỬ & FIX SALT)
    // =========================================================================
    public function import_view() { 
        $building_id = $this->scopedBuildingId($_GET['building_id'] ?? '', false);
        $data = ['building_id' => $building_id];
        
        // Phân quyền View Import
        if (isset($_SESSION['role']) && $_SESSION['role'] == 'manager') {
            $this->view('residents/import_manager', $data);
        } else {
            $this->view('residents/import', $data);
        }
    }

    public function download_sample() {
        $filename = "mau_nhap_lieu_cudan.csv";
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        fputcsv($output, ['Họ và Tên', 'Số điện thoại', 'CCCD/CMND', 'Email', 'Ngày sinh (YYYY-mm-dd)', 'Giới tính']);
        fputcsv($output, ['Cư dân Mẫu', '0000000099', '000000000099', 'sample@example.com', '1990-01-01', 'Nam']);
        fclose($output); exit;
    }

    public function import() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            
            // 1. Nhận file (Hỗ trợ cả 2 tên input)
            $file = null;
            if (isset($_FILES['file_excel']) && $_FILES['file_excel']['error'] == 0) $file = $_FILES['file_excel'];
            elseif (isset($_FILES['file_csv']) && $_FILES['file_csv']['error'] == 0) $file = $_FILES['file_csv'];

            // 2. Logic redirect
            $target_building_id = $_POST['return_building'] ?? '';
            $redirect_url = URLROOT . '/apartments'; // Mặc định
            
            // Nếu có return_room (từ trang chi tiết phòng)
            if(isset($_POST['return_room']) && !empty($_POST['return_room'])){
                $room = Auth::requireApartment($_POST['return_room']);
                $return_room = (int)$room->id;
                $target_building_id = (int)$room->building_id;
                $redirect_url = URLROOT . '/residents/assign_manager/' . $return_room;
            } else {
                // Manager bắt buộc phải có tòa đích trong phạm vi quản lý
                $target_building_id = $this->scopedBuildingId($target_building_id, !Auth::isAdmin());
            }
            if(!isset($return_room) && !empty($target_building_id)){
                $redirect_url = URLROOT . '/residents?building_id=' . $target_building_id;
            }

            if (!$file) {
                flash('msg_flash', 'Lỗi: Chưa chọn file.', 'error');
                header('location: ' . URLROOT . '/residents/import_view?building_id=' . $target_building_id); exit;
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if ($ext != 'csv') {
                flash('msg_flash', 'Chỉ chấp nhận file .csv', 'error');
                header('location: ' . $redirect_url); exit;
            }

            try {
                $handle = fopen($file['tmp_name'], "r");
                if ($handle === FALSE) throw new Exception("Không mở được file.");

                fgetcsv($handle); // Bỏ tiêu đề
                $countSuccess = 0;
                $countSkipped = 0;

                while (($row = fgetcsv($handle)) !== FALSE) {
                    if (array_filter($row) == []) continue;
                    if(count($row) == 1) $row = explode(";", $row[0]);

                    $fullname = trim($row[0] ?? '');
                    $raw_phone = isset($row[1]) ? preg_replace('/[^0-9]/', '', $row[1]) : '';
                    $id_card = isset($row[2]) ? preg_replace('/[^0-9]/', '', $row[2]) : '';
                    $email = trim($row[3] ?? '');
                    $dob = trim($row[4] ?? '');
                    $gender = trim($row[5] ?? 'Nam');

                    if (strlen($raw_phone) == 9) $raw_phone = '0' . $raw_phone;
                    if (empty($raw_phone) || empty($fullname)) continue;

                    // Cư dân thuộc tòa ngoài phạm vi: bỏ qua, không ghi gì
                    $known = $this->residentModel->findResidentByPhone($raw_phone);
                    if ($known && !Auth::residentInScope($known->id)) { $countSkipped++; continue; }
                    // Manager không được gắn hồ sơ mới vào tài khoản sẵn có (theo SĐT hoặc email)
                    if (!$known && !Auth::isAdmin() && ($this->userModel->findUserByPhone($raw_phone)
                            || (!empty($email) && $this->userModel->findUserByEmail($email)))) { $countSkipped++; continue; }

                    // --- A. TẠO USER (MD5 + SALT) ---
                    $user_id = null;
                    $existPhone = $this->userModel->findUserByPhone($raw_phone);
                    
                    if ($existPhone) {
                        $user_id = $existPhone->id;
                    } 
                    elseif (!empty($email) && $this->userModel->findUserByEmail($email)) {
                         $existEmail = $this->userModel->findUserByEmail($email);
                         $user_id = $existEmail->id;
                    } 
                    else {
                        $salt = uniqid();
                        $dataUser = [
                            'name' => $fullname, 'email' => $email, 'phone' => $raw_phone,
                            'password' => md5(DEFAULT_RESIDENT_PASSWORD . $salt), // FIX SALT
                            'salt' => $salt,
                            'role' => 'resident', 'avatar' => 'default_user.png'
                        ];
                        $user_id = $this->userModel->createUser($dataUser);
                    }

                    if (!$user_id) continue;

                    // --- B. TẠO RESIDENT ---
                    $resident_id = null;
                    $existRes = $this->residentModel->findResidentByPhone($raw_phone);
                    if ($existRes) {
                        $resident_id = $existRes->id;
                    } else {
                        $resData = [
                            'user_id' => $user_id, 'fullname' => $fullname, 'phone' => $raw_phone,
                            'id_card' => $id_card, 'email' => $email, 'dob' => $dob, 'gender' => $gender
                        ];
                        $resident_id = $this->residentModel->addResident($resData);
                    }

                    // --- C. LIÊN KẾT TÒA NHÀ ---
                    if ($resident_id && !empty($target_building_id)) {
                        $this->residentModel->linkResidentToBuilding($resident_id, $target_building_id);
                        $countSuccess++;
                        
                        // Nếu là import từ trang gán phòng, gán luôn
                        if(isset($return_room)) {
                            $this->apartmentModel->assignResident($return_room, $resident_id);
                        }
                    }
                }
                fclose($handle);
                $note = $countSkipped ? " Bỏ qua $countSkipped dòng cần Admin xử lý (ngoài phạm vi hoặc đã có tài khoản)." : '';
                flash('msg_flash', "Import thành công $countSuccess cư dân." . $note, 'success');

            } catch (Exception $e) {
                flash('msg_flash', 'Lỗi: ' . $e->getMessage(), 'error');
            }
            header('location: ' . $redirect_url);
            exit;
        }
    }

    // =========================================================================
    // CÁC HÀM PHỤ TRỢ (Detail, Edit, Delete, Payment...) - GIỮ NGUYÊN
    // =========================================================================

    public function detail($room_id) {
        $aptModel = $this->model('Apartment');
        $residentModel = $this->model('Resident');
        $vehicleModel = $this->model('Vehicle');
        $serviceModel = $this->model('Service'); 
        $utilityModel = $this->model('Utility'); 
        $billModel = $this->model('Bill');
        
        $room = Auth::requireApartment($room_id);
        $room_id = (int)$room->id;

        $current_month = date('m-Y');
        $bill_db = $billModel->getBill($room_id, $current_month);
        $payment_status = $bill_db ? $bill_db->status : 0;
        
        $residents = $residentModel->getResidentsByBuildingScope($room->building_id); 
        $room_residents = [];
        $head = null;

        foreach($residents as $res) {
            if(isset($res->full_room_name) && isset($room->full_room_name)) {
                if(strpos($res->full_room_name, $room->full_room_name) !== false) {
                    $room_residents[] = $res;
                    if(!$head) $head = $res; 
                }
            }
        }
        
        $water_members = count($room_residents) ?: 1; 

        $vehicles = []; $vehicle_fee = 0;
        if ($head) {
            $vehicles = Auth::filterVehicles($vehicleModel->getVehiclesByResident($head->id));
            foreach($vehicles as $v) {
                $current_price = ($v->vehicle_type == 'motorbike') ? ($v->price_motorbike ?? 0) : ($v->price_car ?? 0);
                $v->parking_fee = $current_price;
                $vehicle_fee += $current_price;
            }
        }

        $registered_services = $serviceModel->getRegisteredServices($room_id);
        $service_fee = 0;
        foreach($registered_services as $sv) { $service_fee += $sv->price; }

        // Tính nước
        $current_month_ym = date('Y-m'); 
        $reading = $utilityModel->getReadingByMonth($room_id, $current_month_ym);
        if(!$reading) {
            $last_reading = $utilityModel->getLatestReading($room_id);
            $reading = (object) ['elec_old' => 0, 'elec_new' => 0, 'water_old' => ($last_reading ? $last_reading->water_new : 0), 'water_new' => 0];
        }
        $usage_water = max(0, $reading->water_new - $reading->water_old);

        $price_config = $utilityModel->getWaterPrices();
        $price_lv1 = $price_config->price_lv1 ?? 6000;
        $price_lv2 = $price_config->price_lv2 ?? 8000;
        $price_lv3 = $price_config->price_lv3 ?? 10000;

        $quota_lv1 = $water_members * 4;
        $quota_lv2 = $water_members * 2;
        $bill_water = 0; $detail_water = []; $remain = $usage_water;

        if ($remain > 0) {
            $use = min($remain, $quota_lv1); $cost = $use * $price_lv1;
            $bill_water += $cost; $remain -= $use;
            $detail_water[] = ['name' => 'Định mức 1', 'vol' => $use, 'price' => $price_lv1, 'total' => $cost];
        }
        if ($remain > 0) {
            $use = min($remain, $quota_lv2); $cost = $use * $price_lv2;
            $bill_water += $cost; $remain -= $use;
            $detail_water[] = ['name' => 'Định mức 2', 'vol' => $use, 'price' => $price_lv2, 'total' => $cost];
        }
        if ($remain > 0) {
            $cost = $remain * $price_lv3; $bill_water += $cost;
            $detail_water[] = ['name' => 'Ngoài Đ.Mức', 'vol' => $remain, 'price' => $price_lv3, 'total' => $cost];
        }

        $area = $room->area ?? 0;
        $price_per_m2 = $room->management_price ?? 6000;
        $management_fee = $area * $price_per_m2;
        $total_bill = $room->rent_price + $vehicle_fee + $bill_water + $service_fee + $management_fee;

        $data = [
            'room' => $room, 'head' => $head, 'residents' => $room_residents, 'vehicles' => $vehicles,
            'all_services' => $serviceModel->getServicesByBuilding($room->building_id),
            'registered_services' => $registered_services,
            'utility' => [
                'reading' => $reading, 'usage_water' => $usage_water, 'water_members' => $water_members,
                'detail_water' => $detail_water, 'month' => $current_month_ym,
                'prices' => ['lv1' => $price_lv1, 'lv2' => $price_lv2, 'lv3' => $price_lv3]
            ],
            'management' => ['area' => $area, 'price' => $price_per_m2, 'total' => $management_fee],
            'bill' => [
                'rent' => $room->rent_price, 'water' => $bill_water, 'vehicle' => $vehicle_fee,
                'service' => $service_fee, 'management' => $management_fee, 'total' => $total_bill, 'status' => $payment_status
            ]
        ];
        $this->view('residents/detail_manager', $data);
    }

    public function confirm_payment() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $room_id = (int)Auth::requireApartment($_POST['room_id'] ?? null)->id;
            $month = $_POST['month'];
            $total = $_POST['total_money'];
            if($this->model('Bill')->updatePaymentStatus($room_id, $month, $total, 1)) {
                flash('msg_flash', 'Thanh toán thành công!', 'success');
            }
            header('location: ' . URLROOT . '/residents/detail_manager/' . $room_id);
        }
    }

    public function save_utility() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $room_id = (int)Auth::requireApartment($_POST['room_id'] ?? null)->id;
            $dataRead = [
                'apartment_id' => $room_id, 'month' => $_POST['month'],
                'elec_old' => 0, 'elec_new' => 0, 'water_old' => 0, 'water_new' => $_POST['water_new']
            ];
            $this->model('Utility')->saveReading($dataRead);
            $message = 'Đã lưu chỉ số nước!';
            $type = 'success';
            if(isset($_POST['price_lv1'])) {
                // Đơn giá nước dùng chung cho TẤT CẢ tòa nhà -> chỉ Admin được đổi
                if (Auth::isAdmin()) {
                    $this->model('Utility')->updateWaterPrices($_POST['price_lv1'], $_POST['price_lv2'], $_POST['price_lv3']);
                } elseif ($this->waterPricesChanged($_POST)) {
                    $message = 'Đã lưu chỉ số nước. Đơn giá nước không đổi: chỉ Admin được sửa.';
                    $type = 'warning';
                }
            }
            flash('msg_flash', $message, $type);
            header('location: ' . URLROOT . '/residents/detail_manager/' . $room_id);
        }
    }

    public function save_services() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $room = Auth::requireApartment($_POST['room_id'] ?? null);
            $room_id = (int)$room->id;
            $selected_services = (array)($_POST['services'] ?? []);
            // Mọi dịch vụ phải thuộc đúng tòa của phòng (kiểm tra hết trước khi ghi)
            foreach ($selected_services as $i => $service_id) {
                $service = Auth::requireService($service_id);
                Auth::allow((int)$service->building_id === (int)$room->building_id);
                $selected_services[$i] = (int)$service->id;
            }
            $this->model('Service')->updateRoomServices($room_id, $selected_services);
            flash('msg_flash', 'Cập nhật dịch vụ thành công!', 'success');
            header('location: ' . URLROOT . '/residents/detail_manager/' . $room_id);
        }
    }

    public function save_management() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $room_id = (int)Auth::requireApartment($_POST['room_id'] ?? null)->id;
            $price = $_POST['management_price'];
            $this->model('Apartment')->updateManagementPrice($room_id, $price);
            flash('msg_flash', 'Đã cập nhật phí quản lý!', 'success');
            header('location: ' . URLROOT . '/residents/detail_manager/' . $room_id);
        }
    }

    // Các hàm Edit, Delete, Unassign, Add Vehicle... giữ nguyên logic của file 1
    public function edit($id) {
        $resident = Auth::requireResidentControl($id);
        $id = (int)$resident->id;
        $building_id_post = isset($_POST['building_id']) ? $_POST['building_id'] : (isset($_GET['building_id']) ? $_GET['building_id'] : '');
        $building_id_post = $this->scopedBuildingId($building_id_post, false);
        if (!empty($_POST['new_license_plate']) && $building_id_post !== '') {
            Auth::requireResidentInBuilding($id, $building_id_post);
        }

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $dataRes = [
                'id' => $id, 'fullname' => trim($_POST['fullname']), 'phone' => trim($_POST['phone']),
                'id_card' => trim($_POST['id_card']), 'email' => trim($_POST['email']),
                'dob' => $_POST['dob'], 'gender' => $_POST['gender']
            ];
            $this->residentModel->updateResident($dataRes);

            // Xử lý xe (logic cũ)
            if (!empty($_POST['new_license_plate'])) {
                $v_type = $_POST['new_vehicle_type']; $v_plate = strtoupper(trim($_POST['new_license_plate']));
                $v_brand = trim($_POST['new_brand']);
                $all_basements = $this->model('Basement')->getBasementsByBuilding($building_id_post);
                $assigned_basement_id = null;
                if ($all_basements) {
                    foreach ($all_basements as $base) {
                        $limit = ($v_type == 'motorbike') ? $base->max_motorbikes : $base->max_cars;
                        $current = $this->model('Vehicle')->countVehiclesInBasement($base->id, $v_type);
                        if ($current < $limit) { $assigned_basement_id = $base->id; break; }
                    }
                }
                if ($assigned_basement_id) {
                    $this->model('Vehicle')->addVehicle([
                        'resident_id' => $id, 'building_id' => $building_id_post,
                        'basement_id' => $assigned_basement_id, 'vehicle_type' => $v_type,
                        'license_plate' => $v_plate, 'brand' => $v_brand
                    ]);
                } else { flash('msg_flash', 'Hầm hết chỗ!', 'warning'); }
            }
            flash('msg_flash', 'Cập nhật thành công!', 'success');
            header('location: ' . URLROOT . '/residents?building_id=' . $building_id_post); exit;
        }
        $this->view('residents/edit_manager', ['resident' => $resident]);
    }

    public function delete($resident_id) {
        $resident_id = (int)Auth::requireResidentControl($resident_id)->id;

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $this->residentModel->deleteResident($resident_id);
            flash('msg_flash', 'Đã xóa cư dân.', 'success');
        }
        if(isset($_POST['return_building'])) header('location: ' . URLROOT . '/residents?building_id=' . $_POST['return_building']);
        elseif(isset($_POST['return_room'])) header('location: ' . URLROOT . '/residents/assign_manager/' . $_POST['return_room']);
        else header('location: ' . URLROOT . '/residents');
    }

    public function unassign($resident_id) {
        $resident_id = (int)Auth::requireResident($resident_id)->id;
        // Gỡ khỏi phòng tác động mọi phòng của cư dân -> cần quyền với tất cả các phòng đó
        foreach ($this->apartmentModel->getApartmentBuildingIdsOfResident($resident_id) as $bid) {
            Auth::allow(Auth::canAccessBuilding($bid));
        }

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $this->apartmentModel->removeResidentFromApartment($resident_id);
            flash('msg_flash', 'Đã gỡ cư dân khỏi phòng.', 'success');
        }
        $return_room = isset($_POST['return_room']) ? $_POST['return_room'] : '';
        if($return_room) header('location: ' . URLROOT . '/residents/assign_manager/' . $return_room);
        else header('location: ' . $_SERVER['HTTP_REFERER']);
    }

    public function add_vehicle() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $basement = Auth::requireBasement($_POST['basement_id'] ?? null);
            $building_id = (int)$basement->building_id;
            Auth::allow(Auth::id($_POST['building_id'] ?? null) === $building_id);
            $resident_id = (int)Auth::requireResidentInBuilding($_POST['resident_id'] ?? null, $building_id)->id;

            $vehicleModel = $this->model('Vehicle');
            if ($vehicleModel->isBasementFull($_POST['basement_id'], $_POST['vehicle_type'])) {
                flash('msg_flash', 'Hầm hết chỗ!', 'error');
            } else {
                $vehicleModel->addVehicle([
                    'resident_id' => $resident_id, 'building_id' => $building_id,
                    'basement_id' => (int)$basement->id, 'vehicle_type' => $_POST['vehicle_type'],
                    'license_plate' => strtoupper(trim($_POST['license_plate'])), 'brand' => trim($_POST['brand'])
                ]);
                flash('msg_flash', 'Đăng ký xe thành công!', 'success');
            }
            header('location: ' . $_SERVER['HTTP_REFERER']);
        }
    }

    public function delete_vehicle($id) {
        $id = (int)Auth::requireVehicle($id)->id;
        $this->model('Vehicle')->deleteVehicle($id);
        flash('msg_flash', 'Đã hủy xe.', 'success');
        header('location: ' . $_SERVER['HTTP_REFERER']);
    }

    public function get_vehicles_json($resident_id) {
        $resident_id = (int)Auth::requireResident($resident_id)->id;
        header('Content-Type: application/json');
        echo json_encode(Auth::filterVehicles($this->model('Vehicle')->getVehiclesByResident($resident_id))); exit;
    }

    // '' khi không truyền và không bắt buộc; ngược lại phải là tòa tồn tại và trong phạm vi
    private function scopedBuildingId($value, $required) {
        if (($value === '' || $value === null) && !$required) return '';
        return (int)Auth::requireBuilding($value)->id;
    }

    private function waterPricesChanged($post) {
        $current = $this->model('Utility')->getWaterPrices();
        foreach (['price_lv1' => 6000, 'price_lv2' => 8000, 'price_lv3' => 10000] as $key => $default) {
            if ((float)($post[$key] ?? 0) != (float)($current->$key ?? $default)) return true;
        }
        return false;
    }
}
?>