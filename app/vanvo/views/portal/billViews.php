<?php
$title = 'Chi tiết hóa đơn';
$active = 'bills';
require APPROOT . '/views/portal/top.php';
$bill = $data['bill'];
$labels = ['rent' => 'Tiền thuê phòng', 'water' => 'Tiền nước', 'vehicle' => 'Phí gửi xe', 'service' => 'Dịch vụ', 'management' => 'Phí quản lý'];
$water = $bill->details['water'] ?? [];
?>
<section class="bill-card" id="bill-detail">
    <h1 class="bill-title">Hóa đơn kỳ <?php echo e($monthLabel($bill->month)); ?> — <?php echo e($bill->full_room_name); ?></h1>
    <p class="muted"><?php echo e($bill->building_name); ?></p>
    <p><span class="badge badge-<?php echo e($bill->state); ?>"><?php echo e($states[$bill->state]); ?></span></p>
    <div class="facts">
        <div><span>Ngày phát hành</span><?php echo e($date($bill->issued_at)); ?></div>
        <div><span>Ngày thanh toán</span><?php echo e($date($bill->paid_at)); ?></div>
    </div>
    <?php if ($bill->amount === null): ?>
        <p class="empty">Số liệu của hóa đơn này đang chờ Ban quản lý xác minh.</p>
    <?php else: ?>
        <?php if ($bill->details): ?>
        <div class="table-wrap"><table id="bill-items">
            <thead><tr><th>Khoản phí</th><th class="num">Số tiền</th></tr></thead>
            <tbody>
            <?php foreach ($labels as $item => $label): ?>
                <tr data-item="<?php echo e($item); ?>"><td><?php echo e($label); ?></td><td class="num"><?php echo e($money($bill->details['items'][$item])); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php if (isset($water['opening'], $water['closing'])): ?>
            <p class="muted">Chỉ số nước: <?php echo (int)$water['opening']; ?> → <?php echo (int)$water['closing']; ?> m³
            <?php foreach (($water['lines'] ?? []) as $line): ?>
                <br><?php echo e($line['name']); ?>: <?php echo (int)$line['vol']; ?> m³ × <?php echo e($money($line['price'])); ?> = <?php echo e($money($line['total'])); ?>
            <?php endforeach; ?>
            </p>
        <?php endif; ?>
        <?php else: ?>
            <p class="empty">Hóa đơn này không lưu chi tiết từng khoản.</p>
        <?php endif; ?>
        <p class="muted">Tổng cộng</p>
        <p class="amount" id="billTotal"><?php echo e($money($bill->amount)); ?></p>
    <?php endif; ?>
    <p><a class="link" href="<?php echo URLROOT; ?>/portal/bills">← Lịch sử hóa đơn</a></p>
</section>
<?php require APPROOT . '/views/portal/bottom.php'; ?>
