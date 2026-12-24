<?php 
// Đảm bảo chỉ Manager mới vào được (Dù Controller đã check, thêm cho chắc)
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    // Fallback nếu include nhầm
    require_once APPROOT . '/views/inc/header.php';
    echo "Access Denied"; return;
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Cư dân</title>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        /* --- CORE STYLES --- */
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Quicksand', sans-serif; }
        body { background-color: #f5f7fa; display: flex; height: 100vh; overflow: hidden; }

        /* --- SIDEBAR STYLE (Copy từ detail_manager) --- */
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

        /* PAGE HEADER */
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        .page-title { font-size: 1.8rem; font-weight: bold; color: #d35400; display: flex; align-items: center; gap: 10px; }
        
        /* SEARCH & FILTER BAR */
        .action-bar { background: white; padding: 15px 25px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.05); display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
        
        .search-box { position: relative; width: 350px; }
        .search-box input { width: 100%; padding: 12px 15px 12px 45px; border: 1px solid #ddd; border-radius: 30px; outline: none; transition: 0.3s; font-size: 0.95rem; }
        .search-box input:focus { border-color: #d35400; box-shadow: 0 0 0 3px rgba(211, 84, 0, 0.1); width: 400px; }
        .search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #aaa; }

        .btn-group { display: flex; gap: 10px; }
        .btn-custom { padding: 10px 20px; border-radius: 8px; color: white; font-weight: bold; text-decoration: none; display: flex; align-items: center; gap: 8px; border: none; cursor: pointer; transition: 0.2s; box-shadow: 0 3px 6px rgba(0,0,0,0.1); font-size: 0.9rem; }
        .btn-add { background: #17a2b8; }
        .btn-import { background: #218838; }
        .btn-custom:hover { transform: translateY(-2px); opacity: 0.9; }

        /* TABLE STYLE */
        .table-container { background: white; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); overflow: hidden; }
        table { width: 100%; border-collapse: collapse; }
        thead { background: #d35400; color: white; }
        th { padding: 15px 20px; text-align: left; font-weight: 600; font-size: 1rem; }
        td { padding: 15px 20px; border-bottom: 1px solid #eee; color: #444; font-size: 0.95rem; vertical-align: middle; }
        tr:hover { background-color: #fff8e1; }

        /* BADGES & ICONS */
        .badge { padding: 5px 12px; border-radius: 20px; font-size: 0.85rem; font-weight: bold; display: inline-flex; align-items: center; gap: 5px; }
        .badge-room { background: #e3f2fd; color: #0d47a1; border: 1px solid #bbdefb; }
        .badge-free { background: #f3f4f6; color: #6b7280; border: 1px solid #e5e7eb; }

        .btn-icon { width: 35px; height: 35px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; border: none; cursor: pointer; transition: 0.2s; text-decoration: none; font-size: 0.9rem; margin-left: 5px; }
        .btn-icon:hover { transform: scale(1.1); }
        .icon-edit { background: #fff3cd; color: #f39c12; }
        .icon-assign { background: #343a40; color: #fff; width: auto; padding: 0 10px; font-size: 0.85rem; }
        .icon-vehicle { background: #e3f2fd; color: #0d47a1; }
        .icon-delete { background: #ffebee; color: #c62828; }

        /* MODAL STYLES */
        .custom-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
        .modal-content { background-color: #fff; padding: 25px; border-radius: 15px; width: 550px; max-width: 90%; animation: slideDown 0.3s ease-out; display: flex; flex-direction: column; max-height: 90vh; }
        @keyframes slideDown { from {transform: translateY(-50px); opacity: 0;} to {transform: translateY(0); opacity: 1;} }
        
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 1px solid #eee; padding-bottom: 10px; }
        .modal-title { font-size: 1.2rem; font-weight: bold; color: #d35400; }
        .modal-close { font-size: 1.5rem; cursor: pointer; color: #999; transition: 0.2s; }
        .modal-close:hover { color: #333; }

        /* Modal Elements */
        .modal-room-list { overflow-y: auto; border: 1px solid #eee; margin-top: 10px; border-radius: 8px; max-height: 300px; }
        .room-item { padding: 12px 15px; border-bottom: 1px solid #f1f1f1; cursor: pointer; display: flex; justify-content: space-between; align-items: center; transition: 0.2s; }
        .room-item:hover { background: #fff5f0; color: #d35400; }
        .room-item.selected { background: #e8f0fe; color: #0d6efd; border-left: 4px solid #0d6efd; }
        
        .form-label { font-weight: bold; font-size: 0.9rem; color: #555; margin-bottom: 5px; display: block; }
        .form-control { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 8px; outline: none; margin-bottom: 15px; }
        .btn-modal-save { width: 100%; padding: 12px; background: #d35400; color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; font-size: 1rem; }
        .btn-modal-save:hover { background: #e67e22; }
        .btn-modal-cancel { padding: 10px 20px; background: #f1f3f5; color: #666; border: none; border-radius: 8px; font-weight: bold; cursor: pointer; margin-right: 10px; }

    </style>
</head>
<body>

    <?php 
        $active = 'residents'; // Highlight menu Resident
        require_once APPROOT . '/views/inc/sidebar_manager.php'; 
    ?>

    <div class="main-content">
        
        <div class="page-header">
            <div class="page-title">
                <i class="fas fa-users"></i> Quản lý Cư dân
            </div>
            
            <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['building_id']); ?>" style="color: #7994a0; font-weight: 600; text-decoration: none; font-size: 0.9rem;">
                <i class="fas fa-arrow-left"></i> Quay lại Sơ đồ phòng
            </a>
        </div>

        <div class="action-bar">
            <div>
                <span style="color: #666; font-weight: 500;">Danh sách thuộc Tòa nhà hiện tại & Tự do</span>
                <br>
                <?php flash('msg_flash'); // Hiển thị thông báo ở đây ?>
            </div>
            
            <div style="display: flex; gap: 20px; align-items: center;">
                <div class="search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchResident" placeholder="Nhập tên, SĐT, CCCD để tìm..." onkeyup="filterTable()">
                </div>

                <div class="btn-group">
                    <a href="<?php echo URLROOT; ?>/residents/add?building_id=<?php echo e($data['building_id']); ?>" class="btn-custom btn-add">
                        <i class="fas fa-user-plus"></i> Thêm mới
                    </a>
                    <a href="<?php echo URLROOT; ?>/residents/import_view?building_id=<?php echo e($data['building_id']); ?>" class="btn-custom btn-import">
                        <i class="fas fa-file-excel"></i> Import
                    </a>
                </div>
            </div>
        </div>

        <div class="table-container">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th style="width: 30%;">Họ và tên</th>
                        <th style="width: 20%;">Số điện thoại</th>
                        <th style="width: 25%; text-align: center;">Trạng thái</th>
                        <th style="text-align: right;">Hành động</th>
                    </tr>
                </thead>
                <tbody id="residentTableBody">
                    <?php if(empty($data['residents'])): ?>
                        <tr><td colspan="4" style="text-align: center; padding: 40px; color: #999; font-style: italic;">Chưa có cư dân nào.</td></tr>
                    <?php else: ?>
                        <?php foreach($data['residents'] as $res): ?>
                            <tr>
                                <td>
                                    <div style="font-weight: bold; color: #333;"><?php echo e($res->fullname); ?></div>
                                    <small style="color: #888;"><i class="far fa-id-card"></i> <?php echo e($res->id_card); ?></small>
                                </td>
                                <td style="font-family: monospace; font-size: 1.05rem; color: #555;">
                                    <?php echo e($res->phone); ?>
                                </td>
                                <td style="text-align: center;">
                                    <?php if(empty($res->full_room_name)): ?>
                                        <span class="badge badge-free">Tự do</span>
                                    <?php else: ?>
                                        <span class="badge badge-room"><i class="fas fa-home"></i> <?php echo e($res->full_room_name); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align: right;">
                                    <a href="<?php echo URLROOT; ?>/residents/edit/<?php echo e($res->id); ?>?building_id=<?php echo e($data['building_id']); ?>" class="btn-icon icon-edit" title="Sửa thông tin">
                                        <i class="fas fa-pen"></i>
                                    </a>

                                    <?php if(empty($res->full_room_name)): ?>
                                        <button class="btn-icon icon-assign" title="Thêm vào phòng" data-name="<?php echo e($res->fullname); ?>" onclick="openAssignModal(<?php echo (int)$res->id; ?>, this.dataset.name)">
                                            <i class="fas fa-door-open" style="margin-right: 5px;"></i> Vào phòng
                                        </button>
                                        
                                        <?php if(!empty($data['basements_list'])): ?>
                                            <button type="button" class="btn-icon icon-vehicle" title="Quản lý xe"
                                                data-resident="<?php echo e(js(['id' => (int)$res->id, 'fullname' => $res->fullname])); ?>" onclick="openVehicleModal(JSON.parse(this.dataset.resident), <?php echo (int)$data['building_id']; ?>)">
                                                <i class="fas fa-motorcycle"></i>
                                            </button>
                                        <?php endif; ?>

                                        <form action="<?php echo URLROOT; ?>/residents/delete/<?php echo e($res->id); ?>" method="post" style="display:inline;">
                                            <?php Csrf::field(); ?>
                                            <input type="hidden" name="return_building" value="<?php echo e($data['building_id']); ?>">
                                            <button type="submit" class="btn-icon icon-delete" onclick="return confirm('Bạn có chắc muốn xóa cư dân này?');" title="Xóa">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button class="btn-icon" disabled style="background: #f3f4f6; color: #ccc; cursor: not-allowed;" title="Đã có phòng">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>

    <div id="assignModal" class="custom-modal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-title">Chọn phòng cho: <span id="assignResName" style="color: #333;"></span></div>
                <span class="modal-close" onclick="document.getElementById('assignModal').style.display='none'">&times;</span>
            </div>
            
            <form action="<?php echo URLROOT; ?>/residents/assign_direct" method="post" style="display: flex; flex-direction: column; height: 100%;">
                <?php Csrf::field(); ?>
                <input type="hidden" name="resident_id" id="assignResId">
                <input type="hidden" name="apartment_id" id="selectedApartmentId" required>
                <input type="hidden" name="current_building_id" value="<?php echo e($data['building_id']); ?>">

                <div class="search-box" style="width: 100%; margin-bottom: 10px;">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchRoomInput" placeholder="Nhập tên phòng (Ví dụ: A-101)..." onkeyup="filterRooms()">
                </div>
                
                <p style="font-size: 0.9rem; color: #666; margin-bottom: 5px;">Phòng trống khả dụng:</p>
                
                <div class="modal-room-list" id="roomListContainer">
                    <?php if(empty($data['available_rooms'])): ?>
                        <div style="padding: 30px; text-align: center; color: #999;">
                            <i class="fas fa-hotel" style="font-size: 2em; margin-bottom: 10px; color: #ddd;"></i><br>
                            Không có phòng trống nào
                        </div>
                    <?php else: ?>
                        <?php foreach($data['available_rooms'] as $room): ?>
                            <div class="room-item" onclick="selectRoom(this, <?php echo (int)$room->id; ?>)">
                                <div style="display: flex; align-items: center;">
                                    <i class="fas fa-door-open" style="margin-right: 10px; color: #aaa;"></i>
                                    <b><?php echo e($room->full_room_name); ?></b>
                                </div>
                                <span style="color: #28a745; font-size: 0.9rem; font-weight: bold;">
                                    <?php echo number_format($room->rent_price); ?>đ
                                </span>
                                <span style="display:none;"><?php echo e(strtolower($room->full_room_name)); ?></span>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <div style="margin-top: 20px; display: flex; justify-content: flex-end;">
                    <button type="button" class="btn-modal-cancel" onclick="document.getElementById('assignModal').style.display='none'">Hủy</button>
                    <button type="submit" id="btnConfirmAssign" disabled class="btn-modal-save" style="width: auto; padding: 10px 25px; opacity: 0.5;">Xác nhận</button>
                </div>
            </form>
        </div>
    </div>

    <div id="vehicleModal" class="custom-modal">
        <div class="modal-content" style="width: 600px;">
            <div class="modal-header">
                <div class="modal-title">Phương tiện: <span id="v_res_name" style="color: #333;"></span></div>
                <span class="modal-close" onclick="closeVehicleModal()">&times;</span>
            </div>

            <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px; border: 1px solid #eee;">
                <h5 style="margin-top: 0; color: #555; margin-bottom: 10px;"><i class="fas fa-plus-circle"></i> Đăng ký xe mới</h5>
                <form action="<?php echo URLROOT; ?>/residents/add_vehicle" method="POST" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end;">
                    <?php Csrf::field(); ?>
                    <input type="hidden" name="resident_id" id="v_res_id">
                    <input type="hidden" name="building_id" id="v_build_id">
                    
                    <div style="flex: 1.5;">
                        <label class="form-label" style="font-size: 0.8rem;">Chọn Hầm</label>
                        <select name="basement_id" id="v_basement_select" class="form-control" required style="margin-bottom: 0; padding: 8px;">
                        </select>
                    </div>

                    <div style="width: 100px;">
                        <label class="form-label" style="font-size: 0.8rem;">Loại xe</label>
                        <select name="vehicle_type" class="form-control" style="margin-bottom: 0; padding: 8px;">
                            <option value="motorbike">Xe máy</option>
                            <option value="car">Ô tô</option>
                        </select>
                    </div>

                    <div style="flex: 1;">
                        <label class="form-label" style="font-size: 0.8rem;">Biển số</label>
                        <input type="text" name="license_plate" class="form-control" required placeholder="59-X1..." style="margin-bottom: 0; padding: 8px;">
                    </div>
                    
                    <div style="flex: 1;">
                        <label class="form-label" style="font-size: 0.8rem;">Hiệu xe</label>
                        <input type="text" name="brand" class="form-control" placeholder="Honda..." style="margin-bottom: 0; padding: 8px;">
                    </div>

                    <button type="submit" class="btn-modal-save" style="width: auto; padding: 8px 15px; height: 38px;">Lưu</button>
                </form>
            </div>

            <h5 style="color: #555; margin-bottom: 10px;">Danh sách đã đăng ký:</h5>
            <div style="border: 1px solid #eee; border-radius: 8px; overflow: hidden;">
                <table style="width: 100%;">
                    <thead style="background: #eee; color: #555;">
                        <tr>
                            <th style="padding: 10px; font-size: 0.85rem;">Hầm</th>
                            <th style="padding: 10px; font-size: 0.85rem;">Loại</th>
                            <th style="padding: 10px; font-size: 0.85rem;">Biển số</th>
                            <th style="padding: 10px; font-size: 0.85rem;">Hiệu</th>
                            <th style="padding: 10px; font-size: 0.85rem; text-align: right;">Hủy</th>
                        </tr>
                    </thead>
                    <tbody id="vehicleListBody">
                        </tbody>
                </table>
            </div>
        </div>
    </div>

<form id="vehicleDeleteForm" method="post" style="display:none;"><?php Csrf::field(); ?></form>
    <script>
        // 1. Filter Resident Table
        function filterTable() {
            var input = document.getElementById("searchResident");
            var filter = input.value.toUpperCase();
            var table = document.getElementById("residentTableBody");
            var tr = table.getElementsByTagName("tr");
            for (var i = 0; i < tr.length; i++) {
                var textContent = tr[i].innerText || tr[i].textContent;
                if (textContent.toUpperCase().indexOf(filter) > -1) {
                    tr[i].style.display = "";
                } else {
                    tr[i].style.display = "none";
                }
            }
        }

        // 2. Assign Room Logic
        function openAssignModal(resId, resName) {
            document.getElementById('assignResId').value = resId;
            document.getElementById('assignResName').innerText = resName;
            document.getElementById('selectedApartmentId').value = '';
            document.getElementById('btnConfirmAssign').disabled = true;
            document.getElementById('btnConfirmAssign').style.opacity = '0.5';
            
            // Reset selection styling
            document.querySelectorAll('.room-item').forEach(el => el.classList.remove('selected'));
            
            document.getElementById('assignModal').style.display = 'flex';
        }

        function selectRoom(element, roomId) {
            document.querySelectorAll('.room-item').forEach(el => el.classList.remove('selected'));
            element.classList.add('selected');
            document.getElementById('selectedApartmentId').value = roomId;
            document.getElementById('btnConfirmAssign').disabled = false;
            document.getElementById('btnConfirmAssign').style.opacity = '1';
        }

        function filterRooms() {
            var input = document.getElementById("searchRoomInput");
            var filter = input.value.toLowerCase();
            var items = document.getElementsByClassName("room-item");
            for (var i = 0; i < items.length; i++) {
                var txt = items[i].innerText.toLowerCase();
                items[i].style.display = (txt.indexOf(filter) > -1) ? "flex" : "none";
            }
        }

        // 3. Vehicle Logic
        // Biến basementsData lấy từ PHP
        var basementsData = <?php echo js(array_map(function ($b) { return ['id' => (int)$b->id, 'name' => $b->name]; }, $data['basements_list'] ?? [])); ?>;

        function openVehicleModal(resident, buildingId) {
            document.getElementById('v_res_name').innerText = resident.fullname;
            document.getElementById('v_res_id').value = resident.id;
            document.getElementById('v_build_id').value = buildingId;

            // Load Hầm vào Select
            var select = document.getElementById('v_basement_select');
            select.innerHTML = '';
            if(basementsData.length > 0) {
                basementsData.forEach(function(base) {
                    var opt = document.createElement('option');
                    opt.value = base.id;
                    opt.innerText = base.name;
                    select.appendChild(opt);
                });
            } else {
                var opt = document.createElement('option');
                opt.innerText = "Chưa có hầm";
                select.appendChild(opt);
            }

            // Load xe (Giả lập fetch)
            loadResidentVehicles(resident.id);
            document.getElementById('vehicleModal').style.display = 'flex';
        }

        function closeVehicleModal() {
            document.getElementById('vehicleModal').style.display = 'none';
        }

        // Một dòng trong bảng xe: dữ liệu chỉ đi vào textContent, không bao giờ vào HTML.
        function vehicleRow(v) {
            var tr = document.createElement('tr');
            tr.style.borderBottom = '1px solid #eee';
            var cell = function (text) {
                var td = tr.appendChild(document.createElement('td'));
                td.style.padding = '8px';
                td.textContent = text === null || text === undefined ? '' : text;
                return td;
            };
            var icon = function (parent, name) { parent.appendChild(document.createElement('i')).className = 'fas ' + name; };
            cell(v.basement_name || 'N/A');
            icon(cell(''), v.vehicle_type == 'motorbike' ? 'fa-motorcycle' : 'fa-car');
            cell(v.license_plate).style.fontWeight = 'bold';
            cell(v.brand);
            var actions = cell('');
            actions.style.textAlign = 'right';
            var del = actions.appendChild(document.createElement('button'));
            del.type = 'button';
            del.className = 'btn-delete-vehicle';
            del.title = 'Xóa xe';
            del.setAttribute('style', 'color:red; background:none; border:none; cursor:pointer; width:auto; padding:0;');
            icon(del, 'fa-trash');
            del.addEventListener('click', function () {
                if (!confirm('Xóa xe này?')) return;
                var form = document.getElementById('vehicleDeleteForm');
                form.action = <?php echo js(URLROOT . '/residents/delete_vehicle/'); ?> + encodeURIComponent(v.id);
                form.submit();
            });
            return tr;
        }

        function loadResidentVehicles(residentId) {
            var tbody = document.getElementById('vehicleListBody');
            tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:10px;">Đang tải...</td></tr>';

            // Dùng fetch API để lấy danh sách xe
            fetch('<?php echo URLROOT; ?>/residents/get_vehicles_json/' + residentId)
            .then(response => response.json())
            .then(data => {
                tbody.innerHTML = '';
                if(data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; padding:10px; color:#999;">Chưa có xe nào</td></tr>';
                    return;
                }
                data.forEach(function (v) { tbody.appendChild(vehicleRow(v)); });
            })
            .catch(err => {
                tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; color:red; padding:10px;">Lỗi tải dữ liệu.</td></tr>';
            });
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            if (event.target == document.getElementById('assignModal')) document.getElementById('assignModal').style.display = "none";
            if (event.target == document.getElementById('vehicleModal')) document.getElementById('vehicleModal').style.display = "none";
        }
    </script>

</body>
</html>