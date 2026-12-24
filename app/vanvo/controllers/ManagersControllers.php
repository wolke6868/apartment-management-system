<?php
class ManagersControllers extends Controller {
    public function __construct() {
        Auth::requireRole(Auth::ADMIN);
        $this->managerModel = $this->model('Manager');
        $this->buildingModel = $this->model('Building');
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
                
                // Validate nhanh (Bạn có thể thêm validate kỹ hơn như bài trước)
                if(empty($fullname) || empty($phone) || empty($email)) {
                    flash('msg_flash', 'Vui lòng điền đầy đủ thông tin!', 'error');
                } elseif($this->managerModel->findUserByPhone($phone)) {
                     // Nếu SĐT đã tồn tại -> Gán luôn user đó
                     $existUser = $this->managerModel->findUserByPhone($phone);
                     if ($existUser->role === Auth::MANAGER) {
                         $this->managerModel->assignManagerToBuilding($existUser->id, $building_id);
                         flash('msg_flash', 'Tài khoản đã tồn tại. Đã tự động gán vào tòa nhà!');
                     } else {
                         flash('msg_flash', 'SĐT thuộc tài khoản không phải Manager, không thể gán.', 'error');
                     }
                } else {
                    // Tạo mới
                    $newId = $this->managerModel->createManager($fullname, $email, $phone, DEFAULT_MANAGER_PASSWORD);
                    if($newId) {
                        $this->managerModel->assignManagerToBuilding($newId, $building_id);
                        flash('msg_flash', 'Đã tạo và thêm Manager mới thành công!');
                    }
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

                    $existingUser = $this->managerModel->findUserByPhone($phone);
                    
                    if ($existingUser) {
                        if ($building_id && $existingUser->role === Auth::MANAGER) {
                            $this->managerModel->assignManagerToBuilding($existingUser->id, $building_id);
                        }
                        $count_exist++;
                    } else {
                        $newId = $this->managerModel->createManager($fullname, $email, $phone, DEFAULT_MANAGER_PASSWORD);
                        if ($newId && $building_id) {
                            $this->managerModel->assignManagerToBuilding($newId, $building_id);
                        }
                        if($newId) $count_success++;
                    }
                }
               
                
                fclose($handle);
                
                // === LOGIC THÔNG BÁO THÔNG MINH ===
                
                if ($count_error > 0) {
                    // TRƯỜNG HỢP 1: Có dòng bị lỗi SĐT -> Ưu tiên báo lỗi
                    flash('msg_flash', "Có $count_error dòng lỗi SĐT (đã bỏ qua).", 'warning');
                }
                elseif ($count_success == 0 && $count_exist > 0) {
                    // TRƯỜNG HỢP 2: File hợp lệ nhưng TOÀN BỘ đã tồn tại (Không thêm mới ai)
                    // Dùng type 'info' để hiện icon chữ (i) màu xanh dương
                    flash('msg_flash', 'Tất cả nhân sự trong file đều đã có trên hệ thống.', 'info');
                }
                elseif ($count_success > 0) {
                    // TRƯỜNG HỢP 3: Có thêm mới ít nhất 1 người -> Thành công
                    // Để trống nội dung '' có dấu cách để chỉ hiện tiêu đề Success
                    flash('msg_flash', ' ', 'success');
                }
                else {
                    // TRƯỜNG HỢP 4: File rỗng hoặc không có dữ liệu nào
                    flash('msg_flash', 'Không có dữ liệu nào được xử lý.', 'warning');
                }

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
            
            // Validate nhanh
            if(empty($data['fullname']) || empty($data['phone'])) {
                flash('msg_flash', 'Vui lòng nhập đủ thông tin', 'error');
            } elseif ($this->managerModel->findUserByPhone($data['phone'])) {
                flash('msg_flash', 'Số điện thoại này đã tồn tại!', 'error');
            } else {
                if($this->managerModel->createManager($data['fullname'], $data['email'], $data['phone'], DEFAULT_MANAGER_PASSWORD)) {
                    flash('msg_flash', 'Thêm Manager mới thành công!', 'success');
                    header('location: ' . URLROOT . '/managers');
                    exit;
                }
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
        $id = (int)$this->requireManagerTarget($id)->id;
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();
            
            $fullname = trim($_POST['fullname']);
            $phone = trim($_POST['phone']);
            $email = trim($_POST['email']);
            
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
            $this->managerModel->updateManager($id, $fullname, $email, $phone, $avatar);

            // 2. Cập nhật phân công (Lấy danh sách checkbox)
            $selected_buildings = isset($_POST['buildings']) ? $_POST['buildings'] : [];
            $this->managerModel->syncAssignments($id, $selected_buildings);

            flash('msg_flash', 'Cập nhật thông tin và phân công thành công!', 'success');
            header('location: ' . URLROOT . '/managers/edit/' . $id);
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