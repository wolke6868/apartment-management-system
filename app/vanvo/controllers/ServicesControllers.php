<?php
class ServicesControllers extends Controller {
    private $serviceModel;
    private $buildingModel;

    public function __construct() {
        Auth::requireRole(Auth::ADMIN, Auth::MANAGER);
        $this->serviceModel = $this->model('Service'); // Tự động load ServiceModels
        $this->buildingModel = $this->model('Building');
    }

    // TRANG QUẢN LÝ DỊCH VỤ
    public function index() {
        if ((!isset($_GET['building_id']) || empty($_GET['building_id'])) && $_SESSION['role'] == 'manager') {
            $assigned = $this->buildingModel->getBuildingsAssignedToManager($_SESSION['user_id']);
            
            if (!empty($assigned)) {
                $first_id = $assigned[0]->id;
                // Chuyển hướng kèm theo ID tòa nhà
                header('location: ' . URLROOT . '/services?building_id=' . $first_id);
                exit;
            } else {
                flash('msg_flash', 'Bạn chưa được phân công quản lý tòa nhà nào.', 'error');
                header('location: ' . URLROOT . '/dashboard');
                exit;
            }
        }
        if (!isset($_GET['building_id'])) {
            flash('msg_flash', 'Lỗi: Không xác định được tòa nhà!', 'error');
            header('location: ' . URLROOT . '/apartments');
            exit;
        }
        $building = Auth::requireBuilding($_GET['building_id']);
        
        $services = $this->serviceModel->getServicesByBuilding($building->id);

        $data = [
            'services' => $services,
            'building' => $building
        ];

        if (isset($_SESSION['role']) && $_SESSION['role'] == 'manager') {
            $this->view('services/index_manager', $data);
        } else {
            $this->view('services/index', $data); // View cũ cho Admin
        }
    }

    // XỬ LÝ THÊM
    public function add() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $building = Auth::requireBuilding($_POST['building_id'] ?? null);
            $data = ['building_id' => (int)$building->id] + $this->serviceFields((int)$building->id);

            if ($this->serviceModel->addService($data)) {
                flash('msg_flash', 'Thêm dịch vụ thành công!', 'success');
            } else {
                flash('msg_flash', 'Lỗi hệ thống khi thêm dịch vụ.', 'error');
            }
            header('location: ' . URLROOT . '/services?building_id=' . $data['building_id']);
        }
    }

    // XỬ LÝ SỬA
    public function update() {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $service = Auth::requireService($_POST['id'] ?? null);
            $building_id = (int)$service->building_id;
            // The form's building_id must match the service: a service never moves between buildings.
            Auth::allow(Auth::id($_POST['building_id'] ?? null) === $building_id);
            $data = ['id' => (int)$service->id] + $this->serviceFields($building_id);

            if ($this->serviceModel->updateService($data)) {
                flash('msg_flash', 'Cập nhật thành công!', 'success');
            } else {
                flash('msg_flash', 'Lỗi khi cập nhật.', 'error');
            }
            header('location: ' . URLROOT . '/services?building_id=' . $building_id);
        }
    }

    /** Checked name, description, price and unit; goes back with a message when one is not acceptable. */
    private function serviceFields($building_id) {
        $price = $_POST['price'] ?? null;
        $description = $_POST['description'] ?? '';
        $fields = [
            'name' => Input::text($_POST['name'] ?? null, 100),
            'description' => is_string($description) ? trim($description) : null,
            'price' => Input::amount(is_string($price) ? str_replace(',', '', $price) : null, 9999999999), // Xử lý nếu nhập dấu phẩy
            'unit' => Input::text($_POST['unit'] ?? null, 20)
        ];
        if (in_array(null, $fields, true)) {
            flash('msg_flash', 'Lỗi: tên, giá hoặc đơn vị dịch vụ không hợp lệ.', 'error');
            $this->redirect('/services?building_id=' . $building_id);
        }
        return $fields;
    }

    // XỬ LÝ XÓA
    public function delete($id) {
        $service = Auth::requireService($id);
        $id = (int)$service->id;

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $building_id = (int)$service->building_id;
            if ($this->serviceModel->deleteService($id)) {
                flash('msg_flash', 'Đã xóa dịch vụ.', 'success');
            } else {
                flash('msg_flash', 'Lỗi khi xóa.', 'error');
            }
            header('location: ' . URLROOT . '/services?building_id=' . $building_id);
        }
    }
}