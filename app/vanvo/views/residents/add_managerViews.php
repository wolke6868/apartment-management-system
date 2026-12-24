<?php 
// 1. KIỂM TRA QUYỀN (Manager only)
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    // Fallback nếu include nhầm
    require_once APPROOT . '/views/inc/header.php';
    echo "Access Denied"; return;
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thêm Cư dân mới</title>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        /* --- CORE STYLES --- */
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Quicksand', sans-serif; }
        body { background-color: #f5f7fa; display: flex; height: 100vh; overflow: hidden; }

        /* --- SIDEBAR STYLE (Giữ nguyên chuẩn Manager) --- */
        .sidebar { width: 280px; background-color: #7994a0; display: flex; flex-direction: column; align-items: center; padding: 40px 20px; color: white; flex-shrink: 0; }
        .avatar-container { width: 100px; height: 100px; border-radius: 50%; background: white; overflow: hidden; margin-bottom: 30px; border: 3px solid rgba(255,255,255,0.3); }
        .avatar-container img { width: 100%; height: 100%; object-fit: cover; }
        .menu-group { width: 100%; display: flex; flex-direction: column; gap: 15px; }
        .menu-btn { background: white; color: #5d7580; border: none; padding: 10px 20px; border-radius: 25px; font-weight: 600; text-align: center; text-decoration: none; transition: transform 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.1); display: block; }
        .menu-btn:hover { transform: translateY(-2px); background: #f0f0f0; }
        .menu-btn.active { background: #d35400; color: white; }
        .logout-btn { margin-top: auto; background: white; color: #5d7580; }

        /* --- MAIN CONTENT CENTERED --- */
        .main-content { 
            flex: 1; 
            padding: 40px; 
            overflow-y: auto; 
            display: flex; 
            justify-content: center; 
            align-items: center; /* Căn giữa form */
        }

        /* --- FORM CARD STYLE (GIỐNG HÌNH) --- */
        .form-card {
            background: white;
            width: 100%;
            max-width: 900px; /* Độ rộng vừa phải */
            border-radius: 12px;
            padding: 40px 50px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            border-top: 5px solid #17a2b8; /* Viền trên màu Xanh Teal */
        }

        .form-header { text-align: center; margin-bottom: 35px; }
        .form-header h2 { 
            color: #17a2b8; /* Màu chữ tiêu đề Xanh Teal */
            font-weight: 700; 
            font-size: 1.8rem; 
            margin-bottom: 5px; 
        }
        .form-header p { color: #666; font-size: 0.95rem; }

        /* INPUT GROUPS */
        .form-row { display: flex; gap: 30px; margin-bottom: 20px; }
        .form-group { flex: 1; }
        
        .form-label { 
            display: block; 
            font-weight: 600; 
            color: #555; 
            margin-bottom: 8px; 
            font-size: 0.95rem; 
        }
        .form-label span { color: red; } /* Dấu sao đỏ */
        
        .form-control {
            width: 100%;
            height: 45px;
            padding: 10px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 1rem;
            outline: none;
            transition: all 0.2s;
            font-family: 'Quicksand', sans-serif;
            color: #333;
        }
        .form-control:focus { 
            border-color: #17a2b8; 
            box-shadow: 0 0 0 3px rgba(23, 162, 184, 0.1); 
        }

        /* ALERT BOX (Màu vàng nhạt) */
        .alert-box {
            background: #fff3cd;
            color: #856404;
            padding: 15px 20px;
            border-radius: 8px;
            border: 1px solid #ffeeba;
            margin-top: 15px;
            margin-bottom: 30px;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .alert-box b { color: #d35400; } /* Màu cam cho mật khẩu */

        /* BUTTONS */
        .btn-group { 
            display: flex; 
            justify-content: flex-end; 
            gap: 15px; 
            margin-top: 10px; 
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        
        .btn-cancel {
            background: #f8f9fa;
            border: 1px solid #ddd;
            color: #555;
            padding: 12px 25px;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: 0.2s;
            font-size: 1rem;
        }
        .btn-cancel:hover { background: #e2e6ea; color: #333; }
        
        /* Nút Save màu Xanh Teal giống hình */
        .btn-submit {
            background: #17a2b8; 
            border: none;
            color: white;
            padding: 12px 35px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
            font-size: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-submit:hover { background: #138496; box-shadow: 0 4px 10px rgba(23, 162, 184, 0.3); }

        /* Responsive cho Mobile */
        @media (max-width: 768px) {
            .form-row { flex-direction: column; gap: 15px; }
            .form-card { padding: 20px; }
        }

    </style>
</head>
<body>

    <?php 
        $active = 'residents'; // Highlight menu Cư dân
        require_once APPROOT . '/views/inc/sidebar_manager.php'; 
    ?>

    <div class="main-content">
        
        <div class="form-card">
            
            <div class="form-header">
                <h2><i class="fas fa-user-plus"></i> Thêm cư dân vào danh sách chờ</h2>
                <p>Tạo hồ sơ cư dân mới (Chưa gán phòng)</p>
            </div>

            <?php flash('msg_flash'); ?>

            <form action="<?php echo URLROOT; ?>/residents/add?building_id=<?php echo e(Auth::id($_GET['building_id'] ?? null) ?? ''); ?>" method="POST">
                <?php Csrf::field(); ?>
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Họ và tên <span>*</span></label>
                        <input type="text" name="fullname" class="form-control" placeholder="Nhập họ tên đầy đủ..." required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Số điện thoại <span>*</span></label>
                        <input type="text" name="phone" class="form-control" placeholder="Nhập số điện thoại (10 số)..." required pattern="[0-9]{10}" title="Vui lòng nhập đúng 10 chữ số">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">CCCD / CMND <span>*</span></label>
                        <input type="text" name="id_card" class="form-control" placeholder="Nhập số CCCD/CMND..." required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email (Login ID) <span style="font-weight: normal; color: #888; font-size: 0.85em;">(Tùy chọn)</span></label>
                        <input type="email" name="email" class="form-control" placeholder="example@email.com" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Ngày sinh</label>
                        <input type="date" name="dob" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Giới tính</label>
                        <select name="gender" class="form-control">
                            <option value="Nam">Nam</option>
                            <option value="Nữ">Nữ</option>
                            <option value="Khác">Khác</option>
                        </select>
                    </div>
                </div>

                <div class="alert-box">
                    <i class="fas fa-info-circle"></i>
                    <span>Lưu ý: tài khoản mới chưa đăng nhập được cho đến khi Admin cấp mật khẩu.</span>
                </div>

                <div class="btn-group">
                    <a href="<?php echo URLROOT; ?>/residents?building_id=<?php echo e(Auth::id($_GET['building_id'] ?? null) ?? ''); ?>" class="btn-cancel">
                        <i class="fas fa-times"></i> Hủy bỏ
                    </a>
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-check"></i> Lưu & Thêm vào DS
                    </button>
                </div>

            </form>
        </div>

    </div>

</body>
</html>