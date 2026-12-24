<?php require_once APPROOT . '/views/inc/header.php'; ?>

<link rel="stylesheet" href="<?php echo URLROOT; ?>/public/vendor/datatables/jquery.dataTables.min.css">

<div class="wrapper main-page" style="width: 100%; max-width: 1200px;">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/buildings" style="color: #666; text-decoration: none;">
            <i class="fas fa-arrow-left"></i> Quay lại danh sách
        </a>
        <h2 style="color: #CF4B00; margin-top: 10px;">
            <i class="fas fa-users-cog"></i> Quản lý Nhân sự: <?php echo e($data['building']->name); ?>
        </h2>
        <p>Quản lý tòa nhà: <b><?php echo e($data['building']->address); ?></b></p>
    </div>

    <div style="display: flex; gap: 30px; align-items: flex-start; flex-wrap: wrap;">
        
        <div style="flex: 4; min-width: 350px; background: #fff; padding: 20px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); border: 1px solid #ddd;">
            <h3 style="color: #5C4033; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-top: 0;">
                <i class="fas fa-user-plus"></i> Thêm Manager
            </h3>

            <?php if(!empty($data['success'])): ?>
                <div style="background: #d4edda; color: #155724; padding: 10px; margin-bottom: 15px; border-radius: 5px;">
                    <i class="fas fa-check-circle"></i> <?php echo e($data['success']); ?>
                </div>
            <?php endif; ?>
            <?php if(!empty($data['error'])): ?>
                <div style="background: #f8d7da; color: #721c24; padding: 10px; margin-bottom: 15px; border-radius: 5px;">
                    <i class="fas fa-exclamation-triangle"></i> <?php echo e($data['error']); ?>
                </div>
            <?php endif; ?>

            <form action="<?php echo URLROOT; ?>/managers/assign/<?php echo e($data['building']->id); ?>" method="post">
                <?php Csrf::field(); ?>
                <input type="hidden" name="create_new" value="1">
                
                <div class="form-group">
                    <label>Họ và Tên <span style="color:red">*</span></label>
                    <input type="text" name="fullname" value="<?php echo e($data['fullname']); ?>" placeholder="Nhập họ tên đầy đủ..." required>
                </div>
                <div class="form-group">
                    <label>Số điện thoại (Login ID) <span style="color:red">*</span></label>
                    <input type="text" name="phone" value="<?php echo e($data['phone']); ?>" placeholder="Nhập đúng 10 số..." required>
                </div>
                <div class="form-group">
                    <label>Email <span style="color:red">*</span></label>
                    <input type="text" name="email" value="<?php echo e($data['email']); ?>" placeholder="VD: user@domain.com" required>
                </div>

                <div style="margin-top: 10px; font-size: 0.9em; color: #666; background: #FFF8E1; padding: 10px; border-radius: 5px;">
                    <i class="fas fa-info-circle"></i> <b>Lưu ý:</b> Mật khẩu tạm thời được tạo ngẫu nhiên, chỉ hiển thị một lần sau khi tạo.
                </div>

                <div class="form-group" style="margin-top: 20px;">
                    <button type="submit" class="btn-buy">
                        <i class="fas fa-save"></i> Lưu & Phân công
                    </button>
                </div>
                <a href="javascript:void(0)" onclick="openImportModal()" style="color: #28a745; font-weight: bold; text-decoration: none;">
                    <i class="fas fa-file-excel"></i> Import Excel (CSV)
                </a>
            </form>
        </div>

        <div style="flex: 6; min-width: 500px;">
            
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <h3 style="color: #0a0a0aff; margin: 0;">Danh sách Manager</h3>
                
                <input type="text" id="customSearch" placeholder="🔍 Tìm kiếm nhanh..." 
                       style="border: 1px solid #A08358; border-radius: 8px; padding: 10px; outline: none; width: 250px; font-weight: bold; color: #5C4033;">
            </div>
            
            <table id="managersTable" class="display" style="width:100%">
                <thead>
                    <tr>
                        <th>Tên Manager</th>
                        <th>SĐT</th>
                        <th>Email</th>
                        <th>Các tòa nhà quản lý</th>
                        <th style="text-align: center;">Hiện</th> 
                        <th style="width: 80px; text-align: center;">Tác vụ</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                        // Lấy ID tòa nhà hiện tại đang xem
                        $currentBuildingId = $data['building']->id; 
                    ?>
                    <?php foreach($data['managers'] as $m): ?>
                    <tr>
                        <td style="font-weight: bold; color: #CF4B00;"><?php echo e($m->fullname); ?></td>
                        <td><?php echo e($m->phone); ?></td>
                        <td style="font-size: 0.9em;"><?php echo e($m->email); ?></td>
                        
                        <td>
                            <?php 
                                // Kiểm tra xem Manager này có đang quản lý tòa nhà hiện tại không
                                $assignedIds = !empty($m->building_ids) ? explode(',', $m->building_ids) : [];
                                $isAssigned = in_array($currentBuildingId, $assignedIds);

                                if(!empty($m->building_names)) {
                                    $b_names = explode(', ', $m->building_names);
                                    foreach($b_names as $bname) {
                                        echo "<span class='building-tag'>" . e($bname) . "</span>";
                                    }
                                } else {
                                    echo "<span style='color:#ccc; font-style:italic;'>Chưa có</span>";
                                }
                            ?>
                        </td>

                        <td style="text-align: center;">
                            <span class="badge-count" title="Đang quản lý <?php echo e($m->total_buildings); ?> tòa nhà">
                                <?php echo e($m->total_buildings); ?>
                            </span>
                        </td>

                        <td style="text-align: center;">
                            <?php if($isAssigned): ?>
                                <form action="<?php echo URLROOT; ?>/managers/assign/<?php echo e($data['building']->id); ?>" method="post" class="delete-form">
                                    <?php Csrf::field(); ?>
                                    <input type="hidden" name="remove_id" value="<?php echo e($m->id); ?>">
                                    
                                    <button type="submit" class="btn-icon delete" title="Gỡ khỏi tòa nhà này">
                                        <i class="fas fa-trash-alt"></i>
                                    </button>
                                </form>
                            <?php else: ?>
                                <form action="<?php echo URLROOT; ?>/managers/assign/<?php echo e($data['building']->id); ?>" method="post">
                                    <?php Csrf::field(); ?>
                                    <input type="hidden" name="assign_id" value="<?php echo e($m->id); ?>">
                                    
                                    <button type="submit" class="btn-icon assign" title="Gán vào tòa nhà này">
                                        <i class="fas fa-user-plus"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </div>
