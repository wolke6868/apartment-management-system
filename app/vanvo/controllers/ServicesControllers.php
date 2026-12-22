<?php
class ServicesControllers extends Controller {
    private $serviceModel;
    private $buildingModel;

    public function __construct() {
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
        $building_id = $_GET['building_id'];
        
        $services = $this->serviceModel->getServicesByBuilding($building_id);
        $building = $this->buildingModel->getBuildingById($building_id);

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
            $data = [
                'building_id' => $_POST['building_id'],
                'name' => trim($_POST['name']),
                'description' => trim($_POST['description']),
                'price' => str_replace(',', '', $_POST['price']), // Xử lý nếu nhập dấu phẩy
                'unit' => $_POST['unit']
            ];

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
            $building_id = $_POST['building_id'];
            $data = [
                'id' => $_POST['id'],
                'name' => trim($_POST['name']),
                'description' => trim($_POST['description']),
                'price' => str_replace(',', '', $_POST['price']),
                'unit' => $_POST['unit']
            ];

            if ($this->serviceModel->updateService($data)) {
                flash('msg_flash', 'Cập nhật thành công!', 'success');
            } else {
                flash('msg_flash', 'Lỗi khi cập nhật.', 'error');
            }
            header('location: ' . URLROOT . '/services?building_id=' . $building_id);
        }
    }

    // XỬ LÝ XÓA
    public function delete($id) {
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $building_id = $_POST['return_building'];
            if ($this->serviceModel->deleteService($id)) {
                flash('msg_flash', 'Đã xóa dịch vụ.', 'success');
            } else {
                flash('msg_flash', 'Lỗi khi xóa.', 'error');
            }
            header('location: ' . URLROOT . '/services?building_id=' . $building_id);
        }
    }
}