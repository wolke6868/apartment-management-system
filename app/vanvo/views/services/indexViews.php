<?php require_once APPROOT . '/views/inc/header.php'; ?>

<style>
    /* CSS Card & Table */
    .form-card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); }
    
    .sv-table { width: 100%; border-collapse: collapse; margin-top: 15px; }
    .sv-table th { background: #CF4B00; color: white; padding: 12px; text-align: left; border-radius: 4px 4px 0 0; }
    .sv-table td { padding: 12px; border-bottom: 1px solid #eee; color: #333; }
    .sv-table tr:hover { background: #fff5f0; }

    .price-badge { font-weight: bold; color: #28a745; font-size: 1.1em; }
    .unit-badge { background: #e9ecef; padding: 3px 8px; border-radius: 4px; font-size: 0.85em; color: #666; margin-left: 5px; }

    /* Modal */
    .custom-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
    .modal-content { background-color: #fff; padding: 30px; border-radius: 12px; width: 500px; animation: slideDown 0.3s ease-out; }
    
    .form-group { margin-bottom: 15px; }
    .form-group label { display: block; margin-bottom: 5px; font-weight: 600; color: #555; }
    .form-control { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 6px; box-sizing: border-box; }
    
    @keyframes slideDown { from {transform: translateY(-50px); opacity: 0;} to {transform: translateY(0); opacity: 1;} }
</style>

<div class="wrapper main-page">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['building']->id); ?>" style="color: #666; font-weight: 600; text-decoration: none;">
            <i class="fas fa-arrow-left"></i> Quay lại Tòa nhà
        </a>
    </div>

    <div class="form-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div>
                <h2 style="color: #CF4B00; margin: 0;"><i class="fas fa-clipboard-list"></i> Bảng giá Dịch vụ</h2>
                <span style="color: #777;">Quản lý các loại phí và tiện ích cho: <b><?php echo e($data['building']->name); ?></b></span>
            </div>
            <button onclick="openModal('add')" style="padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 6px; cursor: pointer; font-weight: bold;">
                <i class="fas fa-plus"></i> Thêm dịch vụ
            </button>
        </div>

        <?php if(empty($data['services'])): ?>
            <div style="text-align: center; padding: 50px; color: #999; font-style: italic;">
                Chưa có dịch vụ nào được thiết lập cho tòa nhà này.
            </div>
        <?php else: ?>
            <table class="sv-table">
                <thead>
                    <tr>
                        <th width="5%">#</th>
                        <th width="25%">Tên dịch vụ</th>
                        <th width="35%">Mô tả / Chú thích</th>
                        <th width="20%">Đơn giá</th>
                        <th width="15%" style="text-align: right;">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($data['services'] as $k => $sv): ?>
                    <tr>
                        <td><?php echo e($k+1); ?></td>
                        <td style="font-weight: bold;"><?php echo e($sv->name); ?></td>
                        <td style="color: #666; font-size: 0.95em;"><?php echo e($sv->description); ?></td>
                        <td>
                            <span class="price-badge"><?php echo number_format($sv->price); ?></span>
                            <span class="unit-badge"><?php echo e($sv->unit); ?></span>
                        </td>
                        <td style="text-align: right;">
                            <button data-service="<?php echo e(js($sv)); ?>" onclick="openModal('edit', JSON.parse(this.dataset.service))" style="border: none; background: none; color: #0d6efd; cursor: pointer; margin-right: 10px;" title="Sửa">
                                <i class="fas fa-edit"></i>
                            </button>
                            
                            <form action="<?php echo URLROOT; ?>/services/delete/<?php echo e($sv->id); ?>" method="POST" class="delete-form" style="display: inline;">
                                <?php Csrf::field(); ?>
                                <input type="hidden" name="return_building" value="<?php echo e($data['building']->id); ?>">
                                <button type="submit" style="border: none; background: none; color: #dc3545; cursor: pointer;" title="Xóa">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<div id="svModal" class="custom-modal">
    <div class="modal-content">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 20px;">
            <h3 id="modalTitle" style="margin: 0; color: #CF4B00;">Thêm dịch vụ</h3>
            <span onclick="closeModal()" style="cursor: pointer; font-size: 1.5em; color: #999;">&times;</span>
        </div>

        <form id="svForm" action="" method="POST">
            <?php Csrf::field(); ?>
            <input type="hidden" name="building_id" value="<?php echo e($data['building']->id); ?>">
            <input type="hidden" name="id" id="sv_id">

            <div class="form-group">
                <label>Tên dịch vụ <span style="color: red">*</span></label>
                <input type="text" name="name" id="sv_name" class="form-control" required placeholder="VD: Phí quản lý, Gym...">
            </div>

            <div class="form-group">
                <label>Mô tả / Chú thích</label>
                <textarea name="description" id="sv_desc" class="form-control" rows="3" placeholder="Ghi chú chi tiết..."></textarea>
            </div>

            <div style="display: flex; gap: 15px;">
                <div class="form-group" style="flex: 1;">
                    <label>Đơn giá (VNĐ) <span style="color: red">*</span></label>
                    <input type="number" name="price" id="sv_price" class="form-control" required placeholder="0">
                </div>
                <div class="form-group" style="flex: 1;">
                    <label>Đơn vị tính <span style="color: red">*</span></label>
                    <select name="unit" id="sv_unit" class="form-control">
                        <option value="Tháng">Tháng</option>
                        <option value="Lần">Lần</option>
                        <option value="m2">m2</option>
                        <option value="Người">Người</option>
                        <option value="Xe">Xe</option>
                        <option value="Khối">Khối (m3)</option>
                        <option value="kWh">kWh</option>
                    </select>
                </div>
            </div>

            <div style="text-align: right; margin-top: 20px;">
                <button type="button" onclick="closeModal()" style="padding: 10px 20px; background: #eee; border: none; border-radius: 6px; cursor: pointer; margin-right: 10px;">Hủy</button>
                <button type="submit" class="btn-save" style="padding: 10px 30px; background: #CF4B00; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer;">Lưu lại</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openModal(mode, data = null) {
        var modal = document.getElementById('svModal');
        var form = document.getElementById('svForm');
        var title = document.getElementById('modalTitle');

        if (mode === 'add') {
            title.innerText = 'Thêm Dịch vụ Mới';
            form.action = '<?php echo URLROOT; ?>/services/add';
            document.getElementById('sv_id').value = '';
            document.getElementById('sv_name').value = '';
            document.getElementById('sv_desc').value = '';
            document.getElementById('sv_price').value = '';
            document.getElementById('sv_unit').value = 'Tháng';
        } else {
            title.innerText = 'Cập nhật Dịch vụ';
            form.action = '<?php echo URLROOT; ?>/services/update';
            document.getElementById('sv_id').value = data.id;
            document.getElementById('sv_name').value = data.name;
            document.getElementById('sv_desc').value = data.description;
            document.getElementById('sv_price').value = data.price;
            document.getElementById('sv_unit').value = data.unit;
        }
        modal.style.display = 'flex';
    }

    function closeModal() {
        document.getElementById('svModal').style.display = 'none';
    }

    window.onclick = function(event) {
        var modal = document.getElementById('svModal');
        if (event.target == modal) {
            modal.style.display = "none";
        }
    }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>