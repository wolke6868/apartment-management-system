<?php require_once APPROOT . '/views/inc/header.php'; ?>

<div class="wrapper main-page" style="max-width: 800px;">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/buildings" style="color: #666;"><i class="fas fa-arrow-left"></i> Quay lại danh sách</a>
        <h2 style="color: #CF4B00; margin-top: 5px;">Chỉnh sửa thông tin Tòa nhà</h2>
    </div>

    <div style="background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        <form action="<?php echo URLROOT; ?>/buildings/edit/<?php echo $data['building']->id; ?>" method="post" enctype="multipart/form-data">
            <?php Csrf::field(); ?>
            
            <div style="text-align: center; margin-bottom: 30px;">
                <div style="width: 100%; height: 200px; background: #f0f0f0; border-radius: 10px; overflow: hidden; position: relative; border: 2px dashed #ddd; margin-bottom: 10px;">
                    <?php if(!empty($data['building']->image)): ?>
                        <img src="<?php echo URLROOT; ?>/public/uploads/buildings/<?php echo $data['building']->image; ?>" id="previewImg" style="width: 100%; height: 100%; object-fit: cover;">
                    <?php else: ?>
                        <img src="https://via.placeholder.com/800x400?text=Chua+co+anh" id="previewImg" style="width: 100%; height: 100%; object-fit: cover;">
                    <?php endif; ?>
                </div>
                
                <label for="uploadImage" class="btn1" style="cursor: pointer; background: #5C4033;">
                    <i class="fas fa-camera"></i> Chọn ảnh mới
                </label>
                <input type="file" name="image" id="uploadImage" style="display: none;" accept="image/*" onchange="previewFile()">
                <p style="font-size: 0.9em; color: #777; margin-top: 5px;">Hỗ trợ: JPG, PNG, JPEG</p>
            </div>

            <div style="display: flex; gap: 20px;">
                <div class="form-group" style="flex: 2;">
                    <label>Tên Tòa nhà *</label>
                    <input type="text" name="name" value="<?php echo $data['building']->name; ?>" required class="form-control">
                </div>
                <div class="form-group" style="flex: 1;">
                    <label>Mã (Prefix) *</label>
                    <input type="text" name="prefix" value="<?php echo $data['building']->room_prefix; ?>" required class="form-control" placeholder="VD: A">
                </div>
            </div>

            <div class="form-group">
                <label>Địa chỉ</label>
                <input type="text" name="address" value="<?php echo $data['building']->address; ?>" class="form-control">
            </div>

            <div style="display: flex; gap: 20px;">
                <div class="form-group" style="flex: 1;">
                    <label>Số tầng nổi *</label>
                    <input type="number" name="total_floors" value="<?php echo $data['building']->total_floors; ?>" min="1" required class="form-control">
                </div>
                <div class="form-group" style="flex: 1;">
                    <label>Số tầng hầm</label>
                    <input type="number" name="total_basements" value="<?php echo $data['building']->total_basements; ?>" min="0" class="form-control">
                </div>
            </div>

            <div style="margin-top: 20px; text-align: right;">
                <button type="submit" class="btn-buy" style="font-size: 1.1em; padding: 10px 30px;">
                    <i class="fas fa-save"></i> Lưu thay đổi
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // Hàm xem trước ảnh khi chọn file
    function previewFile() {
        const preview = document.getElementById('previewImg');
        const file = document.getElementById('uploadImage').files[0];
        const reader = new FileReader();

        reader.addEventListener("load", function () {
            preview.src = reader.result;
        }, false);

        if (file) {
            reader.readAsDataURL(file);
        }
    }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>