<?php
// vanvo/controllers/HomeControllers.php

class HomeControllers extends Controller {
    public function index() {
        // 1. Thử kết nối Database
        // Nếu kết nối sai, nó sẽ báo lỗi ngay tại dòng này do cấu hình trong Database.php
        $db_check = new Database(); 

        // 2. Nếu dòng trên không lỗi, nghĩa là kết nối OK
        $data = [
            'title' => 'Kiểm tra hệ thống',
            'message' => '✅ KẾT NỐI DATABASE THÀNH CÔNG!'
        ];

        // 3. Gọi View để hiện thông báo
        $this->view('home/index', $data);
    }
}
?>