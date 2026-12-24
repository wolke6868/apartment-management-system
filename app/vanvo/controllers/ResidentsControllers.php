<?php
class ResidentsControllers extends Controller {
    const VEHICLE_ERRORS = [
        'DUPLICATE' => 'Biển số này đã được đăng ký.',
        'FULL' => 'Hầm hết chỗ!',
        'BUSY' => 'Hệ thống đang đăng ký xe khác, hãy thử lại.',
        'ERROR' => 'Không đăng ký được xe.',
    ];
    const ROOM_TAKEN = 'Lỗi: phòng đang bảo trì hoặc đã có cư dân khác. Chưa thay đổi gì.';
    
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
                } else {
                    flash('msg_flash', self::ROOM_TAKEN, 'error');
                }
                header('location: ' . URLROOT . '/apartments?building_id=' . $current_building_id); exit;
            }
        }
        $data = ['apartment' => $apartment, 'waiting_list' => $waiting_list];
        $this->view(Auth::isAdmin() ? 'residents/assign' : 'residents/assign_manager', $data);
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
                flash('msg_flash', self::ROOM_TAKEN, 'error');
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
        $dob = $postData['dob'] ?? '';
        $gender = $postData['gender'] ?? '';

        if (!preg_match('/^[0-9]{9,11}$/', $phone)) {
            flash('msg_flash', 'SĐT không hợp lệ', 'error'); 
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        if ($email !== '' && !Email::isValid($email)) {
            flash('msg_flash', 'Email không hợp lệ', 'error');
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        // Kiểm tra phòng trước khi tạo bất kỳ bản ghi nào
        if ($context == 'assign' && !$this->apartmentModel->canReceiveResident($apartment_id)) {
            flash('msg_flash', self::ROOM_TAKEN, 'error');
            $this->redirect('/apartments?building_id=' . $building_id);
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

        $profile = ResidentInput::normalize(['fullname' => $fullname, 'phone' => $phone, 'id_card' => $id_card,
            'email' => $email, 'dob' => $dob, 'gender' => $gender]);
        if ($error = ResidentInput::error($profile)) {
            flash('msg_flash', 'Lỗi: ' . $error, 'error');
            $this->redirectBack($context, $building_id, $apartment_id);
        }

        try {
            $account = $this->createResidentRecord($profile, $building_id, $context == 'assign' ? $apartment_id : null);
        } catch (RoomTakenException $e) {
            flash('msg_flash', self::ROOM_TAKEN, 'error');
            $this->redirectBack($context, $building_id, $apartment_id);
        } catch (PDOException $e) {
            error_log('Resident not created, SQLSTATE ' . $e->getCode());
            flash('msg_flash', 'Lỗi: không tạo được cư dân (số giấy tờ tùy thân, SĐT hoặc email bị trùng, hoặc dữ liệu không hợp lệ).', 'error');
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
            if ($apartment_id && !$this->apartmentModel->assignResident($apartment_id, $resident_id)) throw new RoomTakenException;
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
        try {
            Database::transaction(function () use ($resident_id, $building_id, $apartment_id) {
                $this->residentModel->linkResidentToBuilding($resident_id, $building_id);
                if ($apartment_id && !$this->apartmentModel->assignResident($apartment_id, $resident_id)) throw new RoomTakenException;
            });
        } catch (RoomTakenException $e) {
            flash('msg_flash', self::ROOM_TAKEN, 'error');
            $this->redirect('/apartments?building_id=' . $building_id);
        }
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
        fputcsv($output, ['Họ và Tên', 'Số điện thoại', 'Số giấy tờ tùy thân', 'Email', 'Ngày sinh (YYYY-mm-dd)', 'Giới tính']);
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

            // Gán vào một phòng: phòng chỉ có một người đứng tên nên file chỉ được có một hồ sơ. Kiểm tra trước khi ghi.
            if (isset($return_room)) {
                if (count($rows) > 1) {
                    flash('msg_flash', 'Lỗi: khi gán vào một căn hộ, file chỉ được có một hồ sơ. Chưa tạo gì.', 'error');
                    header('location: ' . $redirect_url); exit;
                }
                $phone = $rows[0] === null ? '' : CsvHelper::phone($rows[0][1]);
                $occupant = $phone === '' ? null : $this->residentModel->findResidentByPhone($phone);
                if (!$this->apartmentModel->canReceiveResident($return_room, $occupant->id ?? null)) {
                    flash('msg_flash', self::ROOM_TAKEN, 'error');
                    header('location: ' . $redirect_url); exit;
                }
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
                            || $dob === null || $gender === null) {
                        $countFailed++;
                        continue;
                    }

                    // Cư dân thuộc tòa ngoài phạm vi: bỏ qua, không ghi gì
                    $known = $this->residentModel->findResidentByPhone($raw_phone);
                    if ($known) {
                        // Hồ sơ sẵn có: không tự liên kết sang tòa khác
                        if (Auth::residentInScope($known->id) && !empty($target_building_id)
                                && $this->residentModel->checkResidentInBuilding($known->id, $target_building_id)) {
                            if (isset($return_room) && !$this->apartmentModel->assignResident($return_room, $known->id)) {
                                $countFailed++;
                                continue;
                            }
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

                    $profile = ResidentInput::normalize(['fullname' => $fullname, 'phone' => $raw_phone, 'id_card' => $id_card,
                        'email' => $email, 'dob' => $dob, 'gender' => $gender]);
                    if (ResidentInput::error($profile)) {
                        $countFailed++;
                        continue;
                    }

                    try {
                        $account = $this->createResidentRecord($profile, $target_building_id ?: null, $return_room ?? null);
                        if ($account['password'] !== null) $issued[] = $account;
                        $countSuccess++;
                    } catch (RoomTakenException $e) {
                        $countFailed++;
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
        $room = Auth::requireApartment($room_id);
        $room_id = (int)$room->id;
        $serviceModel = $this->model('Service');

        $billing = new BillingService;
        $period = BillingPeriod::current();
        $quote = $billing->quote($room_id, $period);
        $bill = $billing->findBill($room_id, $period);
        $head = $quote['resident'];

        $data = [
            'room' => $quote['room'], 'head' => $head, 'residents' => $head ? [$head] : [],
            'vehicles' => $quote['vehicles'],
            'all_services' => $serviceModel->getServicesByBuilding($room->building_id),
            'registered_services' => $quote['services'],
            'period' => $period, 'quote' => $quote,
            // An existing bill shows what was stored; it is never recomputed with today's prices.
            'bill' => $bill ?: null, 'earlier_bills' => $billing->earlierBills($room_id, $period)
        ];
        $this->view('residents/detail_manager', $data);
    }

    public function issue_bill() {
        $this->billAction(function (BillingService $billing, $room_id, $month, $shown) {
            return $billing->issue($room_id, $month, $shown);
        }, [
            'ok' => ['Đã phát hành hóa đơn.', 'success'],
            'period' => ['Lỗi: chỉ phát hành được hóa đơn của kỳ hiện tại.', 'error'],
            'issued' => ['Hóa đơn kỳ này đã được phát hành trước đó. Không ghi thêm.', 'warning'],
            'paid' => ['Hóa đơn kỳ này đã thu tiền. Không ghi thêm.', 'warning'],
            'unverified' => ['Lỗi: kỳ này đã có hóa đơn cũ cần xác minh. Không ghi đè.', 'error'],
            'incomplete' => ['Lỗi: hóa đơn chưa đủ dữ liệu nên chưa thể phát hành.', 'error'],
            'changed' => ['Tổng tiền đã thay đổi so với lúc hiển thị. Hãy kiểm tra rồi phát hành lại.', 'error'],
        ]);
    }

    public function confirm_payment() {
        $this->billAction(function (BillingService $billing, $room_id, $month, $shown) {
            return $billing->confirmPayment($room_id, $month, $shown);
        }, [
            'ok' => ['Thanh toán thành công!', 'success'],
            'period' => ['Lỗi: không thu được hóa đơn của kỳ chưa tới.', 'error'],
            'none' => ['Lỗi: kỳ này chưa phát hành hóa đơn.', 'error'],
            'paid' => ['Hóa đơn kỳ này đã được xác nhận thu trước đó. Không ghi thêm.', 'warning'],
            'unverified' => ['Lỗi: hóa đơn cũ cần xác minh, chưa được xác nhận thu.', 'error'],
            'changed' => ['Số tiền không khớp hóa đơn đã phát hành. Hãy tải lại trang.', 'error'],
        ]);
    }

    /** Shared checks of issuing and collecting a bill. total_money is only what the user saw on screen. */
    private function billAction(callable $action, array $messages) {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $room_id = (int)Auth::requireApartment($_POST['room_id'] ?? null)->id;
            $back = '/residents/detail_manager/' . $room_id;
            $month = $_POST['month'] ?? null;
            $shown = Input::int($_POST['total_money'] ?? null);
            if (!BillingPeriod::isValid($month) || $shown === null) {
                flash('msg_flash', 'Lỗi: tháng hoặc số tiền không hợp lệ.', 'error');
                $this->redirect($back);
            }
            try {
                $result = $action(new BillingService, $room_id, $month, $shown);
            } catch (PDOException $e) {
                // The transaction has been rolled back.
                error_log('Bill not written, SQLSTATE ' . $e->getCode());
                $result = 'failed';
            }
            $messages['failed'] = ['Lỗi: không ghi nhận được. Chưa thay đổi gì.', 'error'];
            flash('msg_flash', ...$messages[$result]);
            $this->redirect($back);
        }
    }
    public function save_utility() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $room = Auth::requireApartment($_POST['room_id'] ?? null);
            $room_id = (int)$room->id;
            $building_id = (int)$room->building_id;
            $back = '/residents/detail_manager/' . $room_id;
            $month = $_POST['month'] ?? null;

            // Validate every field before writing anything.
            $hasReading = isset($_POST['water_new']) && $_POST['water_new'] !== '';
            $closing = $hasReading ? Input::int($_POST['water_new'], 0, BillingService::MAX_METER) : null;
            $hasOpening = isset($_POST['water_old']) && $_POST['water_old'] !== '';
            $opening = $hasOpening ? Input::int($_POST['water_old'], 0, BillingService::MAX_METER) : null;
            $prices = [];
            if (isset($_POST['price_lv1'])) {
                foreach (['price_lv1', 'price_lv2', 'price_lv3'] as $key) $prices[] = Input::int($_POST[$key] ?? null, 0, 1000000);
            }
            if (!BillingPeriod::isValid($month) || ($hasReading && $closing === null) || ($hasOpening && $opening === null)
                    || in_array(null, $prices, true)) {
                flash('msg_flash', 'Lỗi: chỉ số hoặc đơn giá nước không hợp lệ.', 'error');
                $this->redirect($back);
            }

            $billing = new BillingService;
            $changed = $prices && $prices !== $billing->waterPrices($building_id);
            if (!$hasReading && !($changed && Auth::isAdmin())) {
                flash('msg_flash', 'Lỗi: chưa nhập chỉ số mới.', 'error');
                $this->redirect($back);
            }
            if ($hasReading) {
                if ($month !== BillingPeriod::current()) {
                    flash('msg_flash', 'Lỗi: chỉ ghi được chỉ số của kỳ hiện tại. Hãy tải lại trang.', 'error');
                    $this->redirect($back);
                }
                $error = $billing->saveReading($room_id, $month, $closing, $opening);
                if ($error !== null) {
                    flash('msg_flash', 'Lỗi: ' . $error, 'error');
                    $this->redirect($back);
                }
            }

            $message = $hasReading ? 'Đã lưu chỉ số nước!' : 'Đã cập nhật đơn giá nước của tòa nhà.';
            $type = 'success';
            if ($changed) {
                // Đơn giá theo tòa nhà; chỉ Admin được đổi.
                if (Auth::isAdmin()) {
                    $billing->saveWaterPrices($building_id, $prices);
                } else {
                    $message = 'Đã lưu chỉ số nước. Đơn giá nước không đổi: chỉ Admin được sửa.';
                    $type = 'warning';
                }
            }
            flash('msg_flash', $message, $type);
            $this->redirect($back);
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
            $dataRes = ResidentInput::normalize($_POST);
            // A field that is not changed keeps its stored value, valid or not: old profiles stay editable.
            $changed = ResidentInput::changedFields($dataRes, $resident);
            if ($error = ResidentInput::error($dataRes, $changed)) {
                flash('msg_flash', 'Lỗi: ' . $error, 'error');
                $this->redirect('/residents/edit/' . $id);
            }
            foreach (array_diff(ResidentInput::FIELDS, $changed) as $field) $dataRes[$field] = $resident->$field;
            $dataRes['id'] = $id;
            // Đổi SĐT/email sang của người khác: từ chối
            $newPhone = $dataRes['phone'] !== $resident->phone ? $dataRes['phone'] : null;
            $newEmail = $dataRes['email'] !== $resident->email ? (string)$dataRes['email'] : '';
            if (($newEmail !== '' && !Email::isValid($newEmail))
                    || $this->userModel->identifierTaken($newPhone, $newEmail, (int)$resident->user_id)
                    || $this->residentModel->identifierTaken($newPhone, $newEmail, $id)) {
                flash('msg_flash', 'Lỗi: email không hợp lệ, hoặc SĐT/email đã thuộc tài khoản/hồ sơ khác.', 'error');
                $this->redirect('/residents/edit/' . $id);
            }
            try {
                // Hồ sơ đã đứng tên hóa đơn: không đổi được danh tính, kẻo lịch sử chuyển sang người khác.
                $refused = Database::transaction(function () use ($id, $resident, $changed, $dataRes) {
                    $this->residentModel->lockResident($id);
                    if (array_intersect($changed, $this->lockedFields($resident))) return true;
                    $this->residentModel->updateResident($dataRes);
                    return false;
                });
                if ($refused) {
                    flash('msg_flash', 'Lỗi: hồ sơ đã đứng tên hóa đơn nên không đổi được thông tin định danh. Người mới phải có hồ sơ mới. Chưa thay đổi gì.', 'error');
                    $this->redirect('/residents/edit/' . $id);
                }
            } catch (PDOException $e) {
                if (!Database::isDuplicate($e)) throw $e;
                flash('msg_flash', 'Lỗi: số giấy tờ tùy thân đã thuộc hồ sơ khác. Chưa thay đổi gì.', 'error');
                $this->redirect('/residents/edit/' . $id);
            }

            // Xử lý xe (logic cũ)
            if (!empty($_POST['new_license_plate'])) {
                $v_type = Input::oneOf($_POST['new_vehicle_type'] ?? null, ['motorbike', 'car']);
                $plate = Input::text($_POST['new_license_plate'], 20);
                $v_brand = trim(is_string($_POST['new_brand'] ?? null) ? $_POST['new_brand'] : '');
                if ($v_type === null || $plate === null || mb_strlen($v_brand, 'UTF-8') > 50) {
                    flash('msg_flash', 'Lỗi: thông tin xe không hợp lệ, chưa thêm xe.', 'error');
                    $this->redirect('/residents/edit/' . $id);
                }
                $v_plate = mb_strtoupper($plate, 'UTF-8');
                // Hầm đầu tiên của tòa còn chỗ; biển số trùng thì dừng ngay.
                $result = 'FULL';
                foreach ($this->model('Basement')->getBasementsByBuilding($building_id_post) as $base) {
                    $result = $this->model('Vehicle')->register([
                        'resident_id' => $id, 'building_id' => $building_id_post,
                        'basement_id' => (int)$base->id, 'vehicle_type' => $v_type,
                        'license_plate' => $v_plate, 'brand' => $v_brand
                    ]);
                    if ($result !== 'FULL') break;
                }
                if ($result !== 'OK') {
                    flash('msg_flash', 'Đã lưu hồ sơ nhưng chưa thêm xe: ' . self::VEHICLE_ERRORS[$result], 'error');
                }
            }
            flash('msg_flash', 'Cập nhật thành công!', 'success');
            header('location: ' . URLROOT . '/residents?building_id=' . $building_id_post); exit;
        }
        $this->view(Auth::isAdmin() ? 'residents/edit' : 'residents/edit_manager',
            ['resident' => $resident, 'locked' => $this->lockedFields($resident)]);
    }

    /**
     * Fields that may no longer change once bills name this profile: the identity, and the e-mail when the
     * account has none yet (activating the account would turn the profile's address into its login name).
     */
    private function lockedFields($resident) {
        if (!$this->model('Bill')->countByResident($resident->id)) return [];
        $account = $resident->user_id ? $this->userModel->getUserById($resident->user_id) : false;
        $fields = ResidentInput::IDENTITY_FIELDS;
        if (!$account || !$account->email) $fields[] = 'email';
        return $fields;
    }

    public function delete($resident_id) {        $resident_id = (int)Auth::requireResidentControl($resident_id)->id;

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            // Trả phòng và xóa hồ sơ cùng lúc. Hóa đơn cũ và tài khoản đăng nhập được giữ lại.
            // Hồ sơ đã đứng tên hóa đơn phát hành thì không xóa được: chủ sở hữu hóa đơn phải còn.
            $deleted = false;
            if (!$this->model('Bill')->countByResident($resident_id)) {
                try {
                    Database::transaction(function () use ($resident_id) {
                        $this->apartmentModel->removeResidentFromApartment($resident_id);
                        $this->residentModel->deleteResident($resident_id);
                    });
                    $deleted = true;
                } catch (PDOException $e) {
                    error_log('Resident not deleted, SQLSTATE ' . $e->getCode());
                }
            }
            if ($deleted) flash('msg_flash', 'Đã xóa cư dân.', 'success');
            else flash('msg_flash', 'Không thể xóa cư dân đã đứng tên hóa đơn: lịch sử thu phí phải được giữ lại. Có thể gỡ cư dân khỏi phòng.', 'error');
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

            $result = $this->model('Vehicle')->register([
                'resident_id' => $resident_id, 'building_id' => $building_id,
                'basement_id' => (int)$basement->id, 'vehicle_type' => $type,
                'license_plate' => mb_strtoupper($plate, 'UTF-8'), 'brand' => $brand
            ]);
            if ($result === 'OK') flash('msg_flash', 'Đăng ký xe thành công!', 'success');
            else flash('msg_flash', self::VEHICLE_ERRORS[$result], 'error');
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

}
?>