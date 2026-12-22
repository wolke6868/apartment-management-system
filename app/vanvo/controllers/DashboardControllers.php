<?php
class DashboardControllers extends Controller {
    
    // 1. HÀM INDEX: CỔNG PHÂN LOẠI NGƯỜI DÙNG
    public function index() {
        // Kiểm tra xem đã đăng nhập chưa
        if (!isset($_SESSION['user_id'])) {
            header('location: ' . URLROOT . '/users/login');
            exit;
        }

        // Lấy vai trò người dùng (chuẩn hóa về chữ thường)
        $role = strtolower($_SESSION['role'] ?? '');

        // Phân loại và chuyển hướng đến Dashboard tương ứng
        switch ($role) {
            case 'super_admin':
            case 'admin':
                $this->adminDashboard();
                break;

            case 'manager':
                $this->managerDashboard();
                break;

            case 'resident':
                $this->residentDashboard();
                break;

            default:
                // Nếu vai trò không hợp lệ -> Đăng xuất
                session_destroy();
                header('location: ' . URLROOT . '/users/login');
                exit;
        }
    }

    // 2. DASHBOARD CHO ADMIN
    private function adminDashboard() {
        // Load Model
        $aptModel = $this->model('Apartment');
        
        // Lấy dữ liệu thống kê
        $data = [
            'stats' => [
                'total_buildings' => $aptModel->countBuildings(), 
                'total_rooms'     => $aptModel->countByStatus('all'),
                'total_users'     => $aptModel->countUsers() 
            ],
            'chartData' => $aptModel->getRoomsCountByBuilding()
        ];

        // Gọi View Admin
        $this->view('admin/dashboardViews', $data);
    }

    // 3. DASHBOARD CHO MANAGER
    private function managerDashboard() {
        // Load Model
        $buildingModel = $this->model('Building');
        $userModel = $this->model('User');

        $user_id = $_SESSION['user_id'];

        // Lấy thông tin Manager
        $currentUser = $userModel->getUserById($user_id); 

        // Lấy danh sách tòa nhà được phân công
        $assigned_buildings = $buildingModel->getBuildingsAssignedToManager($user_id);

        $data = [
            'user' => $currentUser,
            'buildings' => $assigned_buildings
        ];

        // Gọi View Manager
        $this->view('dashboard/manager_index', $data);
    }

    // 4. DASHBOARD CHO CƯ DÂN (RESIDENT)
    private function residentDashboard() {
        // Lấy ID cư dân
        $userId = $_SESSION['user_id'];

        // --- KHỞI TẠO MODEL (Mở comment khi bạn đã có Model thực tế) ---
        // $residentModel = $this->model('Resident');
        // $billModel = $this->model('Bill');
        // $serviceModel = $this->model('Service');

        // --- [PHẦN 1] DỮ LIỆU GIẢ LẬP HÓA ĐƠN ---
        // (Sau này thay bằng: $billData = $billModel->getCurrentBill($userId);)
        $billData = [
            'rent' => 1000000,       // Tiền thuê phòng
            'water' => 151636,       // Tiền nước
            'service' => 0,          // Dịch vụ đã đăng ký
            'parking' => 0,          // Phí gửi xe
            'management' => 180000,  // Phí quản lý
            'total' => 1331636,      // Tổng cộng
            'status' => 0            // 0: Chưa thanh toán
        ];

        // --- [PHẦN 2] DỮ LIỆU GIẢ LẬP DỊCH VỤ ---
        // (Sau này thay bằng: $servicesData = $serviceModel->getAllServices();)
        $servicesData = [
            [
                'id' => 1,
                'name' => 'Gym',
                'description' => 'Phòng tập Full dụng cụ tầng 2',
                'price' => 200000,
                'unit' => 'Tháng'
            ],
            [
                'id' => 2,
                'name' => 'Phòng cộng đồng',
                'description' => 'Thuê tổ chức tiệc (4h)',
                'price' => 150000,
                'unit' => 'Lần'
            ],
            [
                'id' => 3,
                'name' => 'Vệ sinh phòng',
                'description' => 'Dọn dẹp cơ bản, hút bụi',
                'price' => 50000,
                'unit' => 'Lần'
            ],
            [
                'id' => 4,
                'name' => 'Giặt ủi',
                'description' => 'Giặt sấy 5kg',
                'price' => 30000,
                'unit' => 'Kg'
            ]
        ];

        // Đóng gói dữ liệu
        $data = [
            'bill' => $billData,
            'services' => $servicesData
        ];

        // Gọi View Cư dân
        $this->view('dashboard/resident_index', $data);
    }
}