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
    // [CORE LOGIC] TẠO HỒ SƠ MỚI. Trùng SĐT/email KHÔNG phải bằng chứng danh tính:
    // không bao giờ tự gắn vào tài khoản hay hồ sơ sẵn có.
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

        if ($email !== '' && !Email::isValid($email)) {
            flash('msg_flash', 'Email không hợp lệ', 'error');
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        // Manager không được kéo cư dân của tòa khác về phạm vi của mình (kiểm tra trước khi ghi)
        $known = $this->residentModel->findResidentByPhone($phone);
        Auth::allow(!$known || Auth::residentInScope($known->id));
        Auth::allow($known || Auth::isAdmin() || !$this->userModel->findUserByPhone($phone));

        if ($known) {
            if ($this->residentModel->checkResidentInBuilding($known->id, $building_id)) {
                flash('msg_flash', 'Cư dân này đã có trong danh sách tòa nhà rồi!', 'warning');
                $this->redirectBack($context, $building_id, $apartment_id);
            }
            if (!Auth::canControlResident($known->id)) {
                flash('msg_flash', 'Hồ sơ này còn liên quan tòa nhà ngoài phạm vi của bạn. Vui lòng liên hệ Admin.', 'error');
                $this->redirectBack($context, $building_id, $apartment_id);
            }
            // Người thao tác phải chọn rõ ràng hồ sơ sẵn có; chưa ghi gì ở bước này.
            $this->view('residents/confirm_link', ['resident' => $known,
                'building' => Auth::requireBuilding($building_id), 'apartment_id' => $apartment_id]);
            exit;
        }

        if ($this->userModel->identifierTaken($phone, $email) || $this->residentModel->identifierTaken(null, $email)) {
            error_log("Identity conflict while adding a resident to building $building_id by user " . Auth::user()->id);
            flash('msg_flash', 'SĐT hoặc email đã thuộc tài khoản/hồ sơ khác: cần Admin xác minh thủ công. Chưa tạo gì.', 'error');
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        try {
            $account = $this->createResidentRecord([
                'fullname' => $fullname, 'phone' => $phone, 'id_card' => $id_card,
                'email' => $email, 'dob' => $dob, 'gender' => $gender
            ], $building_id, $context == 'assign' ? $apartment_id : null);
        } catch (PDOException $e) {
            error_log('Resident not created, SQLSTATE ' . $e->getCode());
            flash('msg_flash', 'Lỗi: không tạo được cư dân (CCCD, SĐT hoặc email bị trùng, hoặc dữ liệu không hợp lệ).', 'error');
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        $back = $context == 'assign' && $apartment_id
            ? '/apartments?building_id=' . $building_id : '/residents?building_id=' . $building_id;
        if ($account['password'] !== null) $this->showCredentials([$account], URLROOT . $back);
        flash('msg_flash', 'Thêm cư dân thành công! Tài khoản đăng nhập chưa được kích hoạt (Admin cấp mật khẩu).', 'success');
        $this->redirect($back);
    }

    /** Account, resident, building link and room in one transaction. Only an admin receives a credential. */
    private function createResidentRecord(array $data, $building_id, $apartment_id) {
        return Database::transaction(function () use ($data, $building_id, $apartment_id) {
            $account = $this->userModel->createAccount($data['fullname'], $data['email'], $data['phone'], Auth::RESIDENT, Auth::isAdmin());
            $resident_id = $this->residentModel->addResident(['user_id' => $account['id']] + $data);
            if ($building_id) $this->residentModel->linkResidentToBuilding($resident_id, $building_id);
            if ($apartment_id) $this->apartmentModel->assignResident($apartment_id, $resident_id);
            return $account;
        });
    }

    /** Explicit, server-checked link of an existing resident profile to a building. */
    public function link_building() {
        $this->requirePost();
        Csrf::validate();
        $resident_id = (int)Auth::requireResidentControl($_POST['resident_id'] ?? null)->id;
        $building_id = (int)Auth::requireBuilding($_POST['building_id'] ?? null)->id;
        $apartment_id = null;
        if (!empty($_POST['apartment_id'])) {
            $room = Auth::requireApartment($_POST['apartment_id']);
            Auth::allow((int)$room->building_id === $building_id);
            $apartment_id = (int)$room->id;
        }
        Database::transaction(function () use ($resident_id, $building_id, $apartment_id) {
            $this->residentModel->linkResidentToBuilding($resident_id, $building_id);
            if ($apartment_id) $this->apartmentModel->assignResident($apartment_id, $resident_id);
        });
        flash('msg_flash', 'Đã liên kết cư dân vào tòa nhà.', 'success');
        $this->redirect($apartment_id ? '/apartments?building_id=' . $building_id : '/residents?building_id=' . $building_id);
    }

    /** Admin issues a temporary password to the account of a resident (first activation or reset). */
    public function reset_account($resident_id) {
        Auth::requireRole(Auth::ADMIN);
        $resident = Auth::requireResident($resident_id);
        $this->requirePost();
        Csrf::validate();
        $back = '/residents/edit/' . (int)$resident->id;

        $user = $resident->user_id ? $this->userModel->getUserById($resident->user_id) : false;
        if (!$user || $user->role !== Auth::RESIDENT) {
            error_log('Resident ' . (int)$resident->id . ' has no resident account; manual verification needed');
            flash('msg_flash', 'Hồ sơ không gắn với tài khoản cư dân: cần xác minh thủ công.', 'error');
            $this->redirect($back);
        }
        $email = $user->email ?: Email::normalize($resident->email);
        if (!Email::isValid($email) || $this->userModel->identifierTaken(null, $email, $user->id)) {
            flash('msg_flash', 'Lỗi: tài khoản cần một email đăng nhập hợp lệ và không trùng.', 'error');
            $this->redirect($back);
        }
        if (!$user->email) {
            try {
                $this->userModel->setEmail($user->id, $email);
            } catch (PDOException $e) {
                if (!Database::isDuplicate($e)) throw $e;
                flash('msg_flash', 'Lỗi: email đã thuộc tài khoản khác.', 'error');
                $this->redirect($back);
            }
        }
        $password = $this->userModel->issueTemporaryPassword($user->id);
        $this->showCredentials([['fullname' => $user->fullname, 'email' => $email, 'password' => $password]], URLROOT . $back);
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
        $this->requirePost();
        Csrf::validate();
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {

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

            // 3. Đọc và kiểm tra file (hỗ trợ cả 2 tên input)
            try {
                $rows = CsvHelper::read(['file_excel', 'file_csv'], [CsvHelper::NAME, CsvHelper::PHONE,
                    CsvHelper::ID_CARD, CsvHelper::EMAIL, CsvHelper::DOB, CsvHelper::GENDER], 4);
            } catch (UploadException $e) {
                flash('msg_flash', 'Lỗi: ' . $e->getMessage(), 'error');
                header('location: ' . $redirect_url); exit;
            }

            try {
                $countSuccess = 0;
                $countSkipped = 0;
                $countFailed = 0;
                $issued = [];

                foreach ($rows as $row) {
                    if ($row === null) { $countFailed++; continue; }
                    [$fullname, $raw_phone, $card, $email, $dob, $gender] = $row;
                    $raw_phone = CsvHelper::phone($raw_phone);
                    $id_card = preg_replace('/[^0-9]/', '', $card);
                    $dob = CsvHelper::date($dob);
                    $gender = CsvHelper::gender($gender);
                    if (!CsvHelper::validName($fullname) || !preg_match('/^[0-9]{9,11}$/', $raw_phone)
                            || strlen($id_card) > 20 || $dob === null || $gender === null) {
                        $countFailed++;
                        continue;
                    }

                    // Cư dân thuộc tòa ngoài phạm vi: bỏ qua, không ghi gì
                    $known = $this->residentModel->findResidentByPhone($raw_phone);
                    if ($known) {
                        // Hồ sơ sẵn có: không tự liên kết sang tòa khác
                        if (Auth::residentInScope($known->id) && !empty($target_building_id)
                                && $this->residentModel->checkResidentInBuilding($known->id, $target_building_id)) {
                            if (isset($return_room)) $this->apartmentModel->assignResident($return_room, $known->id);
                            $countSuccess++;
                        } else {
                            $countSkipped++;
                        }
                        continue;
                    }
                    // Trùng SĐT/email với tài khoản hoặc hồ sơ khác: cần xác minh thủ công
                    if ($this->userModel->identifierTaken($raw_phone, $email) || $this->residentModel->identifierTaken(null, $email)) {
                        error_log('Identity conflict in resident import: a row was skipped, user ' . Auth::user()->id);
                        $countSkipped++;
                        continue;
                    }

                    if ($email !== '' && !Email::isValid($email)) {
                        $countFailed++;
                        continue;
                    }

                    try {
                        $account = $this->createResidentRecord([
                            'fullname' => $fullname, 'phone' => $raw_phone, 'id_card' => $id_card,
                            'email' => $email, 'dob' => $dob ?: null, 'gender' => $gender
                        ], $target_building_id ?: null, $return_room ?? null);
                        if ($account['password'] !== null) $issued[] = $account;
                        $countSuccess++;
                    } catch (PDOException $e) {
                        error_log('Import row not created, SQLSTATE ' . $e->getCode());
                        $countFailed++;
                    }
                }
                $note = $countSkipped ? " Bỏ qua $countSkipped dòng cần Admin xử lý (ngoài phạm vi, đã có hồ sơ/tài khoản)." : '';
                if ($countFailed) $note .= " $countFailed dòng lỗi dữ liệu, không tạo.";
                if ($issued) $this->showCredentials($issued, $redirect_url, "Import thành công $countSuccess cư dân." . $note);
                flash('msg_flash', "Import thành công $countSuccess cư dân." . $note, 'success');
            } catch (Exception $e) {
                error_log('Resident import stopped, code ' . $e->getCode());
                flash('msg_flash', 'Lỗi: import bị dừng. Kiểm tra lại danh sách cư dân.', 'error');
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
            $month = $this->monthOrNull($_POST['month'] ?? null);
            $total = Input::amount($_POST['total_money'] ?? null);
            if ($month === null || $total === null) {
                flash('msg_flash', 'Lỗi: tháng hoặc số tiền không hợp lệ.', 'error');
                $this->redirect('/residents/detail_manager/' . $room_id);
            }
            if($this->model('Bill')->updatePaymentStatus($room_id, $month, $total, 1)) {
                flash('msg_flash', 'Thanh toán thành công!', 'success');
            }
            header('location: ' . URLROOT . '/residents/detail_manager/' . $room_id);
        }
    }

    public function save_utility() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $room_id = (int)Auth::requireApartment($_POST['room_id'] ?? null)->id;
            $month = $this->monthOrNull($_POST['month'] ?? null);
            $water = Input::int($_POST['water_new'] ?? null);
            $prices = [];
            if (isset($_POST['price_lv1'])) {
                foreach (['price_lv1', 'price_lv2', 'price_lv3'] as $key) $prices[] = Input::amount($_POST[$key] ?? null);
            }
            if ($month === null || $water === null || in_array(null, $prices, true)) {
                flash('msg_flash', 'Lỗi: chỉ số hoặc đơn giá nước không hợp lệ.', 'error');
                $this->redirect('/residents/detail_manager/' . $room_id);
            }
            $dataRead = [
                'apartment_id' => $room_id, 'month' => $month,
                'elec_old' => 0, 'elec_new' => 0, 'water_old' => 0, 'water_new' => $water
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
            $price = Input::int($_POST['management_price'] ?? null);
            if ($price === null) {
                flash('msg_flash', 'Lỗi: đơn giá quản lý phải là số nguyên không âm.', 'error');
                $this->redirect('/residents/detail_manager/' . $room_id);
            }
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
            // Đổi SĐT/email sang của người khác: từ chối
            $newPhone = $dataRes['phone'] !== $resident->phone ? $dataRes['phone'] : null;
            $newEmail = $dataRes['email'] !== (string)$resident->email ? $dataRes['email'] : '';
            if (($newEmail !== '' && !Email::isValid($newEmail))
                    || $this->userModel->identifierTaken($newPhone, $newEmail, (int)$resident->user_id)
                    || $this->residentModel->identifierTaken($newPhone, $newEmail, $id)) {
                flash('msg_flash', 'Lỗi: email không hợp lệ, hoặc SĐT/email đã thuộc tài khoản/hồ sơ khác.', 'error');
                $this->redirect('/residents/edit/' . $id);
            }
            $this->residentModel->updateResident($dataRes);

            // Xử lý xe (logic cũ)
            if (!empty($_POST['new_license_plate'])) {
                $v_type = Input::oneOf($_POST['new_vehicle_type'] ?? null, ['motorbike', 'car']);
                $plate = Input::text($_POST['new_license_plate'], 20);
                $v_brand = trim(is_string($_POST['new_brand'] ?? null) ? $_POST['new_brand'] : '');
                if ($v_type === null || $plate === null || mb_strlen($v_brand, 'UTF-8') > 50) {
                    flash('msg_flash', 'Lỗi: thông tin xe không hợp lệ, chưa thêm xe.', 'error');
                    $this->redirect('/residents/edit/' . $id);
                }
                $v_plate = strtoupper($plate);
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
        if ($building = Auth::id($_POST['return_building'] ?? null)) header('location: ' . URLROOT . '/residents?building_id=' . $building);
        elseif ($room = Auth::id($_POST['return_room'] ?? null)) header('location: ' . URLROOT . '/residents/assign_manager/' . $room);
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
        if ($return_room = Auth::id($_POST['return_room'] ?? null)) $this->redirect('/residents/assign_manager/' . $return_room);
        $this->redirectBackOr('/apartments');
    }

    public function add_vehicle() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $basement = Auth::requireBasement($_POST['basement_id'] ?? null);
            $building_id = (int)$basement->building_id;
            Auth::allow(Auth::id($_POST['building_id'] ?? null) === $building_id);
            $resident_id = (int)Auth::requireResidentInBuilding($_POST['resident_id'] ?? null, $building_id)->id;

            $type = Input::oneOf($_POST['vehicle_type'] ?? null, ['motorbike', 'car']);
            $plate = Input::text($_POST['license_plate'] ?? null, 20);
            $brand = trim(is_string($_POST['brand'] ?? null) ? $_POST['brand'] : '');
            $back = '/residents?building_id=' . $building_id;
            if ($type === null || $plate === null || mb_strlen($brand, 'UTF-8') > 50) {
                flash('msg_flash', 'Lỗi: thông tin xe không hợp lệ.', 'error');
                $this->redirectBackOr($back);
            }

            $vehicleModel = $this->model('Vehicle');
            if ($vehicleModel->isBasementFull((int)$basement->id, $type)) {
                flash('msg_flash', 'Hầm hết chỗ!', 'error');
            } else {
                $vehicleModel->addVehicle([
                    'resident_id' => $resident_id, 'building_id' => $building_id,
                    'basement_id' => (int)$basement->id, 'vehicle_type' => $type,
                    'license_plate' => strtoupper($plate), 'brand' => $brand
                ]);
                flash('msg_flash', 'Đăng ký xe thành công!', 'success');
            }
            $this->redirectBackOr($back);
        }
    }

    public function delete_vehicle($id) {
        $vehicle = Auth::requireVehicle($id); // building of the vehicle and of its basement
        Auth::requireResident($vehicle->resident_id); // and the owner is in scope
        $this->model('Vehicle')->deleteVehicle((int)$vehicle->id);
        flash('msg_flash', 'Đã hủy xe.', 'success');
        $this->redirectBackOr('/residents?building_id=' . (int)$vehicle->building_id);
    }

    public function get_vehicles_json($resident_id) {
        $resident_id = (int)Auth::requireResident($resident_id)->id;
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(Auth::filterVehicles($this->model('Vehicle')->getVehiclesByResident($resident_id))); exit;
    }

    // '' khi không truyền và không bắt buộc; ngược lại phải là tòa tồn tại và trong phạm vi
    private function scopedBuildingId($value, $required) {
        if (($value === '' || $value === null) && !$required) return '';
        return (int)Auth::requireBuilding($value)->id;
    }

    private function monthOrNull($value) {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : null;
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