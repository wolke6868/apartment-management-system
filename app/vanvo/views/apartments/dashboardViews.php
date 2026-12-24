<?php require_once APPROOT . '/views/inc/header.php';
$room = $data['room'];
$quote = $data['quote'];
$head = $quote['resident'];
$meter = $quote['meter'];
$bill = $data['bill'];
$state = BillingService::state($bill);
$stored = in_array($state, ['issued', 'paid'], true) ? BillingService::snapshot($bill) : null;
$items = $state === 'none' ? $quote['items'] : ($stored['items'] ?? null);
$total = $state === 'none' ? $quote['total'] : ($state === 'unverified' ? null : (int)$bill->total_money);
$titles = ['none' => 'Hóa đơn tạm tính (chưa phát hành)', 'issued' => 'Hóa đơn đã phát hành, chưa thu', 'paid' => 'Hóa đơn đã thu', 'unverified' => 'Hóa đơn cần xác minh'];
$money = function ($value) { return $value === null ? '—' : number_format($value) . ' đ'; };
$statuses = ['available' => 'Trống', 'rented' => 'Đang thuê', 'maintenance' => 'Bảo trì', 'debt' => 'Nợ phí'];
?>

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
                <i class="fas fa-door-closed"></i> Phòng <?php echo e($room->full_room_name); ?>
            </h2>
            <span style="color: #888;">Tầng <?php echo e($room->floor_number); ?> - Loại: <?php echo e($room->room_type); ?> - <?php echo e($statuses[$room->status] ?? $room->status); ?></span>
        </div>
        <div>
            <a class="btn-header" style="background: #0d6efd; text-decoration: none;" href="<?php echo URLROOT; ?>/residents/detail/<?php echo (int)$room->id; ?>">
                <i class="fas fa-edit"></i> Chỉ số nước &amp; hóa đơn
            </a>
        </div>
    </div>

    <div class="dashboard-grid">

        <div class="left-col">

            <div class="card-box">
                <div class="card-header">
                    <h4 class="card-title"><i class="fas fa-user-tie"></i> Thông tin Chủ hộ</h4>
                    <a href="<?php echo URLROOT; ?>/residents?building_id=<?php echo e($room->building_id); ?>" style="font-size: 0.9em; text-decoration: none;">Quản lý cư dân</a>
                </div>
                <?php if($head): ?>
                    <div class="stat-row">
                        <span class="stat-label">Họ và tên:</span>
                        <span class="stat-val" style="font-size: 1.2em;"><?php echo e($head->fullname); ?></span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Số điện thoại:</span>
                        <span class="stat-val"><?php echo e($head->phone); ?></span>
                    </div>
                    <div class="stat-row">
                        <span class="stat-label">Số lượng xe:</span>
                        <span class="stat-val"><?php echo e(count($quote['vehicles'])); ?> xe</span>
                    </div>
                <?php else: ?>
                    <div style="text-align: center; color: #999; padding: 20px;">
                        Chưa có thông tin chủ hộ. <br>
                        <a href="<?php echo URLROOT; ?>/residents/assign/<?php echo (int)$room->id; ?>">Thêm cư dân ngay</a>
                    </div>
                <?php endif; ?>
            </div>

            <div class="card-box">
                <div class="card-header">
                    <h4 class="card-title"><i class="fas fa-tint"></i> Chỉ số Nước kỳ <?php echo e(BillingPeriod::label($data['period'])); ?></h4>
                </div>
                <div class="stat-row"><span class="stat-label">Chỉ số cũ:</span><span class="stat-val"><?php echo e($meter['opening'] ?? '—'); ?></span></div>
                <div class="stat-row"><span class="stat-label">Chỉ số mới:</span><span class="stat-val"><?php echo e($meter['closing'] ?? '—'); ?></span></div>
                <div class="stat-row"><span class="stat-label">Tiêu thụ:</span><span class="stat-val"><?php echo e($meter['usage'] ?? '—'); ?> m³</span></div>
            </div>

        </div>

        <div class="right-col">

            <div class="card-box" style="border-top: 5px solid #CF4B00;">
                <div class="card-header">
                    <h4 class="card-title"><i class="fas fa-file-invoice-dollar"></i> <?php echo e($titles[$state]); ?></h4>
                </div>
                <table class="bill-table">
                    <?php if($items !== null): foreach(['rent' => 'Tiền phòng', 'water' => 'Nước', 'vehicle' => 'Gửi xe', 'service' => 'Dịch vụ khác', 'management' => 'Phí quản lý'] as $key => $title): ?>
                    <tr>
                        <td><?php echo e($title); ?></td>
                        <td style="text-align: right;"><?php echo e($money($items[$key])); ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                    <tr>
                        <td class="bill-total">TỔNG CỘNG</td>
                        <td class="bill-total" style="text-align: right;"><?php echo e($money($total)); ?></td>
                    </tr>
                </table>
                <?php if($state === 'none' && $quote['problems']): ?>
                    <ul style="color: #c0392b; font-size: 0.85em; padding-left: 18px;">
                        <?php foreach($quote['problems'] as $problem): ?><li><?php echo e($problem); ?></li><?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>

            <div class="card-box">
                <div class="card-header">
                    <h4 class="card-title"><i class="fas fa-concierge-bell"></i> Dịch vụ đã đăng ký</h4>
                </div>
                <ul style="list-style: none; padding: 0; margin: 0; color: #555;">
                    <?php foreach($quote['services'] as $service): ?>
                        <li style="padding: 8px 0; border-bottom: 1px dashed #eee;">
                            <i class="fas fa-check-circle" style="color: #28a745; margin-right: 5px;"></i> <?php echo e($service->name); ?>
                        </li>
                    <?php endforeach; ?>
                    <?php if(!$quote['services']): ?>
                        <li style="padding: 8px 0; color: #999; font-style: italic;">Chưa đăng ký dịch vụ nào.</li>
                    <?php endif; ?>
                </ul>
            </div>

        </div>
    </div>
</div>
<?php require_once APPROOT . '/views/inc/footer.php'; ?>