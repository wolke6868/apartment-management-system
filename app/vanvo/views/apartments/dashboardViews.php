<?php require_once APPROOT . '/views/inc/header.php'; ?>

<style>
    /* Layout Dashboard */
    .dashboard-grid {
        display: grid; grid-template-columns: 2fr 1fr; gap: 20px;
    }
    .card-box {
        background: white; border-radius: 12px; padding: 25px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05); border: 1px solid #f0f0f0;
        margin-bottom: 20px;
    }
    .card-header {
        display: flex; justify-content: space-between; align-items: center;
        border-bottom: 1px solid #eee; padding-bottom: 15px; margin-bottom: 20px;
    }
    .card-title { font-weight: bold; color: #333; font-size: 1.1em; margin: 0; }
    
    /* Info Stats */
    .stat-row { display: flex; justify-content: space-between; margin-bottom: 15px; font-size: 0.95em; }
    .stat-label { color: #666; }
    .stat-val { font-weight: bold; color: #333; }
    
    /* Utility Bars */
    .util-item { margin-bottom: 20px; }
    .progress-track { background: #eee; height: 10px; border-radius: 5px; overflow: hidden; margin-top: 8px; }
    .progress-bar { height: 100%; transition: width 0.5s; }
    .bg-elec { background: #ffc107; } /* Vàng cho điện */
    .bg-water { background: #0dcaf0; } /* Xanh cho nước */

    /* Bill Table */
    .bill-table { width: 100%; border-collapse: collapse; }
    .bill-table td { padding: 12px 0; border-bottom: 1px solid #f9f9f9; }
    .bill-total { font-size: 1.2em; color: #CF4B00; font-weight: bold; border-top: 2px solid #eee; }

    @media (max-width: 768px) { .dashboard-grid { grid-template-columns: 1fr; } }
</style>

<div class="wrapper main-page">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['room']->building_id); ?>" style="color: #666; text-decoration: none; font-weight: 600;">
            <i class="fas fa-arrow-left"></i> Quay lại sơ đồ
        </a>
    </div>

    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px;">
        <div>
            <h2 style="color: #CF4B00; margin: 0;">
                <i class="fas fa-door-closed"></i> Phòng <?php echo e($data['room']->name); ?>
            </h2>
            <span style="color: #888;">Tầng <?php echo e($data['room']->floor); ?> - Loại: <?php echo e($data['room']->type); ?></span>
        </div>
        <div>
            <button class="btn-header" style="background: #0d6efd;" onclick="alert('Tính năng nhập liệu đang phát triển')">
                <i class="fas fa-edit"></i> Nhập Điện/Nước
            </button>
        </div>
    </div>

    <div class="dashboard-grid">
        
        <div class="left-col">
            
            <div class="card-box">
                <div class="card-header">
                    <h4 class="card-title"><i class="fas fa-user-tie"></i> Thông tin Chủ hộ</h4>
                    <a href="<?php echo URLROOT; ?>/residents?building_id=<?php echo e($data['room']->building_id); ?>" style="font-size: 0.9em; text-decoration: none;">Quản lý cư dân</a>
                </div>
                <?php if($data['head']): ?>
                    <div class="stat-row">
                        <span class="stat-label">Họ và tên:</span>
                        <span class="stat-val" style="font-size: 1.2em;"><?php echo e($data['head']->fullname); ?></span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Số điện thoại:</span>
                        <span class="stat-val"><?php echo e($data['head']->phone); ?></span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Tổng thành viên:</span>
                        <span class="stat-val"><?php echo e($data['residents_count']); ?> người</span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Số lượng xe:</span>
                        <span class="stat-val"><?php echo e($data['vehicle_count']); ?> xe</span>
                    </div>
                <?php else: ?>
                    <div style="text-align: center; color: #999; padding: 20px;">
                        Chưa có thông tin chủ hộ. <br>
                        <a href="<?php echo URLROOT; ?>/residents/assign/<?php echo e($data['room']->id); ?>">Thêm cư dân ngay</a>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card-box">
                <div class="card-header">
                    <h4 class="card-title"><i class="fas fa-bolt"></i> Chỉ số Điện & Nước (Tháng này)</h4>
                    <span style="font-size: 0.8em; background: #eee; padding: 4px 8px; border-radius: 4px;">Tự động chốt: 30/tháng</span>
                </div>
                
                <div class="util-item">
                    <div style="display: flex; justify-content: space-between;">
                        <strong><i class="fas fa-plug" style="color: #ffc107;"></i> Điện năng tiêu thụ</strong>
                        <span><?php echo number_format($data['usage']['elec']); ?> kWh</span>
                    </div>
                    <div class="progress-track">
                        <div class="progress-bar bg-elec" style="width: <?php echo e(min(($data['usage']['elec']/300)*100, 100)); ?>%;"></div>
                    </div>
                    <small style="color: #999;">Chỉ số cũ: <?php echo e($data['utilities']->elec_old ?? 0); ?> - Mới: <?php echo e($data['utilities']->elec_new ?? 0); ?></small>
                </div>

                <div class="util-item">
                    <div style="display: flex; justify-content: space-between;">
                        <strong><i class="fas fa-tint" style="color: #0dcaf0;"></i> Nước sinh hoạt</strong>
                        <span><?php echo number_format($data['usage']['water']); ?> m³</span>
                    </div>
                    <div class="progress-track">
                        <div class="progress-bar bg-water" style="width: <?php echo e(min(($data['usage']['water']/30)*100, 100)); ?>%;"></div>
                    </div>
                    <small style="color: #999;">Chỉ số cũ: <?php echo e($data['utilities']->water_old ?? 0); ?> - Mới: <?php echo e($data['utilities']->water_new ?? 0); ?></small>
                </div>
            </div>

        </div>

        <div class="right-col">
            
            <div class="card-box" style="border-top: 5px solid #CF4B00;">
                <div class="card-header">
                    <h4 class="card-title"><i class="fas fa-file-invoice-dollar"></i> Hóa đơn tạm tính</h4>
                </div>
                <table class="bill-table">
                    <tr>
                        <td>Tiền phòng</td>
                        <td style="text-align: right;"><?php echo number_format($data['bill']['rent']); ?></td>
                    </tr>
                    <tr>
                        <td>Điện</td>
                        <td style="text-align: right;"><?php echo number_format($data['bill']['elec']); ?></td>
                    </tr>
                    <tr>
                        <td>Nước</td>
                        <td style="text-align: right;"><?php echo number_format($data['bill']['water']); ?></td>
                    </tr>
                    <tr>
                        <td>Gửi xe</td>
                        <td style="text-align: right;"><?php echo number_format($data['bill']['vehicle']); ?></td>
                    </tr>
                    <tr>
                        <td>Dịch vụ khác</td>
                        <td style="text-align: right;">0</td>
                    </tr>
                    <tr>
                        <td class="bill-total">TỔNG CỘNG</td>
                        <td class="bill-total" style="text-align: right;">
                            <?php echo number_format($data['bill']['total']); ?> đ
                        </td>
                    </tr>
                </table>
                <button style="width: 100%; margin-top: 15px; padding: 10px; background: #CF4B00; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer;">
                    <i class="fas fa-paper-plane"></i> Xuất & Gửi Hóa Đơn
                </button>
            </div>

            <div class="card-box">
                <div class="card-header">
                    <h4 class="card-title"><i class="fas fa-concierge-bell"></i> Dịch vụ</h4>
                    <i class="fas fa-plus-circle" style="color: #28a745; cursor: pointer;"></i>
                </div>
                <ul style="list-style: none; padding: 0; margin: 0; color: #555;">
                    <li style="padding: 8px 0; border-bottom: 1px dashed #eee;">
                        <i class="fas fa-check-circle" style="color: #28a745; margin-right: 5px;"></i> Vệ sinh hành lang
                    </li>
                    <li style="padding: 8px 0; border-bottom: 1px dashed #eee;">
                        <i class="fas fa-check-circle" style="color: #28a745; margin-right: 5px;"></i> Internet (Gói Basic)
                    </li>
                    <li style="padding: 8px 0; color: #999; font-style: italic;">
                        Chưa đăng ký thêm dịch vụ nào.
                    </li>
                </ul>
            </div>

        </div>
    </div>
</div>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>