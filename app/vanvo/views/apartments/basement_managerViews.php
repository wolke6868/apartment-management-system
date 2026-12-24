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
    <title>Quản lý Hầm xe</title>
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
        .page-title { font-size: 1.8rem; font-weight: bold; color: #6f42c1; display: flex; align-items: center; gap: 10px; }
        .page-subtitle { color: #7f8c8d; font-size: 0.95rem; margin-top: 5px; }

        /* BASEMENT GRID */
        .basement-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(450px, 1fr)); gap: 30px; }

        .base-card {
            background: white; border-radius: 15px; overflow: hidden;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            border-top: 5px solid #6f42c1; /* Màu tím đặc trưng cho Hầm */
            transition: transform 0.2s;
        }
        .base-card:hover { transform: translateY(-5px); box-shadow: 0 10px 25px rgba(0,0,0,0.1); }

        .base-header {
            padding: 20px; border-bottom: 1px solid #f0f0f0;
            display: flex; justify-content: space-between; align-items: center;
        }
        .base-title { font-size: 1.2rem; font-weight: bold; color: #333; }
        .btn-config {
            background: #f3e5f5; color: #6f42c1; border: none; padding: 6px 12px;
            border-radius: 6px; cursor: pointer; font-weight: bold; font-size: 0.9rem; transition: 0.2s;
        }
        .btn-config:hover { background: #e1bee7; }

        /* VEHICLE SECTIONS */
        .vehicle-container { padding: 25px; display: flex; gap: 20px; }
        
        .v-box {
            flex: 1; border: 1px solid #eee; border-radius: 12px; padding: 20px;
            text-align: center; cursor: pointer; transition: 0.2s; position: relative;
            background: #fcfcfc;
        }
        .v-box:hover { background: #fff; border-color: #6f42c1; box-shadow: 0 5px 15px rgba(111, 66, 193, 0.1); }
        
        .v-icon { font-size: 2rem; margin-bottom: 10px; color: #ccc; }
        .v-box:hover .v-icon { color: #6f42c1; }
        
        .v-stats { font-size: 1.5rem; font-weight: bold; color: #333; }
        .v-total { font-size: 0.8rem; color: #999; font-weight: normal; }
        .v-fee { display: block; margin-top: 10px; font-size: 0.9rem; color: #28a745; font-weight: 600; background: #e8f5e9; padding: 4px; border-radius: 4px; }

        /* Progress Bar */
        .pg-bar { height: 6px; background: #eee; border-radius: 3px; margin-top: 15px; overflow: hidden; }
        .pg-fill { height: 100%; background: #6f42c1; transition: width 0.5s; }
        .full .pg-fill { background: #dc3545; }

        /* MODAL */
        .custom-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
        .modal-content { background-color: #fff; padding: 30px; border-radius: 15px; width: 600px; max-width: 95%; animation: slideDown 0.3s ease-out; display: flex; flex-direction: column; max-height: 90vh; }
        @keyframes slideDown { from {transform: translateY(-50px); opacity: 0;} to {transform: translateY(0); opacity: 1;} }
        
        .form-group { margin-bottom: 15px; }
        .form-label { display: block; margin-bottom: 5px; font-weight: 600; color: #555; }
        .form-control { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; outline: none; }
        .form-control:focus { border-color: #6f42c1; }

        /* TABLE IN MODAL */
        .v-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .v-table th { background: #6f42c1; color: white; padding: 12px; text-align: left; border-radius: 4px 4px 0 0; }
        .v-table td { padding: 12px; border-bottom: 1px solid #eee; color: #444; font-size: 0.95rem; }
        
        .btn-save { width: 100%; padding: 12px; background: #6f42c1; color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; margin-top: 10px; }
        .btn-save:hover { background: #5a32a3; }
        
    </style>
</head>
<body>

    <?php 
        $active = 'basement'; // Highlight menu Hầm
        require_once APPROOT . '/views/inc/sidebar_manager.php'; 
    ?>

    <div class="main-content">
        
        <div class="page-header">
            <div>
                <div class="page-title"><i class="fas fa-parking"></i> Quản lý Hầm xe</div>
                <div class="page-subtitle">Tòa nhà: <b><?php echo e($data['building']->name); ?></b> (Tổng: <?php echo e($data['building']->total_basements); ?> hầm)</div>
            </div>
            
            <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['building']->id); ?>" style="color: #7994a0; font-weight: 600; text-decoration: none;">
                <i class="fas fa-arrow-left"></i> Quay lại Tòa nhà
            </a>
        </div>

    <?php if(count($data['basements']) < (int)$data['building']->total_basements): ?>
        <form method="POST" style="margin-bottom: 20px;">
            <?php Csrf::field(); ?>
            <button type="submit" name="sync_basements" value="1" style="width: auto; padding: 10px 20px; background: #6f42c1; color: white; border: none; border-radius: 6px; cursor: pointer; font-weight: bold;">
                <i class="fas fa-sync"></i> Khởi tạo/Đồng bộ hầm xe
            </button>
        </form>
    <?php endif; ?>
        <?php if(empty($data['basements'])): ?>
            <div style="text-align: center; padding: 50px; color: #999; background: white; border-radius: 12px; box-shadow: 0 5px 15px rgba(0,0,0,0.03);">
                <i class="fas fa-warehouse" style="font-size: 4rem; margin-bottom: 15px; color: #eee;"></i><br>
                Chưa có dữ liệu tầng hầm.
            </div>
        <?php else: ?>
            <div class="basement-grid">
                <?php foreach($data['basements'] as $base): ?>
                    <div class="base-card">
                        <div class="base-header">
                            <div class="base-title"><?php echo e($base->name); ?></div>
                            <button class="btn-config" data-base="<?php echo e(js($base)); ?>" onclick="openConfigModal(JSON.parse(this.dataset.base))">
                                <i class="fas fa-cog"></i> Cấu hình
                            </button>
                        </div>

                        <div class="vehicle-container">
                            <div class="v-box" data-name="<?php echo e($base->name); ?>" onclick="showVehicleList(<?php echo (int)$base->id; ?>, 'motorbike', this.dataset.name)">
                                <i class="fas fa-motorcycle v-icon"></i>
                                <div class="v-stats">
                                    <?php echo e($base->current_bikes); ?> <span class="v-total">/ <?php echo e($base->max_motorbikes); ?></span>
                                </div>
                                <div class="pg-bar <?php echo ($base->percent_bikes >= 100) ? 'full' : ''; ?>">
                                    <div class="pg-fill" style="width: <?php echo e($base->percent_bikes); ?>%;"></div>
                                </div>
                                <span class="v-fee"><?php echo number_format($base->fee_motorbike); ?> đ</span>
                            </div>

                            <div class="v-box" data-name="<?php echo e($base->name); ?>" onclick="showVehicleList(<?php echo (int)$base->id; ?>, 'car', this.dataset.name)">
                                <i class="fas fa-car v-icon"></i>
                                <div class="v-stats">
                                    <?php echo e($base->current_cars); ?> <span class="v-total">/ <?php echo e($base->max_cars); ?></span>
                                </div>
                                <div class="pg-bar <?php echo ($base->percent_cars >= 100) ? 'full' : ''; ?>">
                                    <div class="pg-fill" style="width: <?php echo e($base->percent_cars); ?>%;"></div>
                                </div>
                                <span class="v-fee"><?php echo number_format($base->fee_car); ?> đ</span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </div>

    <div id="configModal" class="custom-modal">
        <div class="modal-content">
            <div style="border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 20px; display: flex; justify-content: space-between;">
                <h3 style="margin: 0; color: #6f42c1;">Cấu hình Hầm: <span id="cfg_name"></span></h3>
                <span onclick="document.getElementById('configModal').style.display='none'" style="cursor: pointer; font-size: 1.5rem;">&times;</span>
            </div>
            <form method="POST">
                <?php Csrf::field(); ?>
                <input type="hidden" name="basement_id" id="cfg_id">
                <div style="display: flex; gap: 20px;">
                    <div style="flex: 1; background: #f8f9fa; padding: 15px; border-radius: 8px;">
                        <h4 style="margin: 0 0 10px 0; color: #555;"><i class="fas fa-motorcycle"></i> Xe Máy</h4>
                        <div class="form-group">
                            <label class="form-label">Sức chứa (chiếc)</label>
                            <input type="number" name="max_bikes" id="cfg_max_bikes" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Giá vé tháng (VNĐ)</label>
                            <input type="number" name="fee_bike" id="cfg_fee_bike" class="form-control">
                        </div>
                    </div>
                    <div style="flex: 1; background: #f8f9fa; padding: 15px; border-radius: 8px;">
                        <h4 style="margin: 0 0 10px 0; color: #555;"><i class="fas fa-car"></i> Ô tô</h4>
                        <div class="form-group">
                            <label class="form-label">Sức chứa (chiếc)</label>
                            <input type="number" name="max_cars" id="cfg_max_cars" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Giá vé tháng (VNĐ)</label>
                            <input type="number" name="fee_car" id="cfg_fee_car" class="form-control">
                        </div>
                    </div>
                </div>
                <button type="submit" name="update_config" class="btn-save">Lưu Cấu Hình</button>
            </form>
        </div>
    </div>

    <div id="listModal" class="custom-modal">
        <div class="modal-content" style="width: 700px;">
            <div style="border-bottom: 1px solid #eee; padding-bottom: 10px; display: flex; justify-content: space-between;">
                <h3 style="margin:0; color: #333;">DS <span id="list_type" style="color: #6f42c1;"></span> - <span id="list_base_name"></span></h3>
                <span onclick="document.getElementById('listModal').style.display='none'" style="cursor: pointer; font-size: 1.5rem;">&times;</span>
            </div>
            
            <div style="overflow-y: auto; margin-top: 15px;">
                <table class="v-table">
                    <thead>
                        <tr>
                            <th>Biển số</th>
                            <th>Hiệu xe</th>
                            <th>Chủ xe</th>
                            <th>Phòng</th>
                        </tr>
                    </thead>
                    <tbody id="list_body"></tbody>
                </table>
                <div id="list_empty" style="text-align: center; padding: 20px; color: #999; display: none;">Chưa có xe nào.</div>
            </div>
        </div>
    </div>

    <script>
        var basementsData = <?php echo js($data['basements']); ?>;

        function openConfigModal(baseData) {
            document.getElementById('cfg_name').innerText = baseData.name;
            document.getElementById('cfg_id').value = baseData.id;
            document.getElementById('cfg_max_bikes').value = baseData.max_motorbikes;
            document.getElementById('cfg_fee_bike').value = baseData.fee_motorbike;
            document.getElementById('cfg_max_cars').value = baseData.max_cars;
            document.getElementById('cfg_fee_car').value = baseData.fee_car;
            document.getElementById('configModal').style.display = 'flex';
        }

        function showVehicleList(baseId, type, baseName) {
            var basement = basementsData.find(b => b.id == baseId);
            if(!basement) return;

            var vehicles = basement.list_vehicles.filter(v => v.vehicle_type == type);

            document.getElementById('list_type').innerText = (type == 'motorbike') ? 'Xe Máy' : 'Ô tô';
            document.getElementById('list_base_name').innerText = baseName;
            
            var tbody = document.getElementById('list_body');
            tbody.innerHTML = '';

            if(vehicles.length > 0) {
                document.getElementById('list_empty').style.display = 'none';
                vehicles.forEach(function (v) {
                    var tr = tbody.appendChild(document.createElement('tr'));
                    var add = function (parent, tag, text) {
                        var node = parent.appendChild(document.createElement(tag));
                        node.textContent = text === null || text === undefined ? '' : text;
                        return node;
                    };
                    add(tr, 'td', v.license_plate).setAttribute('style', 'font-weight:bold; color: #333;');
                    add(tr, 'td', v.brand);
                    var owner = add(tr, 'td', v.fullname);
                    owner.appendChild(document.createElement('br'));
                    add(owner, 'small', v.phone).style.color = '#888';
                    add(add(tr, 'td', ''), 'span', v.full_room_name || 'N/A')
                        .setAttribute('style', 'background:#e3f2fd; color:#0d47a1; padding:2px 6px; border-radius:4px; font-size:0.85rem;');
                });
            } else {
                document.getElementById('list_empty').style.display = 'block';
            }
            document.getElementById('listModal').style.display = 'flex';
        }
        
        window.onclick = function(event) {
            if (event.target.classList.contains('custom-modal')) {
                event.target.style.display = "none";
            }
        }
    </script>

</body>
</html>