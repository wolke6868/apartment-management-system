<?php
class BuildingsControllers extends Controller {
    public function __construct() {
        // Chỉ Admin mới được vào
        if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
            header('location: ' . URLROOT . '/users/login');
        }
        
        $this->buildingModel = $this->model('Building');
    }

    // 1. Trang danh sách
    public function index() {
        $buildings = $this->buildingModel->getBuildings();
        $data = [
            'title' => 'Quản lý Tòa nhà',
            'buildings' => $buildings
        ];
        $this->view('buildings/index', $data);
    }

    // 2. Trang thêm mới
    public function add() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate(); // Bảo mật

            $data = [
                'name' => trim($_POST['name']),
                'address' => trim($_POST['address']),
                'total_floors' => trim($_POST['total_floors']),
                'total_basements' => trim($_POST['total_basements']),
                'room_prefix' => trim($_POST['room_prefix']),
                'error' => ''
            ];

            if (empty($data['name']) || empty($data['total_floors'])) {
                $data['error'] = 'Vui lòng điền Tên tòa nhà và Số tầng';
            }

            if (empty($data['error'])) {
                if ($this->buildingModel->addBuilding($data)) {
                    // Thành công -> Quay về danh sách
                    header('location: ' . URLROOT . '/buildings');
                } else {
                    die('Lỗi hệ thống');
                }
            } else {
                $this->view('buildings/add', $data);
            }

        } else {
            // GET: Hiện form
            $data = [
                'name' => '',
                'address' => '',
                'total_floors' => '',
                'total_basements' => '1',
                'room_prefix' => '',
                'error' => ''
            ];
            $this->view('buildings/add', $data);
        }
    }
    // ... (Giữ nguyên các hàm cũ) ...

    public function edit($id) {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();

            // 1. XỬ LÝ UPLOAD ẢNH
            $imagePath = '';
            
            // Kiểm tra xem có file được upload không và không có lỗi
            if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
                $uploadDir = 'public/uploads/buildings/';
                
                // Tạo thư mục nếu chưa có
                if (!file_exists($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }

                // Tạo tên file ngẫu nhiên để tránh trùng: building_ID_time.jpg
                $fileName = 'building_' . $id . '_' . time() . '.' . pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $targetFile = $uploadDir . $fileName;

                // Di chuyển file
                if (move_uploaded_file($_FILES['image']['tmp_name'], $targetFile)) {
                    $imagePath = $fileName; // Lưu tên file vào DB
                }
            }

            // 2. CHUẨN BỊ DỮ LIỆU
            $data = [
                'id' => $id,
                'name' => trim($_POST['name']),
                'prefix' => trim($_POST['prefix']),
                'address' => trim($_POST['address']),
                'total_floors' => (int)$_POST['total_floors'],
                'total_basements' => (int)$_POST['total_basements'],
                'image' => $imagePath // Truyền ảnh mới (hoặc rỗng)
            ];

            if ($this->buildingModel->updateBuilding($data)) {
                flash('msg_flash', 'Cập nhật tòa nhà thành công!', 'success');
                header('location: ' . URLROOT . '/buildings');
                exit;
            } else {
                flash('msg_flash', 'Đã có lỗi xảy ra', 'error');
            }
        }

        // --- GET REQUEST ---
        $building = $this->buildingModel->getBuildingById($id);
        if (!$building) { header('location: ' . URLROOT . '/buildings'); exit; }

        $data = ['building' => $building];
        $this->view('buildings/edit', $data);
    }
    // 3. XÓA TÒA NHÀ
    public function delete($id) {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            // Thực hiện xóa
            if ($this->buildingModel->deleteBuilding($id)) {
                flash('msg_flash', 'Đã xóa tòa nhà thành công!', 'success');
            } else {
                flash('msg_flash', 'Không thể xóa tòa nhà này', 'error');
            }
            header('location: ' . URLROOT . '/buildings');
        } else {
            // Nếu ai đó cố truy cập bằng GET -> đẩy về trang chủ
            header('location: ' . URLROOT . '/buildings');
        }
    }
}
?>