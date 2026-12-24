<?php require_once APPROOT . '/views/inc/header.php'; ?>

<div class="wrapper main-page" style="max-width: 800px;">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['apartment']->building_id); ?>" style="color: #666;">
            <i class="fas fa-arrow-left"></i> Quay lại danh sách
        </a>
        <h2 style="color: #CF4B00; margin-top: 5px;">Chỉnh sửa Căn hộ: <?php echo e($data['apartment']->full_room_name); ?></h2>
    </div>

    <div style="background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        <form action="<?php echo URLROOT; ?>/apartments/edit/<?php echo e($data['apartment']->id); ?>" method="post">
            <?php Csrf::field(); ?>
            
            <div style="display: flex; gap: 20px;">
                <div class="form-group" style="flex: 1;">
                    <label>Loại phòng</label>
                    <select name="room_type" class="form-control">
                        <option value="Studio" <?php echo $data['apartment']->room_type == 'Studio' ? 'selected' : ''; ?>>Studio</option>
                        <option value="1PN" <?php echo $data['apartment']->room_type == '1PN' ? 'selected' : ''; ?>>1 Phòng ngủ</option>
                        <option value="2PN" <?php echo $data['apartment']->room_type == '2PN' ? 'selected' : ''; ?>>2 Phòng ngủ</option>
                        <option value="Duplex" <?php echo $data['apartment']->room_type == 'Duplex' ? 'selected' : ''; ?>>Duplex</option>
                        <option value="Penthouse" <?php echo $data['apartment']->room_type == 'Penthouse' ? 'selected' : ''; ?>>Penthouse</option>
                    </select>
                </div>
                <div class="form-group" style="flex: 1;">
                    <label>Diện tích (m²)</label>
                    <input type="number" name="area" value="<?php echo e($data['apartment']->area); ?>" class="form-control" step="0.01">
                </div>
            </div>

            <div style="display: flex; gap: 20px;">
                <div class="form-group" style="flex: 1;">
                    <label style="color: #28a745; font-weight: bold;">Giá thuê (VNĐ)</label>
                    <input type="number" name="rent_price" value="<?php echo e($data['apartment']->rent_price); ?>" class="form-control" style="font-weight: bold;">
                </div>
                
                <div class="form-group" style="flex: 1;">
                    <label>Trạng thái hiện tại</label>
                    
                    <?php 
                        // KIỂM TRA LOGIC CƯ DÂN
                        // Giả sử cột resident_id lưu ID chủ hộ (nếu NULL hoặc 0 là chưa có ai)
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

                    <?php if(!$hasResident): ?>
                        <small style="color: #666; font-style: italic;">
                            * Phòng chưa có cư dân nên không thể chuyển sang trạng thái "Nợ phí" hoặc "Đã thuê".<br>
                            Vui lòng thêm cư dân trước.
                        </small>
                    <?php else: ?>
                        <small style="color: #666; font-style: italic;">
                            * Phòng đang có cư dân.
                        </small>
                    <?php endif; ?>
                </div>
            </div>

            <hr style="margin: 20px 0; border-top: 1px solid #eee;">

            <div style="text-align: right;">
                <button type="submit" class="btn-buy" style="padding: 10px 30px; font-size: 1.1em;">
                    <i class="fas fa-save"></i> Cập nhật thông tin
                </button>
            </div>
        </form>
    </div>

</div>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>