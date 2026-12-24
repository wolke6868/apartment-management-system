<?php
class Controller {
    protected function redirect($path) {
        header('location: ' . URLROOT . $path);
        exit;
    }

    /** Back to the page the request came from, only when it is a page of this application. */
    protected function redirectBackOr($path) {
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        header('location: ' . (strpos($referer, URLROOT . '/') === 0 ? $referer : URLROOT . $path));
        exit;
    }

    protected function requirePost() {
        if ($_SERVER['REQUEST_METHOD'] != 'POST') {
            http_response_code(405);
            header('Allow: POST');
            header('Content-Type: text/plain; charset=utf-8');
            exit('Method Not Allowed');
        }
    }

    /** Removes an image that no row uses any more. Only files of the private storage can be removed. */
    protected function removeMedia($kind, $name) {
        if (!MediaStorage::isManaged($name) || $this->model('Media')->isReferenced($kind, $name)) return;
        // The database change is already done: a storage problem here must not turn it into an error page.
        try {
            if (!MediaStorage::delete($kind, $name)) error_log("Media file not removed: $kind/$name");
        } catch (RuntimeException $e) {
            error_log("Media file not removed: $kind/$name (" . $e->getMessage() . ')');
        }
    }

    /**
     * Hands temporary passwords to the administrator who created them: rendered in this response only,
     * never stored in the session, a URL or a log, and not cacheable.
     */
    protected function showCredentials(array $accounts, $back, $note = '') {
        header('Cache-Control: no-store');
        header('Pragma: no-cache');
        header('Referrer-Policy: no-referrer');
        $this->view('users/issued_credentials', ['accounts' => $accounts, 'back' => $back, 'note' => $note]);
        exit;
    }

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