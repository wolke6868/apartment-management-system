<?php require_once APPROOT . '/views/inc/header.php'; ?>

<style>
    /* CSS cho Checkbox tòa nhà */
    .building-item {
        display: flex; align-items: center; padding: 10px; 
        border-bottom: 1px solid #eee; transition: 0.2s;
    }
    .building-item:hover { background: #f9f9f9; }
    .building-item input[type="checkbox"] {
        transform: scale(1.5); margin-right: 15px; cursor: pointer; accent-color: #CF4B00;
    }
    .building-item label { cursor: pointer; flex: 1; font-weight: 500; color: #555; margin: 0; }
    
    /* Avatar */
    .avatar-preview {
        width: 120px; height: 120px; border-radius: 50%; object-fit: cover;
        border: 3px solid #CF4B00; margin-bottom: 15px;
    }
</style>

<div class="wrapper main-page" style="width: 100%; max-width: 1100px;">
    
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/managers" style="color: #666; text-decoration: none;">
            <i class="fas fa-arrow-left"></i> Quay lại danh sách
        </a>
        
        <form action="<?php echo URLROOT; ?>/managers/delete/<?php echo $data['manager']->id; ?>" method="post" class="delete-form">
            <button type="submit" class="btn2" style="background: #dc3545; color: white; border: none;">
                <i class="fas fa-trash"></i> Xóa Manager này
            </button>
        </form>
        <form action="<?php echo URLROOT; ?>/managers/reset_password/<?php echo $data['manager']->id; ?>" method="post"
              onsubmit="return confirm('Cấp mật khẩu tạm thời mới? Mật khẩu cũ sẽ hết hiệu lực.');">
            <?php Csrf::field(); ?>
            <button type="submit" class="btn2"><i class="fas fa-key"></i> Cấp mật khẩu tạm</button>
        </form>
    </div>

    <form action="<?php echo URLROOT; ?>/managers/update/<?php echo $data['manager']->id; ?>" method="post" enctype="multipart/form-data">
        <?php Csrf::field(); ?>
        
        <div style="display: flex; gap: 30px; align-items: flex-start; flex-wrap: wrap;">
            
            <div style="flex: 4; min-width: 300px; background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
                <h3 style="color: #CF4B00; margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px;">
                    <i class="fas fa-id-card"></i> Thông tin cá nhân
                </h3>
                
                <div style="text-align: center;">
                    <?php 
                        $avatarPath = URLROOT . '/images/avatars/' . ($data['manager']->avatar ?? 'default_user.png');
                        // Nếu chưa có ảnh riêng, dùng ảnh mặc định hệ thống
                        if(empty($data['manager']->avatar) || $data['manager']->avatar === 'default_user.png') $avatarPath = URLROOT . '/public/images/avatars/default_user.png';
                    ?>
                    <img src="<?php echo $avatarPath; ?>" alt="Avatar" class="avatar-preview" id="previewImg">
                    <br>
                    <label for="avatarInp" style="cursor: pointer; color: #007bff; font-weight: bold;">
                        <i class="fas fa-camera"></i> Đổi ảnh đại diện
                    </label>
                    <input type="file" name="avatar" id="avatarInp" accept="image/*" style="display: none;" onchange="previewFile()">
                </div>

                <div class="form-group">
                    <label>Họ và Tên</label>
                    <input type="text" name="fullname" value="<?php echo $data['manager']->fullname; ?>" required>
                </div>
                <div class="form-group">
                    <label>SĐT (Đăng nhập)</label>
                    <input type="text" name="phone" value="<?php echo $data['manager']->phone; ?>" required>
                </div>
                <div class="form-group">
                    <label>Email</label>
                    <input type="text" name="email" value="<?php echo $data['manager']->email; ?>" required>
                </div>
            </div>

            <div style="flex: 6; min-width: 400px; background: white; padding: 25px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
                <h3 style="color: #5C4033; margin-top: 0; border-bottom: 1px solid #eee; padding-bottom: 10px;">
                    <i class="fas fa-building"></i> Phân công quản lý
                </h3>
                <div style="position: relative; margin-bottom: 15px;">
                    <input type="text" id="searchBuildingInput" placeholder="Tìm tòa nhà..." 
                           style="width: 100%; padding: 10px; border: 1px solid #A08358; border-radius: 5px; outline: none;">
                </div>
                <p style="font-size: 0.9em; color: #666;">Tích chọn vào các tòa nhà mà Manager này được phép quản lý.</p>

                <div style="max-height: 400px; overflow-y: auto; border: 1px solid #eee; border-radius: 5px;">
                    <?php foreach($data['buildings'] as $b): ?>
                        <?php 
                            // Kiểm tra xem đã gán chưa để checked
                            $checked = in_array($b->id, $data['assigned_ids']) ? 'checked' : '';
                        ?>
                        <div class="building-item">
                            <input type="checkbox" name="buildings[]" value="<?php echo $b->id; ?>" id="b_<?php echo $b->id; ?>" <?php echo $checked; ?>>
                            <label for="b_<?php echo $b->id; ?>">
                                <?php echo $b->name; ?> 
                                <span style="font-weight: normal; font-size: 0.85em; color: #888;">- <?php echo $b->address; ?></span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                    
                    <?php if(empty($data['buildings'])): ?>
                        <p style="padding: 20px; text-align: center;">Chưa có tòa nhà nào trong hệ thống.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div style="margin-top: 20px; text-align: right; background: #fff; padding: 15px; border-radius: 10px;">
            <button type="submit" class="btn-buy" style="padding: 12px 30px; font-size: 1.1em;">
                <i class="fas fa-save"></i> Cập nhật & Lưu phân công
            </button>
        </div>

    </form>
</div>

<script>
    // 1. Script xem trước ảnh (Cũ)
    function previewFile() {
        const preview = document.getElementById('previewImg');
        const file = document.getElementById('avatarInp').files[0];
        const reader = new FileReader();
        reader.addEventListener("load", function () { preview.src = reader.result; }, false);
        if (file) reader.readAsDataURL(file);
    }

    // 2. SCRIPT TÌM KIẾM TÒA NHÀ (MỚI)
    document.getElementById('searchBuildingInput').addEventListener('keyup', function() {
        let filter = this.value.toLowerCase(); // Lấy từ khóa, chuyển thường
        let items = document.querySelectorAll('.building-item'); // Lấy tất cả dòng tòa nhà
        let hasResult = false;

        items.forEach(function(item) {
            let text = item.textContent.toLowerCase(); // Lấy nội dung text trong dòng đó
            if (text.includes(filter)) {
                item.style.display = "flex"; // Hiện nếu khớp
                hasResult = true;
            } else {
                item.style.display = "none"; // Ẩn nếu không khớp
            }
        });
        
        // Hiện thông báo nếu không tìm thấy gì
        document.getElementById('noResultMsg').style.display = hasResult ? 'none' : 'block';
    });
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>