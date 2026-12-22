<?php
class AdminControllers extends Controller {
    public function __construct() {
        // Chặn nếu không phải Admin
        if (!isset($_SESSION['role']) || $_SESSION['role'] != 'admin') {
            header('location: ' . URLROOT . '/users/login');
        }
    }

    public function dashboard() {
        $data = ['title' => 'Admin Dashboard'];
        $this->view('admin/dashboard', $data);
    }
}
?>