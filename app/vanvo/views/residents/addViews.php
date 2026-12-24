<?php require_once APPROOT . '/views/inc/header.php'; ?>

<style>
    /* CSS CHUẨN FORM */
    .form-card {
        background: white; padding: 40px; border-radius: 12px;
        box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        border-top: 5px solid #17a2b8; /* Màu xanh dương (Info) */
    }

    .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #444; font-size: 0.95em; }
    
    .form-control {
        width: 100%; height: 48px; padding: 10px 15px;
        border: 1px solid #ddd; border-radius: 8px;
        font-size: 1em; color: #333; box-sizing: border-box;
        background-color: #fcfcfc; transition: all 0.3s ease;
    }
    .form-control:focus {
        border-color: #17a2b8; background-color: #fff;
        box-shadow: 0 0 0 3px rgba(23, 162, 184, 0.1); outline: none;
    }

    .row-input { display: flex; gap: 25px; margin-bottom: 20px; }
    .col-input { flex: 1; }

    .btn-group {
        margin-top: 30px; display: flex; justify-content: flex-end; gap: 15px;
        border-top: 1px solid #eee; padding-top: 20px;
    }

    .btn-save {
        padding: 12px 35px; background: #17a2b8; color: white; border: none;
        border-radius: 8px; font-weight: bold; font-size: 1em; cursor: pointer;
        transition: 0.2s; display: inline-flex; align-items: center; text-decoration: none;
    }
    .btn-save:hover { background: #138496; transform: translateY(-2px); }

    .btn-cancel {
        padding: 12px 25px; background: #f1f3f5; color: #666; border: 1px solid #ddd;
        border-radius: 8px; font-weight: 600; font-size: 1em; cursor: pointer;
        transition: 0.2s; text-decoration: none; display: inline-flex; align-items: center;
    }
    .btn-cancel:hover { background: #e9ecef; color: #333; }
    .btn i { margin-right: 8px; }
    
    @media (max-width: 768px) { .row-input { flex-direction: column; gap: 15px; } }
</style>

<div class="wrapper main-page" style="max-width: 800px;">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e(Auth::id($_GET['building_id'] ?? null) ?? ''); ?>" 
           style="color: #666; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center;">
            <i class="fas fa-arrow-left" style="margin-right: 5px;"></i> Quay lại danh sách
        </a>
    </div>

    <div class="form-card">
        
        <div style="margin-bottom: 30px; text-align: center;">
            <h2 style="color: #17a2b8; margin: 0;"><i class="fas fa-user-plus"></i> Thêm cư dân vào danh sách chờ</h2>
            <p style="color: #777; margin-top: 5px;">Tạo hồ sơ cư dân mới (Chưa gán phòng)</p>
        </div>

        <form action="<?php echo URLROOT; ?>/residents/add?building_id=<?php echo e(Auth::id($_GET['building_id'] ?? null) ?? ''); ?>" method="post">
            <?php Csrf::field(); ?>
            
            <div class="row-input">
                <div class="col-input form-group">
                    <label>Họ và tên <span style="color: red">*</span></label>
                    <input type="text" name="fullname" class="form-control" required placeholder="Nhập họ tên đầy đủ...">
                </div>
                <div class="col-input form-group">
                    <label>Số điện thoại (Login ID) <span style="color: red">*</span></label>
                    <input type="text" name="phone" class="form-control" required placeholder="Nhập số điện thoại (10 số)...">
                </div>
            </div>

            <div class="row-input">
                <div class="col-input form-group">
                    <label>Số giấy tờ tùy thân <span style="color: red">*</span></label>
                    <input type="text" name="id_card" class="form-control" required placeholder="Nhập số giấy tờ tùy thân...">
                </div>
                <div class="col-input form-group">
                    <label>Email liên hệ <span style="color: red">*</span></label>
                    <input type="email" name="email" class="form-control" required placeholder="example@email.com">
                </div>
            </div>

            <div class="row-input">
                <div class="col-input form-group">
                    <label>Ngày sinh</label>
                    <input type="date" name="dob" class="form-control">
                </div>
                <div class="col-input form-group">
                    <label>Giới tính</label>
                    <select name="gender" class="form-control">
                        <option value="Nam">Nam</option>
                        <option value="Nữ">Nữ</option>
                    </select>
                </div>
            </div>

            <div style="background-color: #fff3cd; color: #856404; padding: 15px; border-radius: 8px; border: 1px solid #ffeeba; margin-top: 10px; font-size: 0.95em;">
                <i class="fas fa-info-circle"></i> <b>Lưu ý:</b> Mật khẩu tạm thời được tạo ngẫu nhiên, chỉ hiển thị một lần sau khi tạo.
            </div>

            <div class="btn-group">
                <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e(Auth::id($_GET['building_id'] ?? null) ?? ''); ?>" class="btn-cancel">
                    <i class="fas fa-times"></i> Hủy bỏ
                </a>
                <button type="submit" class="btn-save">
                    <i class="fas fa-check"></i> Lưu & Thêm vào DS
                </button>
            </div>

        </form>
    </div>
</div>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>