</div>

<script src="<?php echo URLROOT; ?>/public/vendor/jquery/jquery.min.js"></script>
<script src="<?php echo URLROOT; ?>/public/vendor/datatables/jquery.dataTables.min.js"></script>
<script>
    $(document).ready(function () {
        // Khởi tạo bảng
        var table = $('#managersTable').DataTable({
            "dom": 'tp', 
            "pageLength": 5,
            "language": {
                "zeroRecords": "Không tìm thấy kết quả",
                "infoEmpty": "Chưa có dữ liệu",
                "paginate": { "previous": "Trước", "next": "Sau" }
            },
            // Tắt sort ở cột cuối cùng (Index 5: Cột Xóa)
            "columnDefs": [
                { "orderable": false, "targets": 5 } 
            ]
        });

        // KẾT NỐI Ô TÌM KIẾM
        $('#customSearch').on('keyup', function() {
            table.search(this.value).draw();
        });
    });
</script>

<div id="importModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; width: 400px; padding: 25px; border-radius: 10px; box-shadow: 0 5px 15px rgba(0,0,0,0.3); position: relative;">
        
        <h3 style="margin-top: 0; color: #155724;"><i class="fas fa-file-csv"></i> Upload Danh Sách</h3>
        <p style="font-size: 0.9em; color: #666;">Vui lòng chuẩn bị file Excel và <b>Save As CSV (UTF-8)</b>. <br>Định dạng cột: <b>Tên | SĐT | Email</b></p>
        
        <form action="<?php echo URLROOT; ?>/managers/import/<?php echo e($data['building']->id); ?>" method="post" enctype="multipart/form-data">
            <?php Csrf::field(); ?>
            
            <input type="file" name="file_csv" accept=".csv" required 
                   style="border: 1px dashed #28a745; padding: 10px; width: 100%; margin-bottom: 20px; background: #f8f9fa;">

            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" onclick="closeImportModal()" style="background: #ccc; border: none; padding: 8px 15px; border-radius: 5px; cursor: pointer;">Hủy</button>
                <button type="submit" style="background: #28a745; color: white; border: none; padding: 8px 20px; border-radius: 5px; font-weight: bold; cursor: pointer;">
                    <i class="fas fa-upload"></i> Upload Ngay
                </button>
            </div>
        </form>

        <span onclick="closeImportModal()" style="position: absolute; top: 10px; right: 15px; cursor: pointer; font-size: 1.5em; color: #aaa;">&times;</span>
    </div>
</div>

<script>
    function openImportModal() {
        document.getElementById('importModal').style.display = 'flex';
    }
    function closeImportModal() {
        document.getElementById('importModal').style.display = 'none';
    }
    window.onclick = function(event) {
        var modal = document.getElementById('importModal');
        if (event.target == modal) {
            modal.style.display = "none";
        }
    }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>