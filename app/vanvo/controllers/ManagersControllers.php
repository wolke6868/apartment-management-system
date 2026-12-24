<?php
class ManagersControllers extends Controller {
    const DUPLICATE = 'Số điện thoại hoặc email đã thuộc một tài khoản. Chưa thay đổi gì.';

    public function __construct() {
        Auth::requireRole(Auth::ADMIN);
        $this->managerModel = $this->model('Manager');
        $this->buildingModel = $this->model('Building');
        $this->userModel = $this->model('User');
    }

    // 1. TRANG QUẢN LÝ NHÂN SỰ CHUNG (Global)
    // Truy cập: /managers
    public function index() {
        $data = [
            'managers' => $this->managerModel->getAllManagers()
        ];
        $this->view('managers/index', $data);
    }

    // 2. TRANG PHÂN CÔNG (Assign) TẠI TÒA NHÀ
    public function assign($building_id) {
        $building = Auth::requireBuilding($building_id);
        $building_id = (int)$building->id;

        // Xử lý GÁN (Assign) hoặc GỠ (Remove) ngay tại danh sách
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();

            // Logic Gán Manager có sẵn vào tòa nhà
            if (isset($_POST['assign_id'])) {
                $target = $this->requireManagerTarget($_POST['assign_id']);
                $this->managerModel->assignManagerToBuilding($target->id, $building_id);
                flash('msg_flash', 'Đã thêm quản lý vào tòa nhà thành công!');
            }
            
            // Logic Gỡ Manager khỏi tòa nhà
            if (isset($_POST['remove_id'])) {
                $this->managerModel->removeManagerFromBuilding($_POST['remove_id'], $building_id);
                flash('msg_flash', 'Đã hủy quyền quản lý thành công!'); // SweetAlert sẽ hiện cái này
            }
            
            // Logic Tạo mới & Gán luôn (Form bên trái)
            if (isset($_POST['create_new'])) {
                $fullname = trim($_POST['fullname']);
                $phone = trim($_POST['phone']);
                $email = trim($_POST['email']);
                $error = $this->newAccountError($fullname, $phone, $email);

                if ($error !== null) {
                    // Không tự động gán tài khoản sẵn có chỉ vì trùng SĐT/email
                    flash('msg_flash', $error, 'error');
                } else {
                    $account = $this->createManagerAccount($fullname, $email, $phone, $building_id);
                    if ($account) $this->showCredentials([$account], URLROOT . '/managers/assign/' . $building_id);
                    flash('msg_flash', self::DUPLICATE, 'error');
                }
            }
            
            // Refresh trang để cập nhật trạng thái nút bấm
            header('location: ' . URLROOT . '/managers/assign/' . $building_id);
            exit;
        }

        $data = [
            'building' => $building,
            // Lấy TOÀN BỘ Manager để hiển thị
            'managers' => $this->managerModel->getAllManagers(),
            'fullname' => '', 'phone' => '', 'email' => ''
        ];

