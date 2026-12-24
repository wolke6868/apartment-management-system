<?php require_once APPROOT . '/views/inc/header.php'; ?>

<style>
    /* 1. TAB BUTTONS */
    .tab-container { display: flex; gap: 10px; margin-bottom: 20px; }
    .tab-btn {
        flex: 1; padding: 12px; border: none; background: #e9ecef; color: #555; 
        cursor: pointer; font-weight: 600; border-radius: 8px; transition: 0.2s;
    }
    .tab-btn:hover { background: #dde2e6; }
    .tab-btn.active { background: #CF4B00; color: white; box-shadow: 0 4px 10px rgba(207, 75, 0, 0.3); }

    /* 2. FORM NHẬP LIỆU (ĐẸP NHƯ TRANG MANAGER) */
    .form-card { background: white; padding: 30px; border-radius: 12px; box-shadow: 0 5px 20px rgba(0,0,0,0.05); }
    .row-input { display: flex; gap: 20px; margin-bottom: 20px; }
    .form-group { flex: 1; }
    .form-group label { display: block; margin-bottom: 8px; font-weight: 600; color: #444; font-size: 0.95em; }
    
    .form-control {
        width: 100%; height: 45px; padding: 10px 15px;
        border: 1px solid #ddd; border-radius: 8px;
        font-size: 1em; color: #333; box-sizing: border-box;
        background-color: #fcfcfc; transition: all 0.3s ease;
    }
    .form-control:focus { border-color: #CF4B00; background-color: #fff; outline: none; }

    .btn-submit {
        padding: 12px 30px; background: #CF4B00; color: white; border: none;
        border-radius: 8px; font-weight: bold; font-size: 1em; cursor: pointer;
        transition: 0.2s; box-shadow: 0 4px 10px rgba(207, 75, 0, 0.3);
    }
    .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 6px 15px rgba(207, 75, 0, 0.4); }

    /* 3. NÚT HÀNH ĐỘNG (FIX LỖI LỆCH HÀNG) */
    /* Dùng Flexbox để căn giữa icon và chữ */
    .action-group {
        display: flex; justify-content: flex-end; gap: 8px;
    }
    .btn-action {
        display: inline-flex; align-items: center; justify-content: center;
        height: 38px; /* Chiều cao cố định cho tất cả nút */
        padding: 0 15px; 
        border-radius: 6px; font-size: 0.9em; font-weight: 600;
        text-decoration: none; border: none; cursor: pointer;
        transition: 0.2s;
        box-sizing: border-box; /* Quan trọng để padding không làm lệch size */
    }
    .btn-action i { margin-right: 6px; }

    /* Màu sắc từng nút */
    .btn-edit { background: #ffc107; color: #333; } /* Vàng */
    .btn-add { background: #28a745; color: white; } /* Xanh lá */
    .btn-delete { background: #dc3545; color: white; } /* Đỏ */
    .btn-leave { background: #6c757d; color: white; } /* Xám */

    .btn-action:hover { opacity: 0.9; transform: translateY(-1px); }

    /* 4. MODAL THÔNG BÁO & XÁC NHẬN (CUSTOM) */
    .custom-modal {
        display: none; position: fixed; z-index: 9999; 
        left: 0; top: 0; width: 100%; height: 100%; 
        background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center;
    }
    .modal-content {
        background-color: #fff; padding: 30px; border-radius: 12px;
        width: 400px; text-align: center; box-shadow: 0 5px 25px rgba(0,0,0,0.2);
        animation: slideDown 0.3s ease-out;
    }
    .modal-icon { font-size: 3em; margin-bottom: 15px; }
    
    /* Button trong Modal */
    .modal-btn-ok { padding: 10px 30px; background: #CF4B00; color: white; border:none; border-radius: 20px; cursor: pointer; font-weight: bold; }
    .modal-btn-confirm { padding: 10px 25px; background: #28a745; color: white; border:none; border-radius: 20px; cursor: pointer; font-weight: bold; }
    .modal-btn-cancel { padding: 10px 25px; background: #e9ecef; color: #555; border:none; border-radius: 20px; cursor: pointer; font-weight: bold; margin-right: 10px;}

    @keyframes slideDown { from {transform: translateY(-50px); opacity: 0;} to {transform: translateY(0); opacity: 1;} }
</style>

<div class="wrapper main-page" style="max-width: 900px;">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['apartment']->building_id); ?>" style="color: #666; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center;">
            <i class="fas fa-arrow-left" style="margin-right: 5px;"></i> Quay lại sơ đồ phòng
        </a>
    </div>

    <div style="background: white; padding: 25px; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); margin-bottom: 25px; border-left: 6px solid #28a745; display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2 style="margin: 0; color: #28a745; font-size: 1.8em;">Thiết lập Chủ hộ mới</h2>
            <p style="margin: 5px 0 0 0; color: #666;">
                Đang thêm cư dân cho phòng: <b style="font-size: 1.2em; color: #333;"><?php echo e($data['apartment']->full_room_name); ?></b>
            </p>
        </div>
        <div style="text-align: right;">
            <span style="display: block; font-size: 0.9em; color: #888;">Giá thuê hiện tại</span>
            <b style="color: #CF4B00; font-size: 1.6em;"><?php echo number_format($data['apartment']->rent_price); ?> đ</b>
        </div>
    </div>

    <div class="tab-container">
        <button class="tab-btn active" onclick="openTab(event, 'manualTab')"><i class="fas fa-user-plus"></i> Tạo mới thủ công</button>
        <button class="tab-btn" onclick="openTab(event, 'listTab')"><i class="fas fa-list-ul"></i> Chọn từ danh sách chờ</button>
        <button class="tab-btn" onclick="openTab(event, 'excelTab')"><i class="fas fa-file-excel"></i> Import Excel</button>
    </div>

    <div id="manualTab" class="tab-content" style="display: block;">
        <div class="form-card">
            <form action="<?php echo URLROOT; ?>/residents/assign/<?php echo e($data['apartment']->id); ?>" method="post" id="createForm">
                <?php Csrf::field(); ?>
                <input type="hidden" name="action_type" value="manual_create">
                
                <h3 style="margin-top: 0; margin-bottom: 25px; color: #CF4B00; border-bottom: 1px dashed #ddd; padding-bottom: 15px;">Thông tin Chủ hộ</h3>
                
                <div class="row-input">
                    <div class="form-group">
                        <label>Họ và tên <span style="color: red">*</span></label>
                        <input type="text" name="fullname" class="form-control" required placeholder="Ví dụ: Nguyễn Văn A">
                    </div>
                    <div class="form-group">
                        <label>Số điện thoại (Login) <span style="color: red">*</span></label>
                        <input type="tel" id="phone" name="phone" class="form-control" required placeholder="09xxxxxxxx" maxlength="10">
                    </div>
                </div>

                <div class="row-input">
                    <div class="form-group">
                        <label>Số giấy tờ tùy thân <span style="color: red">*</span></label>
                        <input type="text" id="id_card" name="id_card" class="form-control" required placeholder="6-20 chữ số hoặc chữ cái" maxlength="20">
                    </div>
                    <div class="form-group">
                        <label>Email <span style="color: red">*</span></label>
                        <input type="email" name="email" class="form-control" required placeholder="abc@example.com">
                    </div>
                </div>

                <div class="row-input">
                    <div class="form-group">
                        <label>Ngày sinh</label>
                        <input type="date" name="dob" class="form-control">
                    </div>
                    <div class="form-group">
                        <label>Giới tính</label>
                        <select name="gender" class="form-control">
                            <option value="Nam">Nam</option>
                            <option value="Nữ">Nữ</option>
                        </select>
                    </div>
                </div>
                
                <hr style="margin: 30px 0; border: 0; border-top: 1px solid #eee;">
                
                <div style="text-align: right;">
                    <button type="button" class="btn-submit" onclick="validateAndSubmit()">
                        <i class="fas fa-check-circle"></i> Xác nhận & Thêm vào phòng
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div id="listTab" class="tab-content" style="display: none;">
        <div class="form-card">
            <input type="text" id="searchResident" class="form-control" placeholder="🔍 Nhập tên hoặc SĐT để tìm nhanh..." style="margin-bottom: 20px;" onkeyup="filterList()">
            
            <div style="overflow-y: auto; max-height: 400px; border: 1px solid #eee; border-radius: 8px;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead style="background: #f8f9fa; position: sticky; top: 0;">
                        <tr>
                            <th style="padding: 15px; text-align: left; border-bottom: 2px solid #ddd;">Họ và tên</th>
                            <th style="padding: 15px; text-align: left; border-bottom: 2px solid #ddd;">Số điện thoại</th>
                            <th style="padding: 15px; text-align: center; border-bottom: 2px solid #ddd;">Trạng thái</th>
                            <th style="padding: 15px; text-align: right; border-bottom: 2px solid #ddd;">Hành động</th>
                        </tr>
                    </thead>
                    <tbody id="residentTableBody">
                        <?php foreach($data['waiting_list'] as $res): ?>
                            <tr class="resident-row">
                                <td style="padding: 15px; border-bottom: 1px solid #eee;">
                                    <b><?php echo e($res->fullname); ?></b><br>
                                    <small style="color: #777;"><i class="fas fa-id-card"></i> <?php echo e($res->id_card); ?></small>
                                </td>
                                <td style="padding: 15px; border-bottom: 1px solid #eee;">
                                    <?php echo e($res->phone); ?>
                                </td>
                                <td style="padding: 15px; text-align: center; border-bottom: 1px solid #eee;">
                                    <?php if(empty($res->full_room_name)): ?>
                                        <span style="background: #d4edda; color: #155724; padding: 5px 10px; border-radius: 15px; font-size: 0.85em; font-weight: bold;">Tự do</span>
                                    <?php else: ?>
                                        <span style="background: #fff3cd; color: #856404; padding: 5px 10px; border-radius: 15px; font-size: 0.85em; font-weight: bold; border: 1px solid #ffeeba;">
                                            🏠 <?php echo e($res->full_room_name); ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding: 15px; text-align: right; border-bottom: 1px solid #eee;">
                                    
                                    <div class="action-group">
                                        
                                        <a href="<?php echo URLROOT; ?>/residents/edit/<?php echo e($res->id); ?>?return_room=<?php echo e($data['apartment']->id); ?>" class="btn-action btn-edit" title="Chỉnh sửa">
                                            <i class="fas fa-edit"></i> Sửa
                                        </a>

                                        <?php if(empty($res->full_room_name)): ?>
                                            <form action="<?php echo URLROOT; ?>/residents/assign/<?php echo e($data['apartment']->id); ?>" method="post" style="margin:0;">
                                                <?php Csrf::field(); ?>
                                                <input type="hidden" name="action_type" value="choose_from_list">
                                                <input type="hidden" name="resident_id" value="<?php echo e($res->id); ?>">
                                                <button type="submit" class="btn-action btn-add">
                                                    <i class="fas fa-plus"></i> Thêm
                                                </button>
                                            </form>
                                            
                                            <form action="<?php echo URLROOT; ?>/residents/delete/<?php echo e($res->id); ?>" method="post" style="margin:0;">
                                                <?php Csrf::field(); ?>
                                                <input type="hidden" name="return_room" value="<?php echo e($data['apartment']->id); ?>">
                                                <button type="button" class="btn-action btn-delete" onclick="showConfirm(this, 'Bạn có chắc muốn xóa cư dân này khỏi hệ thống vĩnh viễn?')">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>

                                        <?php else: ?>
                                            <form action="<?php echo URLROOT; ?>/residents/unassign/<?php echo e($res->id); ?>" method="post" style="margin:0;">
                                                <?php Csrf::field(); ?>
                                                <input type="hidden" name="return_room" value="<?php echo e($data['apartment']->id); ?>">
                                                <button type="button" class="btn-action btn-leave" data-confirm="Bạn có chắc muốn gỡ cư dân này khỏi phòng <?php echo e($res->full_room_name); ?>?" onclick="showConfirm(this, this.dataset.confirm)">
                                                    <i class="fas fa-sign-out-alt"></i> Rời phòng
                                                </button>
                                            </form>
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

    <div id="excelTab" class="tab-content" style="display: none;">
        <div class="form-card" style="text-align: center; padding: 50px 30px;">
            
            <i class="fas fa-file-csv" style="font-size: 4em; color: #28a745; margin-bottom: 20px;"></i>
            
            <h3 style="margin-top: 0; color: #333;">Nhập danh sách cư dân từ file CSV</h3>
            <p style="color: #666; margin-bottom: 30px;">
                Chọn file .csv đã chuẩn bị để tải lên.<br> Khi gán vào căn hộ này, file chỉ được có <b>một hồ sơ</b>.<br>
                Hệ thống sẽ tự động bỏ qua các dòng bị trùng SĐT hoặc số giấy tờ tùy thân.
            </p>

            <form action="<?php echo URLROOT; ?>/residents/import" method="post" enctype="multipart/form-data" style="max-width: 400px; margin: 0 auto;">
                <?php Csrf::field(); ?>
                
                <input type="hidden" name="return_room" value="<?php echo e($data['apartment']->id); ?>">
                
                <div style="border: 2px dashed #CF4B00; padding: 30px; border-radius: 12px; background: #fff5f0; cursor: pointer;" onclick="document.getElementById('fileUpload').click()">
                    <i class="fas fa-cloud-upload-alt" style="font-size: 2em; color: #CF4B00; margin-bottom: 10px;"></i><br>
                    <span id="fileName" style="color: #CF4B00; font-weight: bold;">Bấm để chọn file .csv</span>
                    <input type="file" name="file_excel" id="fileUpload" accept=".csv" style="display: none;" onchange="showFileName()">
                </div>

                <button type="submit" class="btn-submit" style="width: 100%; margin-top: 20px;">
                    <i class="fas fa-upload"></i> Tiến hành Import
                </button>
            </form>
            
        </div>
    </div>

</div>

<div id="alertModal" class="custom-modal">
    <div class="modal-content">
        <div class="modal-icon" style="color: #dc3545;"><i class="fas fa-exclamation-circle"></i></div>
        <h3 style="color: #333; margin-top: 0;">Thông báo</h3>
        <p id="alertMsg" style="color: #666; font-size: 1.1em;"></p>
        <button class="modal-btn-ok" onclick="closeAlert()">Đã hiểu</button>
    </div>
</div>

<div id="confirmModal" class="custom-modal">
    <div class="modal-content">
        <div class="modal-icon" style="color: #ffc107;"><i class="fas fa-question-circle"></i></div>
        <h3 style="color: #333; margin-top: 0;">Xác nhận hành động</h3>
        <p id="confirmMsg" style="color: #666; font-size: 1.1em; margin-bottom: 25px;"></p>
        <div>
            <button class="modal-btn-cancel" onclick="closeConfirm()">Hủy bỏ</button>
            <button class="modal-btn-confirm" onclick="submitStoredForm()">Đồng ý</button>
        </div>
    </div>
</div>

<script>
    // --- BIẾN LƯU FORM ĐANG CHỜ SUBMIT ---
    let formToSubmit = null;

    // 1. CHUYỂN TAB
    function openTab(evt, tabName) {
        var i, tabcontent, tablinks;
        tabcontent = document.getElementsByClassName("tab-content");
        for (i = 0; i < tabcontent.length; i++) { tabcontent[i].style.display = "none"; }
        tablinks = document.getElementsByClassName("tab-btn");
        for (i = 0; i < tablinks.length; i++) { tablinks[i].className = tablinks[i].className.replace(" active", ""); }
        document.getElementById(tabName).style.display = "block";
        evt.currentTarget.className += " active";
    }

    // 2. XỬ LÝ ALERT MODAL
   function showAlert(msg) {
        document.getElementById('alertMsg').textContent = msg; 
        document.getElementById('alertModal').style.display = 'flex';
    }
    function closeAlert() {
        document.getElementById('alertModal').style.display = 'none';
    }

    // 3. XỬ LÝ CONFIRM MODAL (Thay thế localhost says)
    function showConfirm(btn, msg) {
        // Tìm form cha của nút bấm
        formToSubmit = btn.closest('form'); 
        document.getElementById('confirmMsg').innerText = msg;
        document.getElementById('confirmModal').style.display = 'flex';
    }
    
    function closeConfirm() {
        document.getElementById('confirmModal').style.display = 'none';
        formToSubmit = null; // Reset
    }

    function submitStoredForm() {
        if(formToSubmit) {
            formToSubmit.submit();
        }
    }

    // 4. VALIDATE FORM TẠO MỚI
    function validateAndSubmit() {
        var cccd = document.getElementById('id_card').value;
        var phone = document.getElementById('phone').value;

        if (!/^[A-Za-z0-9]{6,20}$/.test(cccd.trim())) {
            showAlert("Số giấy tờ tùy thân gồm 6 đến 20 chữ số hoặc chữ cái!");
            return;
        }
        if (phone.length !== 10 || phone[0] !== '0') {
            showAlert("Số điện thoại phải có đúng 10 số và bắt đầu bằng số 0!");
            return;
        }
        document.getElementById('createForm').submit();
    }

    // 5. FILTER DANH SÁCH
    function filterList() {
        var input, filter, table, tr, td, i;
        input = document.getElementById("searchResident");
        filter = input.value.toUpperCase();
        table = document.getElementById("residentTableBody");
        tr = table.getElementsByTagName("tr");
        for (i = 0; i < tr.length; i++) {
            var tdName = tr[i].getElementsByTagName("td")[0];
            var tdPhone = tr[i].getElementsByTagName("td")[1];
            if (tdName || tdPhone) {
                var txtName = tdName.textContent || tdName.innerText;
                var txtPhone = tdPhone.textContent || tdPhone.innerText;
                if (txtName.toUpperCase().indexOf(filter) > -1 || txtPhone.toUpperCase().indexOf(filter) > -1) {
                    tr[i].style.display = "";
                } else {
                    tr[i].style.display = "none";
                }
            }       
        }
    }
    function showFileName() {
            var fileInput = document.getElementById('fileUpload');
            var fileNameDisplay = document.getElementById('fileName');
            if (fileInput.files.length > 0) {
                fileNameDisplay.innerText = fileInput.files[0].name;
                fileNameDisplay.style.color = "#28a745"; 
            }
        }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>