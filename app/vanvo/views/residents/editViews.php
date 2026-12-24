<?php require_once APPROOT . '/views/inc/header.php'; ?>

<?php $bid = Auth::id($_GET['building_id'] ?? null) ?? ''; ?>

<style>
    /* CSS FORM CHUẨN */
    .form-card { background: white; padding: 40px; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); border-top: 5px solid #CF4B00; }
    .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #444; font-size: 0.95em; }
    .form-control { width: 100%; height: 48px; padding: 10px 15px; border: 1px solid #ddd; border-radius: 8px; font-size: 1em; color: #333; box-sizing: border-box; background-color: #fcfcfc; transition: all 0.3s ease; }
    .form-control:focus { border-color: #CF4B00; background-color: #fff; box-shadow: 0 0 0 3px rgba(207, 75, 0, 0.1); outline: none; }
    .row-input { display: flex; gap: 25px; margin-bottom: 20px; }
    .col-input { flex: 1; }
    .btn-group { margin-top: 30px; display: flex; justify-content: flex-end; gap: 15px; border-top: 1px solid #eee; padding-top: 20px; }
    .btn-save { padding: 12px 35px; background: #CF4B00; color: white; border: none; border-radius: 8px; font-weight: bold; font-size: 1em; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; text-decoration: none; }
    .btn-save:hover { background: #b03e00; transform: translateY(-2px); }
    .btn-delete-main { padding: 12px 25px; background: #fff; color: #dc3545; border: 1px solid #dc3545; border-radius: 8px; font-weight: bold; font-size: 1em; cursor: pointer; transition: 0.2s; display: inline-flex; align-items: center; text-decoration: none; }
    .btn-delete-main:hover { background: #dc3545; color: white; }
    .btn-cancel { padding: 12px 25px; background: #f1f3f5; color: #666; border: 1px solid #ddd; border-radius: 8px; font-weight: 600; font-size: 1em; cursor: pointer; transition: 0.2s; text-decoration: none; display: inline-flex; align-items: center; }
    .btn-cancel:hover { background: #e9ecef; color: #333; }
    .btn i { margin-right: 8px; }
    
    /* Responsive cho mobile */
    @media (max-width: 768px) { .row-input { flex-direction: column; gap: 15px; } }
</style>

<div class="wrapper main-page" style="max-width: 800px;">
    
    <div style="margin-bottom: 20px;">
       <a href="<?php echo e($bid ? URLROOT . '/residents?building_id=' . $bid : URLROOT . '/apartments'); ?>" 
           style="color: #666; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center;">
            <i class="fas fa-arrow-left" style="margin-right: 5px;"></i> Quay lại danh sách
        </a>
    </div>

    <div class="form-card">
        
        <div style="margin-bottom: 30px; text-align: center;">
            <h2 style="color: #CF4B00; margin: 0;"><i class="fas fa-user-edit"></i> Chỉnh sửa thông tin Cư dân</h2>
            <p style="color: #777; margin-top: 5px;">Cập nhật thông tin cá nhân và tài khoản liên lạc</p>
        </div>

<?php if ($data['locked']): ?>
<p style="background:#fff3cd; color:#856404; padding:10px 14px; border-radius:8px; margin-bottom:20px;">Hồ sơ đã đứng tên hóa đơn: không đổi được thông tin định danh. Người mới phải có hồ sơ mới.</p>
<?php endif; ?>
        <form action="<?php echo URLROOT; ?>/residents/edit/<?php echo e($data['resident']->id); ?>" method="post">
            <?php Csrf::field(); ?>
            
            <input type="hidden" name="building_id" value="<?php echo e($bid); ?>">
            
            <div class="row-input">
                <div class="col-input form-group">
                    <label>Họ và tên <span style="color: red">*</span></label>
                    <input type="text" name="fullname" <?php echo in_array('fullname', $data['locked'], true) ? 'readonly' : ''; ?> value="<?php echo e($data['resident']->fullname); ?>" class="form-control" required>
                </div>
                <div class="col-input form-group">
                    <label>Số điện thoại (Login ID) <span style="color: red">*</span></label>
                    <input type="text" name="phone" value="<?php echo e($data['resident']->phone); ?>" class="form-control" required>
                </div>
            </div>

            <div class="row-input">
                <div class="col-input form-group">
                    <label>Số giấy tờ tùy thân <span style="color: red">*</span></label>
                    <input type="text" name="id_card" <?php echo in_array('id_card', $data['locked'], true) ? 'readonly' : ''; ?> value="<?php echo e($data['resident']->id_card); ?>" class="form-control" required>
                </div>
                <div class="col-input form-group">
                    <label>Email liên hệ <span style="color: red">*</span></label>
                    <input type="email" name="email" <?php echo in_array('email', $data['locked'], true) ? 'readonly' : ''; ?> value="<?php echo e($data['resident']->email); ?>" class="form-control" required>
                </div>
            </div>

            <div class="row-input">
                <div class="col-input form-group">
                    <label>Ngày sinh</label>
                    <input type="date" name="dob" <?php echo in_array('dob', $data['locked'], true) ? 'readonly' : ''; ?> value="<?php echo e($data['resident']->dob); ?>" class="form-control">
                </div>
                <div class="col-input form-group">
                    <label>Giới tính</label>
                    <select name="gender" <?php echo in_array('gender', $data['locked'], true) ? 'disabled' : ''; ?> class="form-control">
                        <?php if(!in_array($data['resident']->gender, ['Nam', 'Nữ'], true)): ?><option value="" selected>(chưa xác định)</option><?php endif; ?>
                        <option value="Nam" <?php echo $data['resident']->gender == 'Nam' ? 'selected' : ''; ?>>Nam</option>
                        <option value="Nữ" <?php echo $data['resident']->gender == 'Nữ' ? 'selected' : ''; ?>>Nữ</option>
                    </select>
                </div>
            </div>

            <div id="vehicle-section" style="margin-top: 40px; background: #f8f9fa; padding: 25px; border-radius: 12px; border: 1px dashed #ced4da;">
                <h4 style="margin-top: 0; color: #6f42c1; display: flex; align-items: center; border-bottom: 1px solid #e9ecef; padding-bottom: 15px; margin-bottom: 20px;">
                    <i class="fas fa-motorcycle" style="margin-right: 10px;"></i> Đăng ký phương tiện (Tự động xếp chỗ)
                </h4>
                
                <div class="row-input">
                    <div class="col-input form-group">
                        <label>Loại xe</label>
                        <select name="new_vehicle_type" class="form-control">
                            <option value="motorbike">Xe máy</option>
                            <option value="car">Ô tô</option>
                        </select>
                    </div>
                    <div class="col-input form-group">
                        <label>Biển số xe (Nhập để đăng ký)</label>
                        <input type="text" name="new_license_plate" placeholder="VD: 59-X1 123.45" class="form-control">
                    </div>
                </div>

                <div class="row-input">
                    <div class="col-input form-group">
                        <label>Thương hiệu (Tùy chọn)</label>
                        <input type="text" name="new_brand" placeholder="VD: Honda Vision, VinFast..." class="form-control">
                    </div>
                    <div class="col-input form-group" style="display: flex; align-items: end;">
                        <div style="background: #e2e3e5; padding: 10px; border-radius: 6px; width: 100%; color: #555; font-size: 0.9em;">
                            <i class="fas fa-info-circle"></i> Hệ thống sẽ tự động tìm hầm còn trống. <br>
                            Nếu tòa nhà không có hầm hoặc đã đầy, xe sẽ không được thêm.
                        </div>
                    </div>
                </div>
            </div>

            <div class="btn-group" style="justify-content: space-between;">
                
                <div>
                    <button type="button" class="btn-delete-main" onclick="confirmDelete()">
                        <i class="fas fa-trash-alt"></i> Xóa cư dân này
                    </button>
                </div>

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

        <form action="<?php echo URLROOT; ?>/residents/reset_account/<?php echo e($data['resident']->id); ?>" method="post"
              style="margin-top: 15px;" onsubmit="return confirm('Cấp mật khẩu tạm thời mới cho tài khoản của cư dân này?');">
            <?php Csrf::field(); ?>
            <button type="submit" class="btn-cancel"><i class="fas fa-key"></i> Kích hoạt / đặt lại mật khẩu đăng nhập</button>
        </form>

    </div>
</div>

<script>
    function confirmDelete() {
        if(confirm("CẢNH BÁO: Bạn có chắc chắn muốn xóa cư dân này khỏi hệ thống?\n\nHành động này không thể hoàn tác!")) {
            document.getElementById('deleteForm').submit();
        }
    }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>