<?php
// Kiểm tra nếu session chưa start thì start
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

function flash($name = '', $message = '', $class = 'success'){
    if(!empty($name)){
        // 1. KHI GÁN THÔNG BÁO (Ở Controller)
        if(!empty($message) && empty($_SESSION[$name])){
            if(!empty($_SESSION[$name])){
                unset($_SESSION[$name]);
            }
            if(!empty($_SESSION[$name. '_class'])){
                unset($_SESSION[$name. '_class']);
            }
            $_SESSION[$name] = $message;
            $_SESSION[$name. '_class'] = $class;
        } 
        // 2. KHI HIỂN THỊ THÔNG BÁO (Ở View)
        elseif(empty($message) && !empty($_SESSION[$name])){
            $class = !empty($_SESSION[$name. '_class']) ? $_SESSION[$name. '_class'] : 'success';
            $msgContent = $_SESSION[$name];

            // --- [LOGIC MỚI] TỰ ĐỘNG PHÁT HIỆN LỖI ---
            // Nếu nội dung có chữ "Lỗi", "thất bại", "Warning", tự động chuyển sang màu đỏ/vàng
            // kể cả khi Controller quên truyền tham số 'error'
            $lowerMsg = mb_strtolower($msgContent, 'UTF-8');
            if (strpos($lowerMsg, 'lỗi') !== false || strpos($lowerMsg, 'thất bại') !== false || strpos($lowerMsg, 'error') !== false) {
                $class = 'error';
            } elseif (strpos($lowerMsg, 'chú ý') !== false || strpos($lowerMsg, 'cảnh báo') !== false) {
                $class = 'warning';
            }
            // ------------------------------------------
            
            // Cấu hình giao diện dựa trên Class
            if($class == 'error' || $class == 'danger'){
                $icon = '<i class="fas fa-times-circle"></i>';
                $color = '#dc3545'; // Đỏ
                $title = 'Thất bại!';
            } elseif($class == 'warning'){
                $icon = '<i class="fas fa-exclamation-circle"></i>';
                $color = '#ffc107'; // Vàng
                $title = 'Cảnh báo!';
            } else {
                $icon = '<i class="fas fa-check-circle"></i>';
                $color = '#28a745'; // Xanh lá
                $title = 'Thành công!';
            }

            // In ra HTML Modal
            echo '
            <div class="custom-modal" id="msg-flash-modal" style="display:flex; position: fixed; z-index: 99999; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); align-items: center; justify-content: center;">
                <div class="modal-content" style="background: #fff; text-align: center; width: 450px; padding: 30px; border-radius: 12px; box-shadow: 0 10px 25px rgba(0,0,0,0.2); position: relative; animation: popIn 0.3s ease-out;">
                    
                    <div style="font-size: 4.5em; color: '.$color.'; margin-bottom: 15px;">
                        '.$icon.'
                    </div>
                    
                    <h2 style="color: '.$color.'; margin: 0 0 15px 0; font-size: 1.8em;">'.$title.'</h2>
                    
                    <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; color: #555; margin-bottom: 25px; font-size: 1.1em; border: 1px solid #eee;">
                        '.$msgContent.'
                    </div>
                    
                    <button onclick="document.getElementById(\'msg-flash-modal\').remove();" 
                            style="background: #CF4B00; color: white; border: none; padding: 12px 40px; border-radius: 25px; font-weight: bold; font-size: 1em; cursor: pointer; transition: 0.2s; box-shadow: 0 4px 10px rgba(207, 75, 0, 0.2);">
                        Đã hiểu
                    </button>
                </div>
            </div>
            <style>
                @keyframes popIn { from{transform: scale(0.8); opacity:0;} to{transform: scale(1); opacity:1;} }
            </style>
            ';

            // Xóa session
            unset($_SESSION[$name]);
            unset($_SESSION[$name. '_class']);
        }
    }
}
?>