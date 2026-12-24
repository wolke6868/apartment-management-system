<?php
// vanvo/controllers/HomeControllers.php

class HomeControllers extends Controller {
    public function index() {
        // Trang công khai: không kiểm tra hay công bố trạng thái kết nối database
        $data = [
            'title' => 'Quản lý chung cư',
            'message' => 'Hệ thống quản lý chung cư'
        ];

        $this->view('home/index', $data);
    }
}
?>