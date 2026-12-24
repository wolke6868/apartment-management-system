<?php
require_once APPROOT . '/services/BillingPeriod.php';

class DashboardControllers extends Controller {
    
    // 1. HÀM INDEX: CỔNG PHÂN LOẠI NGƯỜI DÙNG
    public function index() {
        // Đăng nhập + vai trò hợp lệ (đọc lại từ DB)
        $user = Auth::requireLogin();

        // Phân loại và chuyển hướng đến Dashboard tương ứng
        switch ($user->role) {
            case 'admin':
                $this->adminDashboard();
                break;

            case 'manager':
                $this->managerDashboard();
                break;

            case 'resident':
                $this->residentDashboard();
                break;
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
        $userId = (int)Auth::requireLogin()->id;

        // Tài khoản không có hồ sơ cư dân (mồ côi): không hiển thị dữ liệu cư dân nào
        if (!$this->model('Resident')->hasProfile($userId)) {
            $this->view('dashboard/resident_unlinked');
            return;
        }

        $portal = $this->model('Portal');
        $this->view('dashboard/resident_index', $portal->overview($userId, BillingPeriod::current()));
    }
}