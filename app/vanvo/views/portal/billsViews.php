<?php
$title = 'Lịch sử hóa đơn';
$active = 'bills';
require APPROOT . '/views/portal/top.php';
$filter = $data['filter'];
?>
<section class="card">
    <h1 class="card-title">Lịch sử hóa đơn của bạn</h1>
    <?php if (!$data['has_history']): ?>
        <p class="empty">Bạn chưa có hóa đơn nào.</p>
    <?php else: ?>
    <form class="filters" method="get" action="<?php echo URLROOT; ?>/portal/bills">
        <div><label for="status">Trạng thái</label>
            <select name="status" id="status">
                <option value="">Tất cả</option>
                <option value="unpaid"<?php echo $data['status'] === 'unpaid' ? ' selected' : ''; ?>>Chưa thanh toán</option>
                <option value="paid"<?php echo $data['status'] === 'paid' ? ' selected' : ''; ?>>Đã thanh toán</option>
            </select></div>
        <div><label for="year">Năm</label>
            <select name="year" id="year">
                <option value="">Tất cả</option>
                <?php foreach ($data['years'] as $year): ?>
                <option value="<?php echo e($year); ?>"<?php echo ($filter['year'] ?? '') === (string)$year ? ' selected' : ''; ?>><?php echo e($year); ?></option>
                <?php endforeach; ?>
            </select></div>
        <div><label for="month">Tháng</label>
            <input type="month" name="month" id="month" value="<?php echo e($filter['month'] ?? ''); ?>"></div>
        <div><label for="room">Căn hộ</label>
            <select name="room" id="room">
                <option value="">Tất cả</option>
                <?php foreach ($data['rooms'] as $id => $name): ?>
                <option value="<?php echo (int)$id; ?>"<?php echo ($filter['room'] ?? 0) === $id ? ' selected' : ''; ?>><?php echo e($name); ?></option>
                <?php endforeach; ?>
            </select></div>
        <button type="submit">Lọc</button>
        <a class="link" href="<?php echo URLROOT; ?>/portal/bills">Bỏ lọc</a>
    </form>
    <?php if (!$data['bills']): ?>
        <p class="empty">Không có hóa đơn nào khớp bộ lọc.</p>
    <?php else: ?>
    <div class="table-wrap"><table id="bill-history" class="stack">
        <thead><tr><th>Kỳ</th><th>Căn hộ</th><th class="num">Tổng tiền</th><th>Trạng thái</th><th>Ngày phát hành</th><th>Ngày thanh toán</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($data['bills'] as $bill): ?>
            <tr data-bill="<?php echo (int)$bill->id; ?>">
                <td data-label="Kỳ"><?php echo e($monthLabel($bill->month)); ?></td>
                <td data-label="Căn hộ"><?php echo e($bill->full_room_name); ?></td>
                <td data-label="Tổng tiền" class="num"><?php echo e($bill->amount === null ? '—' : $money($bill->amount)); ?></td>
                <td data-label="Trạng thái"><span class="badge badge-<?php echo e($bill->state); ?>"><?php echo e($states[$bill->state]); ?></span></td>
                <td data-label="Ngày phát hành"><?php echo e($date($bill->issued_at)); ?></td>
                <td data-label="Ngày thanh toán"><?php echo e($date($bill->paid_at)); ?></td>
                <td data-label=""><a class="link" href="<?php echo URLROOT; ?>/portal/bill/<?php echo (int)$bill->id; ?>">Chi tiết</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    <?php endif; ?>
</section>
<?php require APPROOT . '/views/portal/bottom.php'; ?>
