<?php require_once APPROOT . '/views/inc/header.php'; ?>

<style>
    /* ... (Giữ nguyên CSS cũ) ... */
    .basement-card { background: white; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.05); border: 1px solid #eee; transition: 0.3s; margin-bottom: 30px; }
    .basement-card:hover { box-shadow: 0 8px 25px rgba(0,0,0,0.1); border-color: #CF4B00; }
    .basement-header { background: #f8f9fa; padding: 15px 20px; border-bottom: 1px solid #eee; display: flex; justify-content: space-between; align-items: center; }
    .basement-title { font-weight: bold; font-size: 1.2em; color: #333; margin: 0; }
    .vehicle-section { padding: 20px; display: flex; gap: 20px; }
    
    /* Ô xe là nút bấm */
    .v-box { flex: 1; border: 2px dashed #ddd; border-radius: 12px; padding: 20px; text-align: center; position: relative; background: #fff; cursor: pointer; transition: all 0.3s ease; }
    .v-box:hover { background: #fffbf8; border-color: #CF4B00; transform: translateY(-5px); box-shadow: 0 5px 15px rgba(207, 75, 0, 0.15); }
    .v-box:hover .v-icon { color: #CF4B00; transform: scale(1.1); }
    
    .v-icon { font-size: 2.5em; margin-bottom: 15px; color: #ddd; transition: 0.3s; }
    .v-count { font-size: 2em; font-weight: bold; color: #333; }
    .v-total { color: #888; font-size: 0.6em; font-weight: normal; }
    .not-set { color: #dc3545; font-style: italic; font-size: 0.9em; margin-top: 10px; display: block; }
    .is-set { color: #28a745; font-weight: 600; font-size: 1em; margin-top: 10px; display: block; }
    
    .btn-config-sm { background: white; border: 1px solid #ddd; color: #555; cursor: pointer; padding: 5px 12px; border-radius: 5px; font-size: 0.9em; transition: 0.2s; }
    .btn-config-sm:hover { color: #CF4B00; border-color: #CF4B00; background: #fff5f0; }
    
    .pg-bar { height: 8px; background: #f0f0f0; border-radius: 4px; margin-top: 15px; overflow: hidden; }
    .pg-fill { height: 100%; background: #28a745; transition: width 0.5s ease; }
    .full .pg-fill { background: #dc3545; }

    /* CSS Modal */
    .custom-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(3px); }
    .modal-content { background-color: #fff; padding: 30px; border-radius: 15px; width: 600px; max-width: 95%; box-shadow: 0 15px 40px rgba(0,0,0,0.2); animation: slideDown 0.3s ease-out; display: flex; flex-direction: column; max-height: 90vh; }
    .modal-body { overflow-y: auto; margin-top: 15px; }
    @keyframes slideDown { from {transform: translateY(-50px); opacity: 0;} to {transform: translateY(0); opacity: 1;} }
    
    /* Table trong modal */
    .v-table { width: 100%; border-collapse: collapse; }
    .v-table th { text-align: left; padding: 10px; background: #CF4B00; font-size: 0.9em; }
    .v-table td { padding: 10px; border-bottom: 1px solid #eee; font-size: 0.95em; }
    
    @media (max-width: 768px) { .vehicle-section { flex-direction: column; } }
</style>

<div class="wrapper main-page">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['building']->id); ?>" style="color: #666; font-weight: 600; text-decoration: none;">
            <i class="fas fa-arrow-left"></i> Quay lại Sơ đồ tòa nhà
        </a>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
        <h2 style="color: #CF4B00; margin: 0;"><i class="fas fa-parking"></i> Quản lý Hầm - <?php echo e($data['building']->name); ?></h2>
        <div style="background: #e9ecef; padding: 8px 15px; border-radius: 20px; color: #555; font-weight: 600;">
            <i class="fas fa-layer-group"></i> Tổng số hầm: <?php echo e($data['building']->total_basements); ?>
        </div>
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
        <div style="text-align: center; color: #999; padding: 50px;">Tòa nhà này chưa khai báo tầng hầm nào.</div>
    <?php else: ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(480px, 1fr)); gap: 30px;">
            <?php foreach($data['basements'] as $base): ?>
                
                <div class="basement-card">
                    <div class="basement-header">
                        <h4 class="basement-title">
                            <i class="fas fa-warehouse" style="color: #6f42c1; margin-right: 8px;"></i> <?php echo e($base->name); ?>
                        </h4>
                        <button class="btn-config-sm" data-base="<?php echo e(js($base)); ?>" onclick="openConfigModal(JSON.parse(this.dataset.base))">
                            <i class="fas fa-cog"></i> Thiết lập
                        </button>
                    </div>

                    <div class="vehicle-section">
                        
                        <div class="v-box" data-name="<?php echo e($base->name); ?>" onclick="showVehicleList(<?php echo (int)$base->id; ?>, 'motorbike', this.dataset.name)">
                            <i class="fas fa-motorcycle v-icon"></i>
                            <div class="v-count">
                                <?php echo e($base->current_bikes); ?> <span class="v-total">/ <?php echo e($base->max_motorbikes); ?></span>
                            </div>
                            <div class="pg-bar <?php echo ($base->percent_bikes >= 100) ? 'full' : ''; ?>">
                                <div class="pg-fill" style="width: <?php echo e($base->percent_bikes); ?>%;"></div>
                            </div>
                            <span class="is-set">Phí: <?php echo number_format($base->fee_motorbike); ?> đ/tháng</span>
                        </div>

                        <div class="v-box" data-name="<?php echo e($base->name); ?>" onclick="showVehicleList(<?php echo (int)$base->id; ?>, 'car', this.dataset.name)">
                            <i class="fas fa-car v-icon"></i>
                            <div class="v-count">
                                <?php echo e($base->current_cars); ?> <span class="v-total">/ <?php echo e($base->max_cars); ?></span>
                            </div>
                            <div class="pg-bar <?php echo ($base->percent_cars >= 100) ? 'full' : ''; ?>">
                                <div class="pg-fill" style="width: <?php echo e($base->percent_cars); ?>%;"></div>
                            </div>
                            <span class="is-set">Phí: <?php echo number_format($base->fee_car); ?> đ/tháng</span>
                        </div>

                    </div>
                </div>

            <?php endforeach; ?>
        </div>
    <?php endif; ?>

</div>

<div id="configModal" class="custom-modal">
    <div class="modal-content">
        <div style="border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 25px; display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; color: #333;">Cấu hình: <span id="cfg_name" style="color:#CF4B00;"></span></h3>
            <span onclick="document.getElementById('configModal').style.display='none'" style="cursor: pointer; font-size: 1.5em;">&times;</span>
        </div>
        <form method="POST">
            <?php Csrf::field(); ?>
            <input type="hidden" name="basement_id" id="cfg_id">
            <div style="display: flex; gap: 30px;">
                <div style="flex:1; background: #f8f9fa; padding: 20px; border-radius: 10px;">
                    <h4 style="color: #CF4B00; margin: 0 0 15px 0;"><i class="fas fa-motorcycle"></i> Xe Máy</h4>
                    <div class="form-group"><label>Sức chứa:</label><input type="number" name="max_bikes" id="cfg_max_bikes" class="form-control"></div>
                    <div class="form-group" style="margin-top:10px"><label>Giá vé:</label><input type="number" name="fee_bike" id="cfg_fee_bike" class="form-control"></div>
                </div>
                <div style="flex:1; background: #f8f9fa; padding: 20px; border-radius: 10px;">
                    <h4 style="color: #CF4B00; margin: 0 0 15px 0;"><i class="fas fa-car"></i> Ô tô</h4>
                    <div class="form-group"><label>Sức chứa:</label><input type="number" name="max_cars" id="cfg_max_cars" class="form-control"></div>
                    <div class="form-group" style="margin-top:10px"><label>Giá vé:</label><input type="number" name="fee_car" id="cfg_fee_car" class="form-control"></div>
                </div>
            </div>
            <div style="margin-top: 20px; text-align: right;">
                <button type="button" class="btn-cancel" onclick="document.getElementById('configModal').style.display='none'">Hủy</button>
                <button type="submit" name="update_config" class="btn-save">Lưu Cấu Hình</button>
            </div>
        </form>
    </div>
</div>

<div id="listModal" class="custom-modal">
    <div class="modal-content" style="width: 700px;">
        <div style="border-bottom: 1px solid #737171ff; padding-bottom: 10px; display: flex; justify-content: space-between;">
            <h3 style="margin:0; color: #333;">
                Danh sách <span id="list_type" style="color: #CF4B00;"></span> 
                - <span id="list_base_name"></span>
            </h3>
            <span onclick="document.getElementById('listModal').style.display='none'" style="cursor: pointer; font-size: 1.5em;">&times;</span>
        </div>
        
        <div class="modal-body">
            <table class="v-table">
                <thead>
                    <tr>
                        <th>Biển số</th>
                        <th>Hiệu xe</th>
                        <th>Chủ xe</th>
                        <th>Phòng</th>
                        <th>Ngày ĐK</th>
                    </tr>
                </thead>
                <tbody id="list_body">
                    </tbody>
            </table>
            <div id="list_empty" style="text-align: center; padding: 20px; color: #999; display: none;">Chưa có xe nào.</div>
        </div>
    </div>
</div>

<script>
    // Dữ liệu PHP truyền xuống JS
    var basementsData = <?php echo js($data['basements']); ?>;

    // 1. Mở cấu hình
    function openConfigModal(baseData) {
        document.getElementById('cfg_name').innerText = baseData.name;
        document.getElementById('cfg_id').value = baseData.id;
        document.getElementById('cfg_max_bikes').value = baseData.max_motorbikes;
        document.getElementById('cfg_fee_bike').value = baseData.fee_motorbike;
        document.getElementById('cfg_max_cars').value = baseData.max_cars;
        document.getElementById('cfg_fee_car').value = baseData.fee_car;
        document.getElementById('configModal').style.display = 'flex';
    }

    // 2. Mở danh sách xe
    function showVehicleList(baseId, type, baseName) {
        // Tìm hầm trong dữ liệu
        var basement = basementsData.find(b => b.id == baseId);
        if(!basement) return;

        // Lọc danh sách xe theo loại (motorbike/car)
        var vehicles = basement.list_vehicles.filter(v => v.vehicle_type == type);

        // Update UI Modal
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
                var plateCell = add(tr, 'td', '');
                plateCell.style.fontWeight = 'bold';
                add(plateCell, 'span', v.license_plate).setAttribute('style', 'border: 2px solid #333; padding: 2px 8px; border-radius: 4px; color: #333;');
                add(tr, 'td', v.brand);
                var owner = add(tr, 'td', v.fullname);
                owner.appendChild(document.createElement('br'));
                add(owner, 'small', v.phone).style.color = '#888';
                add(add(tr, 'td', ''), 'span', v.full_room_name || 'Chưa rõ').className = 'badge-room';
                add(tr, 'td', String(v.created_at || '').substring(0, 10)).setAttribute('style', 'font-size:0.85em; color:#666;');
            });
        } else {
            document.getElementById('list_empty').style.display = 'block';
        }

        document.getElementById('listModal').style.display = 'flex';
    }
    
    // Đóng khi click ngoài
    window.onclick = function(event) {
        if (event.target.classList.contains('custom-modal')) {
            event.target.style.display = "none";
        }
    }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>