<?php 
// 1. CHECK QUYỀN
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    require_once APPROOT . '/views/inc/header.php';
    echo "Access Denied"; return;
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Chỉnh sửa Căn hộ</title>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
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

        /* --- MAIN CONTENT CENTERED --- */
        .main-content { flex: 1; padding: 30px; overflow-y: auto; display: flex; justify-content: center; align-items: center; }
        
        /* FORM CARD STYLE */
        .form-card {
            background: white; width: 100%; max-width: 800px; border-radius: 12px;
            padding: 40px 50px; box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            border-top: 5px solid #28a745; /* Màu xanh lá cho Edit Phòng */
        }

        .form-header { text-align: center; margin-bottom: 35px; }
        .form-header h2 { color: #28a745; font-weight: 700; font-size: 1.8rem; margin-bottom: 5px; }
        .form-header p { color: #666; font-size: 0.95rem; }

        /* INPUT GROUPS */
        .form-row { display: flex; gap: 30px; margin-bottom: 20px; }
        .form-group { flex: 1; }
        .form-label { display: block; font-weight: 600; color: #555; margin-bottom: 8px; font-size: 0.95rem; }
        
        .form-control {
            width: 100%; padding: 12px 15px; border: 1px solid #ddd; border-radius: 8px;
            font-size: 1rem; outline: none; transition: all 0.2s; font-family: 'Quicksand', sans-serif;
        }
        .form-control:focus { border-color: #28a745; box-shadow: 0 0 0 3px rgba(40, 167, 69, 0.1); }

        /* BUTTONS */
        .btn-group { display: flex; justify-content: flex-end; gap: 15px; margin-top: 10px; padding-top: 20px; border-top: 1px solid #eee; }
        
        .btn-cancel {
            background: #f8f9fa; border: 1px solid #ddd; color: #555;
            padding: 12px 25px; border-radius: 8px; font-weight: 600; text-decoration: none; cursor: pointer; transition: 0.2s;
        }
        .btn-cancel:hover { background: #e2e6ea; }
        
        .btn-submit {
            background: #28a745; border: none; color: white;
            padding: 12px 35px; border-radius: 8px; font-weight: 600; cursor: pointer; transition: background 0.2s;
            display: flex; align-items: center; gap: 8px;
        }
        .btn-submit:hover { background: #218838; transform: translateY(-2px); }

    </style>
</head>
<body>

    <?php 
        $active = 'apartments'; 
        require_once APPROOT . '/views/inc/sidebar_manager.php'; 
    ?>

    <div class="main-content">
        
        <div class="form-card">
            
            <div class="form-header">
                <h2><i class="fas fa-edit"></i> Chỉnh sửa Căn hộ</h2>
                <p>Cập nhật thông tin chi tiết cho: <b><?php echo e($data['apartment']->full_room_name); ?></b></p>
            </div>

            <form action="<?php echo URLROOT; ?>/apartments/edit/<?php echo e($data['apartment']->id); ?>" method="post">
                <?php Csrf::field(); ?>
                
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Loại phòng</label>
                        <select name="room_type" class="form-control">
                            <option value="Studio" <?php echo $data['apartment']->room_type == 'Studio' ? 'selected' : ''; ?>>Studio</option>
                            <option value="1PN" <?php echo $data['apartment']->room_type == '1PN' ? 'selected' : ''; ?>>1 Phòng ngủ</option>
                            <option value="2PN" <?php echo $data['apartment']->room_type == '2PN' ? 'selected' : ''; ?>>2 Phòng ngủ</option>
                            <option value="Duplex" <?php echo $data['apartment']->room_type == 'Duplex' ? 'selected' : ''; ?>>Duplex</option>
                            <option value="Penthouse" <?php echo $data['apartment']->room_type == 'Penthouse' ? 'selected' : ''; ?>>Penthouse</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Diện tích (m²)</label>
                        <input type="number" name="area" value="<?php echo e($data['apartment']->area); ?>" class="form-control" step="0.01">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" style="color: #28a745;">Giá thuê (VNĐ)</label>
                        <input type="number" name="rent_price" value="<?php echo e($data['apartment']->rent_price); ?>" class="form-control" style="font-weight: bold; color: #28a745;">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Trạng thái hiện tại</label>
                        
                        <?php 
                            // Logic kiểm tra cư dân
                            $hasResident = !empty($data['apartment']->resident_id); 
                        ?>

                        <select name="status" class="form-control" style="font-weight: bold;">
                            
                            <?php if(!$hasResident): ?>
                                <option value="available" style="color: green;" <?php echo $data['apartment']->status == 'available' ? 'selected' : ''; ?>>
                                    🟢 Còn trống (Available)
                                </option>
                                <option value="maintenance" style="color: orange;" <?php echo $data['apartment']->status == 'maintenance' ? 'selected' : ''; ?>>
                                    🟡 Bảo trì (Maintenance)
                                </option>
                            <?php endif; ?>

                            <?php if($hasResident): ?>
                                <option value="rented" style="color: blue;" <?php echo $data['apartment']->status == 'rented' ? 'selected' : ''; ?>>
                                    🔵 Tốt / Đã thuê (Normal)
                                </option>
                                <option value="debt" style="color: red;" <?php echo $data['apartment']->status == 'debt' ? 'selected' : ''; ?>>
                                    🔴 Nợ phí (Debt)
                                </option>
                                <option value="maintenance" style="color: orange;" <?php echo $data['apartment']->status == 'maintenance' ? 'selected' : ''; ?>>
                                    🟡 Bảo trì (Maintenance)
                                </option>
                            <?php endif; ?>

                        </select>

                        <div style="margin-top: 8px; font-size: 0.85rem; color: #666; font-style: italic;">
                            <?php if(!$hasResident): ?>
                                <i class="fas fa-info-circle"></i> Chưa có cư dân. Chỉ có thể chọn Trống hoặc Bảo trì.
                            <?php else: ?>
                                <i class="fas fa-user-check"></i> Đang có cư dân ở.
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="btn-group">
                    <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['apartment']->building_id); ?>" class="btn-cancel">
                        <i class="fas fa-times"></i> Hủy bỏ
                    </a>
                    <button type="submit" class="btn-submit">
                        <i class="fas fa-save"></i> Cập nhật thông tin
                    </button>
                </div>

            </form>
        </div>

    </div>

</body>
</html>