<?php require_once APPROOT . '/views/inc/header.php'; ?>
<link rel="stylesheet" href="<?php echo URLROOT; ?>/public/vendor/datatables/jquery.dataTables.min.css">
<style>
    /* CSS chung cho bảng */
    table.dataTable thead th { background-color: #5C4033; color: white; padding: 12px; border: none; }
    .dataTables_wrapper .dataTables_filter { display: none; }
    table.dataTable tbody td { vertical-align: middle; }
</style>

<div class="wrapper main-page" style="width: 100%; max-width: 1200px;">
    
    <div style="position: relative; display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; min-height: 50px;">
        
        <div style="z-index: 2;"> <a href="<?php echo URLROOT; ?>/buildings" style="color: #666; text-decoration: none;">
                <i class="fas fa-arrow-left"></i> Quay lại danh sách
            </a>
        </div>

        <div style="position: absolute; left: 50%; transform: translateX(-50%); text-align: center; width: 100%;">
            <h2 style="color: #5C4033; margin: 0;"><i class="fas fa-users-cog"></i> Quản lý Nhân sự (Tổng)</h2>
            <p style="margin: 5px 0 0 0; color: #666; font-size: 0.9em;">Danh sách toàn bộ quản lý trong hệ thống</p>
        </div>
        
        <div style="display: flex; gap: 10px; z-index: 2;">
            <a href="<?php echo URLROOT; ?>/managers/add" class="btn1" style="background: #17a2b8;">
                <i class="fas fa-user-plus"></i> Thêm Manager
            </a>
            <a href="javascript:void(0)" onclick="openImportModal()" class="btn1" style="background: #28a745;">
                <i class="fas fa-file-excel"></i> Import Excel
            </a>
        </div>

    </div>



    <div style="background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05);">
        <div style="margin-bottom: 15px; text-align: right;">
             <input type="text" id="customSearch" placeholder="🔍 Tìm kiếm nhân sự..." 
                   style="border: 1px solid #A08358; border-radius: 20px; padding: 10px 15px; width: 300px; outline: none;">
        </div>

        <table id="globalManagersTable" class="display" style="width:100%">
            <thead>
                <tr>
                    <th>Họ và Tên</th>
                    <th>SĐT (Account)</th>
                    <th>Email</th>
                    <th>Các tòa nhà đang quản lý</th> <th style="width: 50px;">Sửa</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach($data['managers'] as $m): ?>
                <tr>
                    <td style="font-weight: bold; color: #CF4B00;"><?php echo e($m->fullname); ?></td>
                    <td><?php echo e($m->phone); ?></td>
                    <td><?php echo e($m->email); ?></td>
                    <td>
                        <?php if(!empty($m->building_names)): ?>
                            <?php 
                                $b_names = explode(', ', $m->building_names);
                                foreach($b_names as $bname) {
                                    echo "<span style='background:#e2e6ea; padding:3px 8px; border-radius:4px; font-size:0.85em; margin-right:5px; display:inline-block; margin-bottom:3px;'>" . e($bname) . "</span>";
                                }
                            ?>
                        <?php else: ?>
                            <span style="color: #999; font-style: italic;">Chưa phân công</span>
                        <?php endif; ?>
                    </td>
                    <td style="text-align: center;">
    <a href="<?php echo URLROOT; ?>/managers/edit/<?php echo e($m->id); ?>" class="btn-icon" style="color: #5C4033;" title="Chi tiết & Phân công">
        <i class="fas fa-edit"></i>
    </a>
</td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="importModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; align-items: center; justify-content: center;">
    <div style="background: white; width: 400px; padding: 25px; border-radius: 10px; position: relative;">
        <h3 style="margin-top: 0; color: #155724;">Upload Danh Sách CSV</h3>
        <form action="<?php echo URLROOT; ?>/managers/import" method="post" enctype="multipart/form-data">
            <?php Csrf::field(); ?>
            <input type="file" name="file_csv" accept=".csv" required style="border: 1px dashed #28a745; padding: 10px; width: 100%; margin-bottom: 20px;">
            <div style="text-align: right;">
                <button type="button" onclick="document.getElementById('importModal').style.display='none'" style="margin-right: 10px;">Đóng</button>
                <button type="submit" style="background: #28a745; color: white; border: none; padding: 8px 20px;">Upload</button>
            </div>
        </form>
    </div>
</div>

<script src="<?php echo URLROOT; ?>/public/vendor/jquery/jquery.min.js"></script>
<script src="<?php echo URLROOT; ?>/public/vendor/datatables/jquery.dataTables.min.js"></script>
<script>
    $(document).ready(function () {
        var table = $('#globalManagersTable').DataTable({ "dom": 'tp', "pageLength": 10 });
        $('#customSearch').on('keyup', function() { table.search(this.value).draw(); });
    });
    function openImportModal() { document.getElementById('importModal').style.display = 'flex'; }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>