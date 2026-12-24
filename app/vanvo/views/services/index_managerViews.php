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
    <title>Quản lý Dịch vụ</title>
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

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 30px 40px; overflow-y: auto; display: flex; flex-direction: column; }

        /* HEADER */
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .page-title { font-size: 1.8rem; font-weight: bold; color: #2c3e50; display: flex; align-items: center; gap: 10px; }
        .page-subtitle { color: #7f8c8d; font-size: 0.95rem; margin-top: 5px; }

        /* CARD STYLE */
        .card-container { background: white; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); padding: 30px; }

        /* TABLE STYLE */
        .sv-table { width: 100%; border-collapse: collapse; margin-top: 15px; }
        .sv-table th { background: #2c3e50; color: white; padding: 15px; text-align: left; font-weight: 600; }
        .sv-table td { padding: 15px; border-bottom: 1px solid #eee; color: #444; font-size: 0.95rem; vertical-align: middle; }
        .sv-table tr:hover { background-color: #f8f9fa; }

        .price-badge { font-weight: bold; color: #27ae60; font-size: 1.1em; }
        .unit-badge { background: #e9ecef; padding: 4px 8px; border-radius: 6px; font-size: 0.8em; color: #666; margin-left: 5px; font-weight: 600; }

        /* BUTTONS */
        .btn-add { background: #27ae60; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-weight: bold; display: flex; align-items: center; gap: 8px; transition: 0.2s; }
        .btn-add:hover { background: #219150; transform: translateY(-2px); }

        .btn-icon { border: none; background: none; cursor: pointer; font-size: 1.1rem; transition: 0.2s; padding: 5px; }
        .btn-edit { color: #3498db; }
        .btn-edit:hover { color: #2980b9; transform: scale(1.1); }
        .btn-delete { color: #e74c3c; }
        .btn-delete:hover { color: #c0392b; transform: scale(1.1); }

        /* MODAL */
        .custom-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
        .modal-content { background-color: #fff; padding: 30px; border-radius: 15px; width: 500px; max-width: 90%; animation: slideDown 0.3s ease-out; box-shadow: 0 10px 30px rgba(0,0,0,0.1); }
        
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #555; font-size: 0.9rem; }
        .form-control { width: 100%; padding: 12px; border: 1px solid #ddd; border-radius: 8px; outline: none; transition: 0.2s; font-family: 'Quicksand', sans-serif; }
        .form-control:focus { border-color: #3498db; box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1); }
        
        .btn-modal-save { width: 100%; padding: 12px; background: #2c3e50; color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; font-size: 1rem; margin-top: 10px; }
        .btn-modal-save:hover { background: #1a252f; }
        
        @keyframes slideDown { from {transform: translateY(-50px); opacity: 0;} to {transform: translateY(0); opacity: 1;} }
    </style>
</head>
<body>

    <?php 
        $active = 'services'; // Highlight menu Dịch vụ
        require_once APPROOT . '/views/inc/sidebar_manager.php'; 
    ?>

    <div class="main-content">
        
        <div class="page-header">
            <div>
                <div class="page-title"><i class="fas fa-clipboard-list" style="color: #e67e22;"></i> Bảng giá Dịch vụ</div>
                <div class="page-subtitle">Cấu hình các khoản phí cho: <b><?php echo e($data['building']->name); ?></b></div>
            </div>
            
            <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['building']->id); ?>" style="color: #7994a0; font-weight: 600; text-decoration: none;">
                <i class="fas fa-arrow-left"></i> Quay lại Tòa nhà
            </a>
        </div>

        <?php flash('msg_flash'); ?>

        <div class="card-container">
            <div style="display: flex; justify-content: flex-end; margin-bottom: 20px;">
                <button onclick="openModal('add')" class="btn-add">
                    <i class="fas fa-plus"></i> Thêm dịch vụ
                </button>
            </div>

            <?php if(empty($data['services'])): ?>
                <div style="text-align: center; padding: 50px; color: #999; font-style: italic;">
                    <i class="fas fa-box-open" style="font-size: 3rem; margin-bottom: 15px; color: #eee;"></i><br>
                    Chưa có dịch vụ nào được thiết lập.
                </div>
            <?php else: ?>
                <table class="sv-table">
                    <thead>
                        <tr>
                            <th width="5%">#</th>
                            <th width="25%">Tên dịch vụ</th>
                            <th width="35%">Mô tả</th>
                            <th width="20%">Đơn giá</th>
                            <th width="15%" style="text-align: right;">Hành động</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($data['services'] as $k => $sv): ?>
                        <tr>
                            <td><?php echo e($k+1); ?></td>
                            <td style="font-weight: bold; color: #2c3e50;"><?php echo e($sv->name); ?></td>
                            <td style="color: #7f8c8d;"><?php echo e($sv->description); ?></td>
                            <td>
                                <span class="price-badge"><?php echo number_format($sv->price); ?></span>
                                <span class="unit-badge"><?php echo e($sv->unit); ?></span>
                            </td>
                            <td style="text-align: right;">
                                <button data-service="<?php echo e(js($sv)); ?>" onclick="openModal('edit', JSON.parse(this.dataset.service))" class="btn-icon btn-edit" title="Sửa">
                                    <i class="fas fa-edit"></i>
                                </button>
                                
                                <form action="<?php echo URLROOT; ?>/services/delete/<?php echo e($sv->id); ?>" method="POST" style="display: inline;" onsubmit="return confirm('Bạn chắc chắn muốn xóa dịch vụ này?');">
                                    <?php Csrf::field(); ?>
                                    <input type="hidden" name="return_building" value="<?php echo e($data['building']->id); ?>">
                                    <button type="submit" class="btn-icon btn-delete" title="Xóa">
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
                <h3 id="modalTitle" style="margin: 0; color: #2c3e50;">Thêm dịch vụ</h3>
                <span onclick="closeModal()" style="cursor: pointer; font-size: 1.5rem; color: #999;">&times;</span>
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

                <div style="text-align: right; margin-top: 10px;">
                    <button type="button" onclick="closeModal()" style="padding: 10px 20px; background: #f1f3f5; border: none; border-radius: 8px; cursor: pointer; margin-right: 10px; font-weight: bold; color: #666;">Hủy</button>
                    <button type="submit" class="btn-modal-save" style="width: auto; padding: 10px 30px;">Lưu lại</button>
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

</body>
</html>