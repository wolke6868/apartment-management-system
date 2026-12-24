<?php require_once APPROOT . '/views/inc/header.php'; ?>

<style>
    /* CSS CŨ GIỮ NGUYÊN */
    .header-action { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; }
    .btn-header-group { display: flex; gap: 15px; }
    .btn-header { padding: 10px 20px; border-radius: 8px; color: white; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; border: none; cursor: pointer; transition: all 0.2s ease; font-size: 0.95em; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
    .btn-add-new { background: #17a2b8; border: 1px solid #138496; }
    .btn-import { background: #217346; border: 1px solid #1e7e34; }
    .btn-header:hover { transform: translateY(-2px); box-shadow: 0 4px 8px rgba(0,0,0,0.15); opacity: 0.95; color: white; }
    .btn-header i { margin-right: 8px; font-size: 1.1em; }
    .search-box { position: relative; }
    .search-box input { padding: 12px 15px 12px 40px; border: 1px solid #ddd; border-radius: 25px; width: 250px; outline: none; transition: 0.3s; font-size: 0.95em; }
    .search-box input:focus { border-color: #CF4B00; width: 320px; box-shadow: 0 0 0 3px rgba(207, 75, 0, 0.1); }
    .search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #aaa; }
    .badge-free { background: #d4edda; color: #155724; padding: 6px 12px; border-radius: 20px; font-size: 0.85em; font-weight: bold; }
    .badge-room { background: #fff3cd; color: #856404; padding: 6px 12px; border-radius: 20px; font-size: 0.85em; font-weight: bold; border: 1px solid #ffeeba; }
    .btn-icon { width: 35px; height: 35px; border-radius: 6px; display: inline-flex; align-items: center; justify-content: center; border: none; cursor: pointer; transition: 0.2s; text-decoration: none; font-size: 0.9em; }
    .btn-icon:hover { opacity: 0.8; transform: scale(1.05); }
    .custom-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
    .modal-content { background-color: #fff; padding: 30px; border-radius: 12px; width: 500px; max-width: 90%; box-shadow: 0 10px 30px rgba(0,0,0,0.3); animation: slideDown 0.3s ease-out; display: flex; flex-direction: column; }
    .modal-room-list { max-height: 250px; overflow-y: auto; border: 1px solid #eee; margin-top: 15px; border-radius: 8px; }
    .room-item { padding: 12px 15px; border-bottom: 1px solid #f1f1f1; cursor: pointer; display: flex; justify-content: space-between; align-items: center; transition: 0.2s; }
    .room-item:last-child { border-bottom: none; }
    .room-item:hover { background: #fff5f0; color: #CF4B00; }
    .room-item.selected { background: #e8f0fe; color: #0d6efd; border-left: 4px solid #0d6efd; }
    @keyframes slideDown { from {transform: translateY(-50px); opacity: 0;} to {transform: translateY(0); opacity: 1;} }
</style>

<div class="wrapper main-page">

    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['building_id']); ?>" style="color: #666; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center;">
            <i class="fas fa-arrow-left" style="margin-right: 5px;"></i> Quay lại Sơ đồ phòng
        </a>
    </div>

    <div class="form-card" style="background: white; padding: 30px; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); min-height: 500px;">
        
        <div class="header-action">
            <h2 style="color: #CF4B00; margin: 0; display: flex; align-items: center; font-size: 1.8em;">
                <i class="fas fa-users" style="margin-right: 12px;"></i> Quản lý Cư dân
            </h2>
            
            <div class="btn-header-group">
                <a href="<?php echo URLROOT; ?>/residents/add?building_id=<?php echo e($data['building_id']); ?>" class="btn-header btn-add-new">
                    <i class="fas fa-user-plus"></i> Thêm cư dân
                </a>
                <a href="<?php echo URLROOT; ?>/residents/import_view?building_id=<?php echo e($data['building_id']); ?>" class="btn-header btn-import">
                    <i class="fas fa-file-excel"></i> Import Excel
                </a>
            </div>
        </div>

        <div style="margin-bottom: 25px; display: flex; justify-content: space-between; align-items: center; background: #f8f9fa; padding: 15px; border-radius: 10px;">
            <div style="color: #666; font-weight: 500;">
                Danh sách thuộc Tòa nhà hiện tại & Tự do
            </div>
            <div class="search-box">
                <i class="fas fa-search"></i>
                <input type="text" id="searchResident" placeholder="Nhập tên, SĐT, số giấy tờ để tìm..." onkeyup="filterTable()">
            </div>
        </div>

        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: separate; border-spacing: 0;">
                <thead>
                    <tr style="background: #CF4B00; color: white;">
                        <th style="padding: 15px; text-align: left; border-top-left-radius: 8px;">Họ và tên</th>
                        <th style="padding: 15px; text-align: left;">Số điện thoại</th>
                        <th style="padding: 15px; text-align: center;">Trạng thái</th>
                        <th style="padding: 15px; text-align: right; border-top-right-radius: 8px;">Hành động</th>
                    </tr>
                </thead>
                <tbody id="residentTableBody">
                    <?php foreach($data['residents'] as $res): ?>
                        <tr style="border-bottom: 1px solid #eee; transition: 0.1s;">
                            <td style="padding: 15px; border-bottom: 1px solid #eee;">
                                <div style="font-weight: bold; font-size: 1.05em; color: #333;"><?php echo e($res->fullname); ?></div>
                                <div style="color: #888; font-size: 0.9em; margin-top: 2px;">
                                    <i class="far fa-id-card"></i> <?php echo e($res->id_card); ?>
                                </div>
                            </td>
                            <td style="padding: 15px; border-bottom: 1px solid #eee; font-family: monospace; font-size: 1.1em; color: #555;">
                                <?php echo e($res->phone); ?>
                            </td>
                            <td style="padding: 15px; text-align: center; border-bottom: 1px solid #eee;">
                                <?php if(empty($res->full_room_name)): ?>
                                    <span class="badge-free">Tự do</span>
                                <?php else: ?>
                                    <span class="badge-room">
                                        <i class="fas fa-home"></i> <?php echo e($res->full_room_name); ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 15px; text-align: right; border-bottom: 1px solid #eee;">
                                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                                    
                                    <a href="<?php echo URLROOT; ?>/residents/edit/<?php echo e($res->id); ?>?building_id=<?php echo e($data['building_id']); ?>" class="btn-icon" style="background: #eef2ff; color: #4338ca;" title="Sửa thông tin">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    
                                    <?php if(empty($res->full_room_name)): ?>
                                        <button class="btn-icon" style="background: #333; color: #fff; width: auto; padding: 0 15px;" title="Thêm vào phòng" data-name="<?php echo e($res->fullname); ?>" onclick="openAssignModal(<?php echo (int)$res->id; ?>, this.dataset.name)">
                                            <i class="fas fa-home" style="margin-right: 5px;"></i> Vào phòng
                                        </button>

                                        <?php if(!empty($data['basements_list'])): ?>
            <button type="button" class="btn-icon" style="background: #e3f2fd; color: #0d47a1;" 
                data-resident="<?php echo e(js(['id' => (int)$res->id, 'fullname' => $res->fullname])); ?>" onclick="openVehicleModal(JSON.parse(this.dataset.resident), <?php echo (int)$data['building_id']; ?>)">
                <i class="fas fa-motorcycle"></i>
            </button>
        <?php endif; ?>

                                        <form action="<?php echo URLROOT; ?>/residents/delete/<?php echo e($res->id); ?>" method="post" style="margin:0;">
                                            <?php Csrf::field(); ?>
                                            <input type="hidden" name="return_building" value="<?php echo e($data['building_id']); ?>">
                                            <button type="button" class="btn-icon" style="background: #fff1f2; color: #e11d48;" onclick="showConfirm(this, 'Bạn có chắc muốn xóa cư dân này?')">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button class="btn-icon" disabled style="background: #f3f4f6; color: #9ca3af; cursor: not-allowed;" title="Đã có phòng">
                                            <i class="fas fa-check"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </div>
</div>

<div id="assignModal" class="custom-modal">
    <div class="modal-content">
        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 15px;">
            <h3 style="margin: 0; color: #333;">Chọn phòng cho: <span id="assignResName" style="color: #CF4B00;"></span></h3>
            <span onclick="document.getElementById('assignModal').style.display='none'" style="cursor: pointer; font-size: 1.5em; color: #999;">&times;</span>
        </div>
        
        <form action="<?php echo URLROOT; ?>/residents/assign_direct" method="post" style="display: flex; flex-direction: column; height: 100%;">
            <?php Csrf::field(); ?>
            <input type="hidden" name="resident_id" id="assignResId">
            <input type="hidden" name="apartment_id" id="selectedApartmentId" required>
            <input type="hidden" name="current_building_id" value="<?php echo e($data['building_id']); ?>">

            <div style="position: relative;">
                <i class="fas fa-search" style="position: absolute; left: 12px; top: 12px; color: #aaa;"></i>
                <input type="text" id="searchRoomInput" placeholder="Nhập tên phòng (Ví dụ: A-101)..." 
                       style="width: 100%; padding: 10px 10px 10px 35px; border: 1px solid #ddd; border-radius: 8px; box-sizing: border-box;" 
                       onkeyup="filterRooms()">
            </div>
            
            <p style="font-size: 0.9em; color: #666; margin: 10px 0 5px 0;">Phòng trống thuộc Tòa nhà này:</p>
            
            <div class="modal-room-list" id="roomListContainer">
                <?php foreach($data['available_rooms'] as $room): ?>
                    <div class="room-item" onclick="selectRoom(this, <?php echo (int)$room->id; ?>)">
                        <div style="display: flex; align-items: center;">
                            <i class="fas fa-door-open" style="margin-right: 10px; color: #aaa;"></i>
                            <b><?php echo e($room->full_room_name); ?></b>
                        </div>
                        <span style="color: #28a745; font-size: 0.9em; font-weight: bold;">
                            <?php echo number_format($room->rent_price); ?>đ
                        </span>
                        <span style="display:none;"><?php echo e(strtolower($room->full_room_name)); ?></span>
                    </div>
                <?php endforeach; ?>
                
                <?php if(empty($data['available_rooms'])): ?>
                    <div style="padding: 30px; text-align: center; color: #999; display: flex; flex-direction: column; align-items: center;">
                        <i class="fas fa-hotel" style="font-size: 2em; margin-bottom: 10px; color: #ddd;"></i>
                        Không có phòng trống nào
                    </div>
                <?php endif; ?>
            </div>

            <div style="margin-top: 20px; text-align: right; display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" style="padding: 10px 20px; background: #f1f3f5; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; color: #666;" onclick="document.getElementById('assignModal').style.display='none'">Hủy</button>
                <button type="submit" id="btnConfirmAssign" disabled style="padding: 10px 25px; background: #CF4B00; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; color: white; opacity: 0.5; transition: 0.2s;">Xác nhận</button>
            </div>
        </form>
    </div>
</div>
<div id="vehicleModal" class="custom-modal">
    <div class="modal-content" style="width: 600px;">
        <div style="border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 15px; display: flex; justify-content: space-between;">
            <h3 style="margin: 0; color: #CF4B00;">Phương tiện: <span id="v_res_name" style="color: #333;"></span></h3>
            <span onclick="closeVehicleModal()" style="cursor: pointer; font-size: 1.5em;">&times;</span>
        </div>

        <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
            <h5 style="margin-top: 0; color: #555;"><i class="fas fa-plus-circle"></i> Đăng ký xe mới</h5>
            <form action="<?php echo URLROOT; ?>/residents/add_vehicle" method="POST" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: flex-end;">
                <?php Csrf::field(); ?>
                <input type="hidden" name="resident_id" id="v_res_id">
                <input type="hidden" name="building_id" id="v_build_id">
                
                <div style="flex: 1; min-width: 120px;">
                    <label style="font-size: 0.85em; font-weight: bold;">Chọn Hầm:</label>
                    <select name="basement_id" id="v_basement_select" class="form-control" required style="padding: 8px;">
                        </select>
                </div>

                <div style="width: 100px;">
                    <label style="font-size: 0.85em; font-weight: bold;">Loại xe:</label>
                    <select name="vehicle_type" class="form-control" style="padding: 8px;">
                        <option value="motorbike">Xe máy</option>
                        <option value="car">Ô tô</option>
                    </select>
                </div>

                <div style="flex: 1; min-width: 100px;">
                    <label style="font-size: 0.85em; font-weight: bold;">Biển số:</label>
                    <input type="text" name="license_plate" class="form-control" required placeholder="VD: 59-X1 123.45" style="padding: 8px;">
                </div>
                
                <div style="flex: 1; min-width: 80px;">
                     <label style="font-size: 0.85em; font-weight: bold;">Hiệu xe:</label>
                    <input type="text" name="brand" class="form-control" placeholder="Honda..." style="padding: 8px;">
                </div>

                <button type="submit" class="btn-save" style="padding: 9px 15px; height: 38px;">Lưu</button>
            </form>
        </div>

        <h5 style="color: #555;">Danh sách đã đăng ký:</h5>
        <div id="vehicleListLoader" style="text-align: center; display: none;"><i class="fas fa-spinner fa-spin"></i> Đang tải...</div>
        <table style="width: 100%; border-collapse: collapse;">
            <thead style="background: #eee;">
                <tr>
                    <th style="padding: 8px; text-align: left;">Hầm</th>
                    <th style="padding: 8px; text-align: left;">Loại</th>
                    <th style="padding: 8px; text-align: left;">Biển số</th>
                    <th style="padding: 8px; text-align: left;">Hiệu</th>
                    <th style="padding: 8px; text-align: right;">Hủy</th>
                </tr>
            </thead>
            <tbody id="vehicleListBody">
                </tbody>
        </table>
    </div>
</div>

<form id="vehicleDeleteForm" method="post" style="display:none;"><?php Csrf::field(); ?></form>
<script>
    // 1. Hàm Filter bảng
    function filterTable() {
        var input, filter, table, tr, td, i;
        input = document.getElementById("searchResident");
        filter = input.value.toUpperCase();
        table = document.getElementById("residentTableBody");
        tr = table.getElementsByTagName("tr");
        for (i = 0; i < tr.length; i++) {
            var textContent = tr[i].innerText || tr[i].textContent;
            if (textContent.toUpperCase().indexOf(filter) > -1) {
                tr[i].style.display = "";
            } else {
                tr[i].style.display = "none";
            }
        }
    }

    // 2. Hàm Xóa (BỔ SUNG THÊM VÌ ĐANG THIẾU)
    function showConfirm(btn, msg) {
        if(confirm(msg)) {
            // Tìm form cha của nút bấm này và submit
            btn.closest('form').submit();
        }
    }

    // 3. Các hàm Modal Assign
    function openAssignModal(resId, resName) {
        document.getElementById('assignResId').value = resId;
        document.getElementById('assignResName').innerText = resName;
        document.getElementById('selectedApartmentId').value = '';
        document.getElementById('btnConfirmAssign').disabled = true;
        document.getElementById('btnConfirmAssign').style.opacity = '0.5';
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
        var input, filter, items, i, txt;
        input = document.getElementById("searchRoomInput");
        filter = input.value.toLowerCase();
        items = document.getElementsByClassName("room-item");
        for (i = 0; i < items.length; i++) {
            txt = items[i].innerText.toLowerCase();
            if (txt.indexOf(filter) > -1) {
                items[i].style.display = "flex";
            } else {
                items[i].style.display = "none";
            }
        }
    }
    
    window.onclick = function(event) {
        var modal = document.getElementById('assignModal');
        if (event.target == modal) {
            modal.style.display = "none";
        }
    }
    // Dữ liệu danh sách các hầm (lấy từ PHP để JS dùng)
    // Bạn cần truyền biến $basements từ Controller xuống View 'residents/index'
    // Hoặc gọi Ajax. Ở đây tôi dùng cách đơn giản là in biến PHP ra JS
    var basementsData = <?php echo js(array_map(function ($b) { return ['id' => (int)$b->id, 'name' => $b->name]; }, $data['basements_list'] ?? [])); ?>;
    
    // Nếu controller chưa gửi $basements_list, bạn phải thêm dòng này vào ResidentsControllers::index():
    // $basements_list = $this->basementModel->getBasementsByBuilding($building_id);

    function openVehicleModal(resident, buildingId) {
        document.getElementById('v_res_name').innerText = resident.fullname;
        document.getElementById('v_res_id').value = resident.id;
        document.getElementById('v_build_id').value = buildingId;

        // 1. Đổ danh sách hầm vào Select box
        var select = document.getElementById('v_basement_select');
        select.innerHTML = '';
        if(basementsData.length > 0) {
            basementsData.forEach(function(base) {
                var opt = document.createElement('option');
                opt.value = base.id;
                opt.innerText = base.name + " (Trống: Xe máy/Ô tô)"; // Có thể thêm logic hiển thị chỗ trống nếu muốn
                select.appendChild(opt);
            });
        } else {
             var opt = document.createElement('option');
             opt.innerText = "Chưa có hầm nào";
             select.appendChild(opt);
        }

        // 2. Load danh sách xe của cư dân này (Gọi AJAX)
        loadResidentVehicles(resident.id);

        document.getElementById('vehicleModal').style.display = 'flex';
    }

    function closeVehicleModal() {
        document.getElementById('vehicleModal').style.display = 'none';
    }

    // Hàm giả lập Ajax load xe (Bạn cần tạo endpoint API hoặc dùng PHP echo trực tiếp nếu không rành Ajax)
    // Để đơn giản nhất, tôi sẽ dùng Fetch API gọi đến file PHP xử lý JSON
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
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;">Đang tải...</td></tr>';

        // LƯU Ý: Bạn cần tạo thêm 1 function trong Controller để trả về JSON danh sách xe
        // Ví dụ: residents/get_vehicles_api?id=...
        
        // TẠM THỜI: Tôi dùng cách reload trang hoặc bạn phải tự implement Ajax.
        // Để code chạy ngay mà không cần viết thêm API phức tạp, tôi đề xuất bạn:
        // ==> Khi bấm nút "Xe", reload lại trang với tham số ?open_vehicle_modal=RESIDENT_ID
        // Nhưng cách đó hơi phiền. Hãy dùng fetch đơn giản:
        
        var formData = new FormData();
        formData.append('resident_id', residentId);
        
        // Bạn cần tạo file lấy dữ liệu, nhưng ở đây tôi sẽ để trống tbody
        // Sau khi Add xe xong, trang reload lại thì dữ liệu mới cập nhật.
        // Để hiển thị danh sách, bạn nên viết thêm 1 hàm trong Controller:
        /*
           public function get_vehicles_json($resident_id) {
               $vehicles = $this->model('Vehicle')->getVehiclesByResident($resident_id);
               echo json_encode($vehicles);
           }
        */
       
       // Giả sử bạn đã có API đó:
       fetch('<?php echo URLROOT; ?>/residents/get_vehicles_json/' + residentId)
       .then(response => response.json())
       .then(data => {
           tbody.innerHTML = '';
           if(data.length === 0) {
               tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; color:#999;">Chưa có xe nào</td></tr>';
               return;
           }
           data.forEach(function (v) { tbody.appendChild(vehicleRow(v)); });
            })
            .catch(err => {
           tbody.innerHTML = '<tr><td colspan="5" style="text-align:center; color:red;">Lỗi tải dữ liệu (Cần tạo API get_vehicles_json)</td></tr>';
       });
    }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>