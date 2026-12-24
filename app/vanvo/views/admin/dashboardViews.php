
<?php require_once APPROOT . '/views/inc/header.php'; ?>

<div class="wrapper main-page" style="width: 100%; max-width: 1200px;">
    <h2><i class="fas fa-tachometer-alt"></i> Bảng Điều Khiển Admin</h2>
    
    <p style="text-align: center; color: #5C4033; margin-bottom: 40px; font-size: 1.1em;">
        Chào mừng <b><?php echo e($_SESSION['user_name']); ?></b> đã quay trở lại hệ thống!
    </p>
    
    <div class="product-grid" style="display: flex; justify-content: center; align-items: stretch; gap: 20px;">

        <div class="product-card" style="flex: 1; max-width: 320px;">
            <div style="height: 140px; display: flex; align-items: center; justify-content: center; background: #FFF8E1; border-bottom: 1px solid #eee;">
                <i class="fas fa-city" style="font-size: 4em; color: #CF4B00;"></i>
            </div>
            
            <div class="card-body" style="text-align: center; padding: 15px;">
                <h3 class="card-title" style="font-size: 1.3em; color: #CF4B00; margin-bottom: 10px;">Quản lý Tòa nhà</h3>
                <p class="card-text" style="font-weight: 500; font-size: 0.9em;">Thiết lập danh sách tòa nhà, số tầng, hầm và cấu trúc phòng.</p>
            </div>

            <div class="card-footer" style="background: white; border-top: none; padding-bottom: 20px;">
                <a href="<?php echo URLROOT; ?>/buildings" class="btn-buy" style="border-radius: 20px; padding: 8px 0;">
                    <i class="fas fa-arrow-right"></i> Truy cập
                </a>
            </div>
        </div>

        <div class="product-card" style="flex: 1; max-width: 320px;">
            <div style="height: 140px; display: flex; align-items: center; justify-content: center; background: #E0F2F1; border-bottom: 1px solid #eee;">
                <i class="fas fa-door-open" style="font-size: 4em; color: #00897B;"></i>
            </div>
            
            <div class="card-body" style="text-align: center; padding: 15px;">
                <h3 class="card-title" style="font-size: 1.3em; color: #00897B; margin-bottom: 10px;">Quản lý Căn hộ</h3>
                <p class="card-text" style="font-weight: 500; font-size: 0.9em;">Quản lý danh sách phòng, giá thuê, trạng thái và tạo phòng hàng loạt.</p>
            </div>

            <div class="card-footer" style="background: white; border-top: none; padding-bottom: 20px;">
                <a href="<?php echo URLROOT; ?>/apartments" class="btn-buy" style="background-color: #00897B; border-radius: 20px; padding: 8px 0;">
                    <i class="fas fa-arrow-right"></i> Truy cập
                </a>
            </div>
        </div>

        <div class="product-card" style="flex: 1; max-width: 320px;">
            <div style="height: 140px; display: flex; align-items: center; justify-content: center; background: #EFEBE9; border-bottom: 1px solid #eee;">
                <i class="fas fa-user-tie" style="font-size: 4em; color: #5C4033;"></i>
            </div>

            <div class="card-body" style="text-align: center; padding: 15px;">
                <h3 class="card-title" style="font-size: 1.3em; color: #5C4033; margin-bottom: 10px;">Quản lý Nhân sự</h3>
                <p class="card-text" style="font-weight: 500; font-size: 0.9em;">Cấp tài khoản Manager, phân công quản lý và Import dữ liệu.</p>
            </div>

            <div class="card-footer" style="background: white; border-top: none; padding-bottom: 20px;">
                <a href="<?php echo URLROOT; ?>/managers" class="btn-buy" style="background-color: #5C4033; border-radius: 20px; padding: 8px 0;">
                    <i class="fas fa-arrow-right"></i> Truy cập
                </a>
            </div>
        </div>

    </div>
</div>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>