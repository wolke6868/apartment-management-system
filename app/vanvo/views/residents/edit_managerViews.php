<?php 
// 1. KIỂM TRA QUYỀN
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    require_once APPROOT . '/views/inc/header.php';
    echo "Access Denied"; return;
}
$bid = Auth::id($_GET['building_id'] ?? null) ?? '';
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sửa thông tin Cư dân</title>
    <link href="<?php echo URLROOT; ?>/public/vendor/quicksand/quicksand.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo URLROOT; ?>/public/vendor/fontawesome/css/all.min.css">
    
    <style>
        /* --- CORE STYLES --- */
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Quicksand', sans-serif; }
        body { background-color: #f5f7fa; display: flex; height: 100vh; overflow: hidden; }

        /* --- SIDEBAR STYLE --- */
        .sidebar { width: 280px; background-color: #7994a0; display: flex; flex-direction: column; align-items: center; padding: 40px 20px; color: white; flex-shrink: 0; }
        .avatar-container { width: 100px; height: 100px; border-radius: 50%; background: white; overflow: hidden; margin-bottom: 30px; border: 3px solid rgba(255,255,255,0.3); }
        .avatar-container img { width: 100%; height: 100%; object-fit: cover; }
        .menu-group { width: 100%; display: flex; flex-direction: column; gap: 15px; }
        .menu-btn { background: white; color: #5d7580; border: none; padding: 10px 20px; border-radius: 25px; font-weight: 600; text-align: center; text-decoration: none; transition: transform 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.1); display: block; }
        .menu-btn:hover { transform: translateY(-2px); background: #f0f0f0; }
        .menu-btn.active { background: #d35400; color: white; }
        .logout-btn { margin-top: auto; background: white; color: #5d7580; }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 30px; overflow-y: auto; display: flex; justify-content: center; align-items: center; }
        
        /* FORM CARD STYLE (STYLE UPDATE) */
        .form-card {
            background: white;
            width: 100%;
            max-width: 850px;
            border-radius: 12px;
            padding: 40px 50px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            border-top: 5px solid #f39c12; /* Màu Cam cho hành động Edit */
        }

        .form-header { text-align: center; margin-bottom: 35px; }
        .form-header h2 { 
            color: #d35400; /* Cam đậm */
            font-weight: 700; 
            font-size: 1.8rem; 
            margin-bottom: 5px; 
        }
        .form-header p { color: #666; font-size: 0.95rem; }

        /* INPUT GROUPS */
        .form-row { display: flex; gap: 30px; margin-bottom: 20px; }
        .form-group { flex: 1; }
        
        .form-label { 
            display: block; font-weight: 600; color: #555; margin-bottom: 8px; font-size: 0.95rem; 
        }
        .form-label span { color: red; }
        
        .form-control {
            width: 100%; height: 45px; padding: 10px 15px;
            border: 1px solid #ddd; border-radius: 8px; font-size: 1rem;
            outline: none; transition: all 0.2s; font-family: 'Quicksand', sans-serif; color: #333;
        }
        .form-control:focus { border-color: #f39c12; box-shadow: 0 0 0 3px rgba(243, 156, 18, 0.2); }

        /* VEHICLE SECTION */
        .vehicle-section {
            margin-top: 30px;
            background: #fff8e1; /* Nền vàng nhạt */
            padding: 25px;
            border-radius: 12px;
            border: 1px dashed #f39c12;
        }
        .vehicle-header {
            margin-top: 0; color: #d35400; display: flex; align-items: center; 
            border-bottom: 1px solid #ffe0b2; padding-bottom: 10px; margin-bottom: 20px; font-size: 1.1rem;
        }

        /* BUTTONS */
        .btn-group { 
            display: flex; justify-content: space-between; align-items: center;
            margin-top: 25px; padding-top: 20px; border-top: 1px solid #eee;
        }
        
        .btn-cancel {
            background: #f8f9fa; border: 1px solid #ddd; color: #555;
            padding: 12px 25px; border-radius: 8px; font-weight: 600;
            text-decoration: none; cursor: pointer; transition: 0.2s; font-size: 1rem;
        }
        .btn-cancel:hover { background: #e2e6ea; color: #333; }
        
        .btn-save {
            background: #d35400; /* Cam đậm */
            border: none; color: white;
            padding: 12px 35px; border-radius: 8px; font-weight: 600;
            cursor: pointer; transition: background 0.2s; font-size: 1rem;
            display: flex; align-items: center; gap: 8px;
        }
        .btn-save:hover { background: #e67e22; box-shadow: 0 4px 10px rgba(230, 126, 34, 0.3); }

        .btn-delete {
            background: white; border: 1px solid #e74c3c; color: #e74c3c;
            padding: 12px 20px; border-radius: 8px; font-weight: 600; cursor: pointer;
            transition: 0.2s; display: flex; align-items: center; gap: 5px;
        }
        .btn-delete:hover { background: #e74c3c; color: white; }

        @media (max-width: 768px) {
            .form-row { flex-direction: column; gap: 15px; }
            .form-card { padding: 20px; }
            .btn-group { flex-direction: column-reverse; gap: 15px; }
            .btn-group > div { width: 100%; display: flex; justify-content: space-between; }
        }
    </style>
</head>
<body>

    <?php 
        $active = 'residents'; 
        require_once APPROOT . '/views/inc/sidebar_manager.php'; 
    ?>

    <div class="main-content">
        
        <div class="form-card">
            
            <div class="form-header">
                <h2><i class="fas fa-user-edit"></i> Chỉnh sửa thông tin Cư dân</h2>
                <p>Cập nhật thông tin cá nhân và phương tiện đi lại</p>
            </div>

            <?php flash('msg_flash'); ?>

<?php if ($data['locked']): ?>
<p style="background:#fff3cd; color:#856404; padding:10px 14px; border-radius:8px; margin-bottom:20px;">Hồ sơ đã đứng tên hóa đơn: không đổi được thông tin định danh. Người mới phải có hồ sơ mới.</p>
<?php endif; ?>
            <form action="<?php echo URLROOT; ?>/residents/edit/<?php echo e($data['resident']->id); ?>" method="post">
                <?php Csrf::field(); ?>
                <input type="hidden" name="building_id" value="<?php echo e($bid); ?>">
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Họ và tên <span>*</span></label>
                        <input type="text" name="fullname" <?php echo in_array('fullname', $data['locked'], true) ? 'readonly' : ''; ?> value="<?php echo e($data['resident']->fullname); ?>" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Số điện thoại (Login ID) <span>*</span></label>
                        <input type="text" name="phone" value="<?php echo e($data['resident']->phone); ?>" class="form-control" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Số giấy tờ tùy thân <span>*</span></label>
                        <input type="text" name="id_card" <?php echo in_array('id_card', $data['locked'], true) ? 'readonly' : ''; ?> value="<?php echo e($data['resident']->id_card); ?>" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email liên hệ <span>*</span></label>
                        <input type="email" name="email" <?php echo in_array('email', $data['locked'], true) ? 'readonly' : ''; ?> value="<?php echo e($data['resident']->email); ?>" class="form-control" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Ngày sinh</label>
                        <input type="date" name="dob" <?php echo in_array('dob', $data['locked'], true) ? 'readonly' : ''; ?> value="<?php echo e($data['resident']->dob); ?>" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Giới tính</label>
                        <select name="gender" <?php echo in_array('gender', $data['locked'], true) ? 'disabled' : ''; ?> class="form-control">
                            <?php if(!in_array($data['resident']->gender, ['Nam', 'Nữ'], true)): ?><option value="" selected>(chưa xác định)</option><?php endif; ?>
                            <option value="Nam" <?php echo $data['resident']->gender == 'Nam' ? 'selected' : ''; ?>>Nam</option>
                            <option value="Nữ" <?php echo $data['resident']->gender == 'Nữ' ? 'selected' : ''; ?>>Nữ</option>
                        </select>
                    </div>
                </div>

                <div class="vehicle-section" id="vehicle-section">
                    <h4 class="vehicle-header">
                        <i class="fas fa-motorcycle" style="margin-right: 10px;"></i> Đăng ký phương tiện (Tự động xếp chỗ)
                    </h4>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Loại xe</label>
                            <select name="new_vehicle_type" class="form-control">
                                <option value="motorbike">Xe máy</option>
                                <option value="car">Ô tô</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Biển số xe (Nhập để đăng ký thêm)</label>
                            <input type="text" name="new_license_plate" placeholder="VD: 59-X1 123.45" class="form-control">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Thương hiệu (Tùy chọn)</label>
                            <input type="text" name="new_brand" placeholder="VD: Honda Vision..." class="form-control">
                        </div>
                        <div class="form-group" style="display: flex; align-items: end;">
                            <div style="background: white; padding: 10px; border-radius: 6px; width: 100%; color: #666; font-size: 0.85em; border: 1px solid #ffe0b2;">
                                <i class="fas fa-info-circle" style="color: #f39c12;"></i> Hệ thống sẽ tự động tìm hầm còn trống. <br>
                                Nếu hết chỗ, xe sẽ không được thêm.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="btn-group">
                    <button type="button" class="btn-delete" onclick="confirmDelete()">
                        <i class="fas fa-trash-alt"></i> Xóa cư dân
                    </button>

                    <div style="display: flex; gap: 15px;">
                        <a href="<?php echo e($bid ? URLROOT . '/residents?building_id=' . $bid : URLROOT . '/apartments'); ?>" class="btn-cancel">
                            <i class="fas fa-times"></i> Hủy bỏ
                        </a>
                        <button type="submit" class="btn-save">
                            <i class="fas fa-save"></i> Lưu & Cập nhật
                        </button>
                    </div>
                </div>

            </form>
            
            <form id="deleteForm" action="<?php echo URLROOT; ?>/residents/delete/<?php echo e($data['resident']->id); ?>" method="post">
                <?php Csrf::field(); ?>
                <input type="hidden" name="return_building" value="<?php echo e($bid); ?>">
            </form>


        </div>
    </div>

    <script>
        function confirmDelete() {
            if(confirm("CẢNH BÁO: Bạn có chắc chắn muốn xóa hồ sơ cư dân này khỏi hệ thống?\n\nHành động này không thể hoàn tác!")) {
                document.getElementById('deleteForm').submit();
            }
        }
    </script>

</body>
</html>