<?php require_once APPROOT . '/views/inc/header.php'; ?>

<div class="wrapper main-page" style="width: 100%; max-width: 1200px;">
    
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <h2 style="margin: 0; text-align: left; color: #8B0000;">
            <i class="fas fa-city"></i> Danh sách Tòa nhà
        </h2>
        <a href="<?php echo URLROOT; ?>/buildings/add" class="btn1">
            <i class="fas fa-plus"></i> Thêm Tòa Nhà
        </a>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 20%;">Tên Tòa nhà</th>
                <th style="width: 10%; text-align: center;">Mã (Prefix)</th>
                <th style="width: 10%; text-align: center;">Số tầng</th>
                <th style="width: 10%; text-align: center;">Hầm</th>
                <th style="width: 35%;">Địa chỉ</th> <th style="width: 15%; text-align: right;">Hành động</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach($data['buildings'] as $b): ?>
            <tr>
                <td style="font-weight: bold; color: #CF4B00;"><?php echo e($b->name); ?></td>
                
                <td style="text-align: center; font-weight: bold; color: #555;">[ <?php echo e($b->room_prefix); ?> ]</td>
                
                <td style="text-align: center;"><?php echo e($b->total_floors); ?></td>
                <td style="text-align: center;"><?php echo e($b->total_basements); ?></td>
                <td><?php echo e($b->address); ?></td>
                <td style="text-align: center; white-space: nowrap;">
                    <div style="display: flex; justify-content: center; gap: 5px;">
                        
                      <a href="<?php echo URLROOT; ?>/managers/assign/<?php echo e($b->id); ?>" class="btn1" style="padding: 5px 10px; font-size: 0.85em; background: #17a2b8;" title="Phân công & Tạo Manager">
                            <i class="fas fa-user-cog"></i>
                        </a>

                        <a href="<?php echo URLROOT; ?>/buildings/edit/<?php echo e($b->id); ?>" class="btn1" style="padding: 5px 10px; font-size: 0.85em; background: #ffc107; color: #333;" title="Sửa thông tin">
                            <i class="fas fa-edit"></i>
                        </a>

                        <form id="delete-form-<?php echo e($b->id); ?>" action="<?php echo URLROOT; ?>/buildings/delete/<?php echo e($b->id); ?>" method="post" style="display: inline;">
                            <?php Csrf::field(); ?>
                            <button type="button" onclick="confirmDelete(<?php echo (int)$b->id; ?>)" class="btn1" style="padding: 5px 10px; font-size: 0.85em; background: #dc3545; border: none; cursor: pointer;" title="Xóa tòa nhà">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>

                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
            
            <?php if(empty($data['buildings'])): ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 40px; color: #777;">
                        <i class="fas fa-folder-open" style="font-size: 3em; margin-bottom: 10px; display: block;"></i>
                        Chưa có dữ liệu. Hãy bấm nút "Thêm Tòa Nhà" ở góc phải.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <div style="margin-top: 30px; border-top: 1px solid #ddd; padding-top: 15px;">
        <a href="<?php echo URLROOT; ?>/admin/dashboard" style="color: #5C4033; text-decoration: none; font-weight: bold;">
            <i class="fas fa-arrow-left"></i> Quay lại Trang chủ
        </a>
    </div>
</div>
<script>
    function confirmDelete(buildingId) {
        Swal.fire({
            title: 'Bạn có chắc chắn?',
            text: "Xóa tòa nhà này sẽ xóa luôn tất cả phòng và phân công liên quan!",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#dc3545', // Màu đỏ
            cancelButtonColor: '#6c757d', // Màu xám
            confirmButtonText: 'Vâng, xóa nó!',
            cancelButtonText: 'Hủy bỏ'
        }).then((result) => {
            if (result.isConfirmed) {
                // Nếu người dùng bấm "Vâng" -> Tìm form theo ID và Submit
                document.getElementById('delete-form-' + buildingId).submit();
            }
        })
    }
</script>
<?php require_once APPROOT . '/views/inc/footer.php'; ?>