        $this->view('managers/assign', $data);
    }

    // HÀM IMPORT CSV (CẬP NHẬT FIX LỖI MẤT SỐ 0)
    public function import($building_id = null) {
        if ($building_id !== null) {
            $building_id = (int)Auth::requireBuilding($building_id)->id;
        }
        if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['file_csv'])) {
            Csrf::validate();

            $file = $_FILES['file_csv']['tmp_name'];
            $handle = fopen($file, "r");
            
            if ($handle !== FALSE) {
                $row = 0;
                $count_success = 0;
                $count_exist = 0;
                $count_error = 0;
                $issued = [];
                
                while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                    $row++; if ($row == 1) continue; 
                    if(count($data) == 1) $data = explode(";", $data[0]);

                    $fullname = trim($data[0] ?? '');
                    
                    // 1. Lấy dữ liệu thô và ép về dạng String ngay lập tức
                    $raw_phone = isset($data[1]) ? (string)trim($data[1]) : '';
                    
                    $email = trim($data[2] ?? '');

                    // === LOGIC XỬ LÝ SỐ ĐIỆN THOẠI ===
                    // Chỉ giữ lại số
                    $phone = preg_replace('/[^0-9]/', '', $raw_phone);

                    // CASE 1: Excel bị mất số 0 -> Chuỗi chỉ còn 9 số (VD: 912345678)
                    if (strlen($phone) == 9) {
                        $phone = '0' . $phone; // Nối thêm số 0
                    }

                    // CASE 2: Kiểm tra lại lần cuối, nếu không đủ 10 số -> BỎ QUA
                    if (strlen($phone) != 10) {
                        $count_error++;
                        continue; 
                    }
                    // =================================

                    if (empty($fullname)) continue;

                    if ($this->managerModel->findUserByPhone($phone)) {
                        $count_exist++; // không tự động gán; dùng nút Thêm trong danh sách
                    } elseif ($this->newAccountError($fullname, $phone, $email) !== null) {
                        $count_error++;
                    } else {
                        $account = $this->createManagerAccount($fullname, $email, $phone, $building_id);
                        if ($account) { $issued[] = $account; $count_success++; } else { $count_error++; }
                    }
                }
               
                
                fclose($handle);
                
                $note = '';
                if ($count_error > 0) $note .= "Có $count_error dòng lỗi (SĐT/email không hợp lệ hoặc đã dùng), đã bỏ qua. ";
                if ($count_exist > 0) $note .= "$count_exist SĐT đã có tài khoản: không tạo và không tự gán. ";

                if ($issued) {
                    $this->showCredentials($issued, URLROOT . ($building_id ? '/managers/assign/' . $building_id : '/managers'), $note);
                }
                flash('msg_flash', $note ?: 'Không có dữ liệu nào được xử lý.', 'warning');

            } else {
                flash('msg_flash', 'Lỗi file CSV', 'error');
            }
        }
        
        if ($building_id) {
            header('location: ' . URLROOT . '/managers/assign/' . $building_id);
        } else {
            header('location: ' . URLROOT . '/managers');
        }
    }
    // ... (Giữ nguyên các hàm import, index, assign cũ) ...

    // 4. TRANG THÊM MỚI MANAGER (FORM RIÊNG)
    public function add() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();
            $data = [
                'fullname' => trim($_POST['fullname']),
                'phone' => trim($_POST['phone']),
                'email' => trim($_POST['email'])
            ];
            
            $error = $this->newAccountError($data['fullname'], $data['phone'], $data['email']);
            if ($error !== null) {
                flash('msg_flash', $error, 'error');
            } else {
                $account = $this->createManagerAccount($data['fullname'], $data['email'], $data['phone'], null);
                if ($account) $this->showCredentials([$account], URLROOT . '/managers');
                flash('msg_flash', self::DUPLICATE, 'error');
            }
        }
        $this->view('managers/add');
    }

    // 5. TRANG CHI TIẾT & SỬA & PHÂN CÔNG (QUAN TRỌNG)
    public function edit($id) {
        $manager = $this->requireManagerTarget($id);
        $id = (int)$manager->id;

        // Lấy tất cả tòa nhà
        $allBuildings = $this->managerModel->getAllBuildings();
        // Lấy các tòa nhà ông này đang quản lý
        $assignedIds = $this->managerModel->getBuildingIdsByManager($id);

        $data = [
            'manager' => $manager,
            'buildings' => $allBuildings,
            'assigned_ids' => $assignedIds
        ];

        $this->view('managers/edit', $data);
    }

    // 6. XỬ LÝ CẬP NHẬT (Update Info + Phân công)
    public function update($id) {
        $manager = $this->requireManagerTarget($id);
        $id = (int)$manager->id;
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();
            
            $fullname = trim($_POST['fullname']);
            $phone = trim($_POST['phone']);
            $email = trim($_POST['email']);

            $emailChanged = Email::normalize($email) !== $manager->email;
            if (($emailChanged && !Email::isValid(Email::normalize($email)))
                    || $this->userModel->identifierTaken($phone !== $manager->phone ? $phone : null, $emailChanged ? $email : '', $id)) {
                flash('msg_flash', 'Lỗi: email không hợp lệ, hoặc SĐT/email đã thuộc tài khoản khác.', 'error');
                $this->redirect('/managers/edit/' . $id);
            }
            
            // Xử lý Upload Avatar
            $avatar = null;
            if(isset($_FILES['avatar']) && $_FILES['avatar']['error'] == 0) {
                // Logic upload ảnh đơn giản (Lưu vào public/images/avatars)
                $target_dir = "images/avatars/"; // Đảm bảo thư mục này tồn tại
                if (!file_exists($target_dir)) mkdir($target_dir, 0777, true);
                
                $filename = time() . '_' . basename($_FILES["avatar"]["name"]);
                $target_file = $target_dir . $filename;
                
                if(move_uploaded_file($_FILES["avatar"]["tmp_name"], $target_file)) {
                    $avatar = $filename; // Lưu tên file mới
                }
            }

            // 1. Cập nhật thông tin cá nhân
            try {
                $this->managerModel->updateManager($id, $fullname, $email, $phone, $avatar);
            } catch (PDOException $e) {
                if (!Database::isDuplicate($e)) throw $e;
                flash('msg_flash', self::DUPLICATE, 'error');
                $this->redirect('/managers/edit/' . $id);
            }
            if ($emailChanged) $this->userModel->revokeSessions($id); // đổi tên đăng nhập -> đăng nhập lại

            // 2. Cập nhật phân công (Lấy danh sách checkbox)
            $selected_buildings = isset($_POST['buildings']) ? $_POST['buildings'] : [];
            $this->managerModel->syncAssignments($id, $selected_buildings);

            flash('msg_flash', 'Cập nhật thông tin và phân công thành công!', 'success');
            header('location: ' . URLROOT . '/managers/edit/' . $id);
        }
    }

    /** Admin gives a manager a new temporary password; the old one and all sessions stop working. */
    public function reset_password($id) {
        $manager = $this->requireManagerTarget($id);
        $this->requirePost();
        Csrf::validate();
        $back = '/managers/edit/' . (int)$manager->id;
        if (!$manager->email || $this->userModel->identifierTaken(null, $manager->email, $manager->id)) {
            flash('msg_flash', 'Lỗi: tài khoản cần một email đăng nhập riêng trước khi cấp mật khẩu.', 'error');
            $this->redirect($back);
        }
        $password = $this->userModel->issueTemporaryPassword($manager->id);
        $this->showCredentials([['fullname' => $manager->fullname, 'email' => $manager->email, 'password' => $password]], URLROOT . $back);
    }

    private function newAccountError($fullname, $phone, $email) {
        if ($fullname === '' || $phone === '' || $email === '') return 'Vui lòng điền đầy đủ thông tin!';
        if (!Email::isValid($email)) return 'Email không hợp lệ.';
        if ($this->userModel->identifierTaken($phone, $email)) {
            return 'Số điện thoại hoặc email đã thuộc một tài khoản. Nếu là Manager có sẵn, hãy gán từ danh sách.';
        }
        return null;
    }

    /** Null if another request took the phone or e-mail in the meantime (nothing is left behind). */
    private function createManagerAccount($fullname, $email, $phone, $building_id) {
        try {
            return Database::transaction(function () use ($fullname, $email, $phone, $building_id) {
                $account = $this->userModel->createAccount($fullname, $email, $phone, Auth::MANAGER, true);
                if ($building_id) $this->managerModel->assignManagerToBuilding($account['id'], $building_id);
                return $account;
            });
        } catch (PDOException $e) {
            if (!Database::isDuplicate($e)) throw $e;
            return null;
        }
    }
    
    // 7. XÓA MANAGER (Global)
    public function delete($id) {
        $id = (int)$this->requireManagerTarget($id)->id;
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $this->managerModel->deleteManager($id);
            flash('msg_flash', 'Đã xóa Manager khỏi hệ thống!', 'success');
            header('location: ' . URLROOT . '/managers');
        }
    }

    // Managing staff only applies to accounts with role = manager (never admin or resident).
    private function requireManagerTarget($id) {
        $id = Auth::id($id);
        $manager = $id === null ? null : $this->managerModel->getManagerById($id);
        if (!$manager) Auth::deny(404);
        return $manager;
    }
}
?>