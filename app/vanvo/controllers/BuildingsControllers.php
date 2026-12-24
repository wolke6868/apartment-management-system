<?php
class BuildingsControllers extends Controller {
    public function __construct() {
        // Chỉ Admin mới được vào
        Auth::requireRole(Auth::ADMIN);
        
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
            } elseif (Input::int($data['total_floors'], 1, 200) === null
                    || ($data['total_basements'] !== '' && Input::int($data['total_basements'], 0, 20) === null)) {
                $data['error'] = 'Số tầng (1-200) và số tầng hầm (0-20) phải là số nguyên';
            } elseif (Input::text($data['address'], 255) === null) {
                $data['error'] = 'Vui lòng nhập địa chỉ (tối đa 255 ký tự)';
            }

            if (empty($data['error'])) {
                if ($this->buildingModel->addBuilding($data)) {
                    // Thành công -> Quay về danh sách
                    header('location: ' . URLROOT . '/buildings');
                } else {
                    flash('msg_flash', 'Lỗi: chưa thêm được tòa nhà. Vui lòng thử lại.', 'error');
                    header('location: ' . URLROOT . '/buildings');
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
        $id = (int)Auth::requireBuilding($id)->id;

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            Csrf::validate();

            // 1. XỬ LÝ UPLOAD ẢNH (kiểm tra và mã hóa lại trước khi đụng tới database)
            try {
                $newImage = UploadHelper::storeImage('image', 'buildings');
            } catch (UploadException $e) {
                flash('msg_flash', 'Lỗi: ' . $e->getMessage(), 'error');
                $this->redirect('/buildings/edit/' . $id);
            }

            // 2. CHUẨN BỊ DỮ LIỆU
            $data = [
                'id' => $id,
                'name' => trim($_POST['name']),
                'prefix' => trim($_POST['prefix']),
                'address' => trim($_POST['address']),
                'total_floors' => (int)$_POST['total_floors'],
                'total_basements' => (int)$_POST['total_basements'],
                'image' => (string)$newImage // Truyền ảnh mới (hoặc rỗng)
            ];

            $media = $this->model('Media');
            try {
                $oldImage = Database::transaction(function () use ($media, $id, $data) {
                    $old = $media->lockBuildingImage($id);
                    $this->buildingModel->updateBuilding($data);
                    return $old;
                });
            } catch (Throwable $e) {
                $this->removeMedia('buildings', $newImage);
                error_log('Building not updated, SQLSTATE ' . $e->getCode());
                flash('msg_flash', 'Lỗi: không cập nhật được tòa nhà. Chưa thay đổi gì.', 'error');
                $this->redirect('/buildings/edit/' . $id);
            }
            // Ảnh cũ chỉ được xóa sau khi ảnh mới đã lưu vào database
            if ($newImage !== null) $this->removeMedia('buildings', $oldImage);
            flash('msg_flash', 'Cập nhật tòa nhà thành công!', 'success');
            $this->redirect('/buildings');
        }

        // --- GET REQUEST ---
        $building = $this->buildingModel->getBuildingById($id);

        $data = ['building' => $building];
        $this->view('buildings/edit', $data);
    }
    // 3. XÓA TÒA NHÀ
    public function delete($id) {
        $building = Auth::requireBuilding($id);
        $id = (int)$building->id;

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            // Không xóa tòa nhà còn hóa đơn. Khóa ngoại RESTRICT chặn cả trường hợp hóa đơn vừa được tạo.
            $deleted = false;
            if (!$this->model('Bill')->countByBuilding($id)) {
                try {
                    $deleted = $this->buildingModel->deleteBuilding($id);
                } catch (PDOException $e) {
                    error_log('Building not deleted, SQLSTATE ' . $e->getCode());
                }
            }
            if ($deleted) {
                $this->removeMedia('buildings', $building->image);
                flash('msg_flash', 'Đã xóa tòa nhà thành công!', 'success');
            } else {
                flash('msg_flash', 'Không thể xóa tòa nhà: các căn hộ của tòa đã có hóa đơn, lịch sử thu phí phải được giữ lại.', 'error');
            }
            header('location: ' . URLROOT . '/buildings');
        } else {
            // Nếu ai đó cố truy cập bằng GET -> đẩy về trang chủ
            header('location: ' . URLROOT . '/buildings');
        }
    }
}
?>