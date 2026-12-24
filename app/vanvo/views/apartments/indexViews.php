<?php require_once APPROOT . '/views/inc/header.php'; ?>

<link rel="stylesheet" href="<?php echo URLROOT; ?>/public/vendor/datatables/jquery.dataTables.min.css">

<style>
    /* CSS CHO CARD TÒA NHÀ */
    .building-card {
        background: white;
        border-radius: 15px;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        transition: transform 0.2s;
        display: flex;
        flex-direction: column;
    }
    .building-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 8px 20px rgba(0,0,0,0.1);
    }
    .card-img-top {
        width: 100%;
        height: 180px;
        object-fit: cover; /* Đảm bảo hình không bị méo */
        background-color: #eee;
    }
    .card-body { padding: 20px; flex: 1; display: flex; flex-direction: column; }
    .card-title { font-size: 1.3em; color: #CF4B00; margin: 0 0 10px 0; font-weight: bold; }
    .card-info { color: #555; font-size: 0.9em; margin-bottom: 5px; }
    .card-info i { width: 20px; color: #5C4033; text-align: center; margin-right: 5px; }
    
    /* CSS CHO STATUS BADGE CĂN HỘ */
    .status-badge { padding: 5px 10px; border-radius: 15px; font-size: 0.85em; font-weight: bold; }
    .st-available { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
    .st-rented { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    .st-maintenance { background: #fff3cd; color: #856404; border: 1px solid #ffeeba; }
    table.dataTable thead th { background-color: #5C4033; color: white; padding: 10px; border: none; }
</style>

<div class="wrapper main-page" style="width: 100%; max-width: 1200px;">

    <?php if(empty($data['filter_id'])): ?>
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
            <div>
                <h2 style="color: #CF4B00; margin: 0;"><i class="fas fa-city"></i> Chọn Tòa Nhà Quản Lý</h2>
                <p style="color: #666; margin-top: 5px;">Chọn một tòa nhà để xem danh sách căn hộ bên trong.</p>
            </div>
            
            <a href="<?php echo URLROOT; ?>/apartments/add_bulk" class="btn1">
                <i class="fas fa-magic"></i> Tạo phòng tự động
            </a>
        </div>

        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 30px;">
            <?php foreach($data['buildings'] as $b): ?>
            <div class="building-card">
                <?php 
    // Kiểm tra nếu có ảnh trong DB thì dùng, không thì dùng ảnh mặc định
    $imgSrc = MediaStorage::buildingUrl($b->id, $b->image);
?>
<img src="<?php echo e($imgSrc); ?>" class="card-img-top" alt="Ảnh tòa nhà">
                <div class="card-body">
                    <h3 class="card-title"><?php echo e($b->name); ?></h3>
                    
                    <div class="card-info">
                        <i class="fas fa-map-marker-alt"></i> 
                        <?php echo e($b->address ? $b->address : 'Chưa cập nhật địa chỉ'); ?>
                    </div>
                    
                    <div style="display: flex; gap: 15px; margin-top: 10px;">
                        <div class="card-info">
                            <i class="fas fa-layer-group"></i> <?php echo e($b->total_floors); ?> Tầng
                        </div>
                        <div class="card-info">
                            <i class="fas fa-dungeon"></i> <?php echo e($b->total_basements); ?> Hầm
                        </div>
                    </div>

                    <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($b->id); ?>" class="btn-buy" style="margin-top: auto; text-align: center; display: block;">
                        <i class="fas fa-door-open"></i> Xem Danh sách Phòng
                    </a>
                </div>
            </div>
            <?php endforeach; ?>

            <?php if(empty($data['buildings'])): ?>
                <div style="grid-column: 1/-1; text-align: center; padding: 50px; color: #777;">
                    <i class="fas fa-city" style="font-size: 4em; margin-bottom: 15px;"></i><br>
                    Chưa có tòa nhà nào. <a href="<?php echo URLROOT; ?>/buildings/add">Thêm ngay</a>
                </div>
            <?php endif; ?>
        </div>


    <?php else: ?>

        <div style="margin-bottom: 20px;">
            <a href="<?php echo URLROOT; ?>/apartments" style="color: #666; font-weight: bold; text-decoration: none;">
                <i class="fas fa-arrow-left"></i> Quay lại danh sách Tòa nhà
            </a>
        </div>

        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px;">
            <div>
                <h2 style="color: #CF4B00; margin: 0;">
                    <i class="fas fa-door-open"></i> Danh sách Phòng - 
                    <?php 
                        foreach($data['buildings'] as $b) {
                            if($b->id == $data['filter_id']) { echo e($b->name); break; }
                        }
                    ?>
                </h2>
                <p style="color: #666; font-size: 0.9em; margin-top: 5px;">Quản lý trạng thái, giá thuê và cư dân.</p>
            </div>
            
            <div style="display: flex; gap: 10px; align-items: center;">
    
    <input type="text" id="roomSearch" placeholder="Tìm phòng..." 
           style="padding: 10px 15px; border: 1px solid #ddd; border-radius: 20px; outline: none; width: 200px;">
    
    <a href="<?php echo URLROOT; ?>/residents?building_id=<?php echo e($data['filter_id']); ?>" 
       class="btn1" 
       style="background: #17a2b8; border: 1px solid #117a8b; min-width: 130px; text-align: center; color: white; padding: 10px; text-decoration: none; border-radius: 5px; display: inline-block;">
        <i class="fas fa-users"></i> Cư dân
    </a>

    <a href="<?php echo URLROOT; ?>/apartments/basement?building_id=<?php echo e($data['filter_id']); ?>" 
       class="btn1" 
       style="background: #6f42c1; border: 1px solid #5a32a3; min-width: 130px; text-align: center; color: white; padding: 10px; text-decoration: none; border-radius: 5px; display: inline-block;">
        <i class="fas fa-parking"></i> Quản lý Hầm
    </a>

   <a href="<?php echo URLROOT; ?>/services?building_id=<?php echo e($data['filter_id']); ?>" 
       class="btn1" 
       style="background: #20c997; border: 1px solid #1aa179; min-width: 130px; text-align: center; color: white; padding: 10px; text-decoration: none; border-radius: 5px; display: inline-block;">
        <i class="fas fa-concierge-bell"></i> Dịch vụ
    </a>

    <a href="<?php echo URLROOT; ?>/apartments/add_bulk?building_id=<?php echo e($data['filter_id']); ?>" 
       class="btn1"
       style="background: #28a745; border: 1px solid #1e7e34; min-width: 130px; text-align: center; color: white; padding: 10px; text-decoration: none; border-radius: 5px; display: inline-block;">
        <i class="fas fa-plus-circle"></i> Tạo phòng
    </a>

</div>
        </div>

        <div class="room-grid" id="roomGridContainer" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 20px;">
            
            <?php foreach($data['apartments'] as $a): ?>
    
    <?php 
        // 1. Mặc định: Trống (Available) -> Màu xanh lá nhạt
        $bgColor = '#f0fff4'; 
        $borderColor = '#28a745';
        $textColor = '#155724';
        $statusText = 'Đang trống';
        $iconStatus = 'fa-check-circle';

        // 2. Kiểm tra trạng thái Bảo trì (Ưu tiên cao nhất)
        if($a->status == 'maintenance') {
            $bgColor = '#fff9db';
            $borderColor = '#ffc107';
            $textColor = '#856404';
            $statusText = 'Đang bảo trì';
            $iconStatus = 'fa-tools';
        } 
        
        // 3. Kiểm tra trạng thái Đang thuê (Rented)
        elseif($a->status == 'rented') {
            // [LOGIC MỚI]: Kiểm tra biến payment_status từ DB (đã JOIN bảng bills)
            // Nếu = 1 là Đã đóng, Ngược lại là Chưa đóng
            
            if(isset($a->payment_status) && $a->payment_status == 1) {
                // TRƯỜNG HỢP 1: ĐÃ ĐÓNG TIỀN -> Màu Xanh Dương (An toàn)
                $bgColor = '#e7f5ff';
                $borderColor = '#007bff';
                $textColor = '#004085';
                $statusText = 'Đã thu tiền';
                $iconStatus = 'fa-user-check';
            } else {
                // TRƯỜNG HỢP 2: CHƯA ĐÓNG TIỀN -> Màu Đỏ (Cảnh báo)
                $bgColor = '#ffe3e3';
                $borderColor = '#dc3545';
                $textColor = '#721c24';
                $statusText = '⚠ CHƯA ĐÓNG';
                $iconStatus = 'fa-exclamation-triangle';
            }
        } 
        
        // 4. Trạng thái Nợ cũ (nếu hệ thống bạn có set cứng trạng thái này)
        elseif($a->status == 'debt') {
            $bgColor = '#ffe3e3';
            $borderColor = '#dc3545';
            $textColor = '#721c24';
            $statusText = '⚠ NỢ PHÍ';
            $iconStatus = 'fa-exclamation-triangle';
        }
    ?>

    <div class="room-card item-room" style="background: <?php echo e($bgColor); ?>; border: 2px solid <?php echo e($borderColor); ?>; border-radius: 12px; overflow: hidden; display: flex; flex-direction: column; transition: transform 0.2s; position: relative; margin-bottom: 20px;">
        
        <div style="padding: 15px; border-bottom: 1px solid rgba(0,0,0,0.1); display: flex; justify-content: space-between; align-items: center;">
            <h3 style="margin: 0; color: <?php echo e($textColor); ?>; font-size: 1.3em; font-weight: 800;">
                <?php echo e($a->full_room_name); ?>
            </h3>
            <div style="text-align: right;">
                <span style="display: block; font-size: 0.85em; font-weight: bold; color: <?php echo e($textColor); ?>;">
                    <i class="fas <?php echo e($iconStatus); ?>"></i> <?php echo e($statusText); ?>
                </span>
            </div>
        </div>

        <div style="padding: 15px; flex: 1; color: #444;">
            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                <span><i class="fas fa-layer-group" style="width: 20px; opacity: 0.6;"></i> Tầng:</span>
                <b><?php echo e($a->floor_number); ?></b>
            </div>
            <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                <span><i class="fas fa-vector-square" style="width: 20px; opacity: 0.6;"></i> Loại:</span>
                <b><?php echo e($a->room_type); ?></b>
            </div>
            
            <div style="margin-top: 15px; padding-top: 10px; border-top: 1px dashed rgba(0,0,0,0.1); display: flex; justify-content: space-between; align-items: center;">
                <span style="font-size: 0.9em;">Giá thuê:</span>
                <b style="font-size: 1.2em; color: <?php echo e($textColor); ?>;"><?php echo number_format($a->rent_price); ?> đ</b>
            </div>
        </div>

        <div style="padding: 10px; background: rgba(255,255,255,0.6); display: flex; gap: 8px;">
            
            <a href="<?php echo URLROOT; ?>/apartments/edit/<?php echo e($a->id); ?>" style="flex: 1; background: white; border: 1px solid <?php echo e($borderColor); ?>; color: <?php echo e($textColor); ?>; padding: 6px; text-align: center; border-radius: 6px; font-size: 0.9em; text-decoration: none; font-weight: 600;" title="Sửa thông tin phòng">
                <i class="fas fa-pen"></i> Sửa
            </a>

            <a href="<?php echo URLROOT; ?>/apartments/dashboard/<?php echo (int)$a->id; ?>" style="background: white; border: 1px solid <?php echo e($borderColor); ?>; color: <?php echo e($textColor); ?>; padding: 6px 10px; text-align: center; border-radius: 6px; font-size: 0.9em; text-decoration: none;" title="Dashboard căn hộ">
                <i class="fas fa-chart-pie"></i>
            </a>

            <?php if($a->status == 'available'): ?>
                <a href="<?php echo URLROOT; ?>/residents/assign/<?php echo e($a->id); ?>" style="flex: 2; background: <?php echo e($borderColor); ?>; color: white; padding: 6px; text-align: center; border-radius: 6px; font-size: 0.9em; text-decoration: none; font-weight: bold; box-shadow: 0 2px 5px rgba(0,0,0,0.1);">
                    <i class="fas fa-user-plus"></i> Thêm Cư Dân
                </a>
            <?php elseif($a->status == 'rented' || $a->status == 'debt'): ?>
                <a href="<?php echo URLROOT; ?>/residents/detail/<?php echo e($a->id); ?>" style="flex: 2; background: <?php echo e($borderColor); ?>; color: white; padding: 6px; text-align: center; border-radius: 6px; font-size: 0.9em; text-decoration: none; font-weight: bold;">
                    <i class="fas fa-file-invoice-dollar"></i> Quản lý & Thu tiền
                </a>
            <?php else: ?>
                <button disabled style="flex: 2; background: #ddd; border: none; color: #999; border-radius: 6px; font-size: 0.9em;">
                    <i class="fas fa-ban"></i> Đang cập nhật
                </button>
            <?php endif; ?>

        </div>
    </div>

<?php endforeach; ?>

        </div>

        <?php if(empty($data['apartments'])): ?>
            <div style="text-align: center; padding: 50px; background: white; border-radius: 10px;">
                <i class="fas fa-box-open" style="font-size: 3em; color: #ccc; margin-bottom: 15px;"></i><br>
                <span style="color: #777;">Tòa nhà này chưa có phòng nào.</span><br>
                <a href="<?php echo URLROOT; ?>/apartments/add_bulk" style="color: #CF4B00; font-weight: bold;">Tạo phòng ngay</a>
            </div>
        <?php endif; ?>

    <?php endif; ?>

</div>

<script>
    document.addEventListener("DOMContentLoaded", function() {
        // Hiệu ứng hover cho card
        const cards = document.querySelectorAll('.room-card');
        cards.forEach(card => {
            card.addEventListener('mouseenter', () => { card.style.transform = 'translateY(-5px)'; card.style.boxShadow = '0 5px 15px rgba(0,0,0,0.1)'; });
            card.addEventListener('mouseleave', () => { card.style.transform = 'translateY(0)'; card.style.boxShadow = '0 2px 8px rgba(0,0,0,0.08)'; });
        });

        // Chức năng tìm kiếm nhanh
        const searchInput = document.getElementById('roomSearch');
        if(searchInput){
            searchInput.addEventListener('keyup', function(e) {
                const term = e.target.value.toLowerCase();
                const items = document.querySelectorAll('.item-room');

                items.forEach(item => {
                    const text = item.innerText.toLowerCase();
                    if(text.includes(term)) {
                        item.style.display = 'flex'; // Grid item mặc định là flex column
                    } else {
                        item.style.display = 'none';
                    }
                });
            });
        }
    });
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>