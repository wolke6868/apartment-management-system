<?php
class Controller {
    // 1. Load Model (Tự thêm đuôi Models)
    // VD: $this->model('User') -> tìm UserModels.php
    public function model($model) {
        $modelName = $model . 'Models';
        require_once APPROOT . '/models/' . $modelName . '.php';
        return new $modelName();
    }

    // 2. Load View (Tự thêm đuôi Views)
    // VD: $this->view('home/index') -> tìm home/indexViews.php
    public function view($view, $data = []) {
        // Tách chuỗi để xử lý tên file cuối cùng
        $viewParts = explode('/', $view);
        $fileName = end($viewParts); 
        $folderPath = dirname($view); 
        
        if($folderPath == '.') {
            $finalViewPath = $fileName . 'Views';
        } else {
            $finalViewPath = $folderPath . '/' . $fileName . 'Views';
        }

        if(file_exists(APPROOT . '/views/' . $finalViewPath . '.php')) {
            require_once APPROOT . '/views/' . $finalViewPath . '.php';
        } else {
            die("View không tồn tại: " . $finalViewPath);
        }
    }
}
?>