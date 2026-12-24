<?php
class AdminControllers extends Controller {
    public function __construct() {
        // Chặn nếu không phải Admin
        Auth::requireRole(Auth::ADMIN);
    }

    public function dashboard() {
        $data = ['title' => 'Admin Dashboard'];
        $this->view('admin/dashboard', $data);
    }
}
?>