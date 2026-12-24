<?php
$title = 'Trang chủ Cư dân';
$active = 'home';
require APPROOT . '/views/portal/top.php';

$account = $data['account'];
$profile = $data['profile'];
$roomStatus = ['rented' => 'Đang thuê', 'maintenance' => 'Đang bảo trì'];
$vehicleTypes = ['motorbike' => 'Xe máy', 'car' => 'Ô tô'];

// One card per apartment lived in now, plus owned bills of this period for rooms left since.
$currentByRoom = [];
foreach ($data['current'] as $bill) $currentByRoom[(int)$bill->room_id] = $bill;
$cards = [];
foreach ($data['apartments'] as $room) {
    $cards[] = [$room->building_name, $room->full_room_name, $currentByRoom[(int)$room->id] ?? null];
    unset($currentByRoom[(int)$room->id]);
}
foreach ($currentByRoom as $bill) $cards[] = [$bill->building_name, $bill->full_room_name, $bill];
?>
<section class="card" id="resident-info">
    <h1 class="card-title">Thông tin cư dân</h1>
    <div class="facts">
        <div><span>Họ tên</span><?php echo e($profile->fullname); ?></div>
        <div><span>Email đăng nhập</span><?php echo e($account->email ?: '—'); ?></div>
        <div><span>Số điện thoại</span><?php echo e($account->phone ?: '—'); ?></div>
        <div><span>Hồ sơ cư dân</span>Đã liên kết với tài khoản</div>
    </div>
</section>

<section class="stats">
    <div class="stat">Hóa đơn chưa thanh toán<b id="unpaidCount"><?php echo (int)$data['unpaid_count']; ?></b></div>
    <div class="stat">Tổng tiền chưa thanh toán<b id="outstandingTotal"><?php echo e($money($data['unpaid_total'])); ?></b></div>
    <div class="stat">Phương tiện đã đăng ký<b id="vehicleCount"><?php echo (int)count($data['vehicles']); ?></b></div>
    <div class="stat">Dịch vụ đang sử dụng<b id="serviceCount"><?php echo (int)count($data['services']); ?></b></div>
</section>

<section class="card" id="apartments">
    <h2 class="card-title">Căn hộ của bạn</h2>
    <?php if (!$data['apartments']): ?>
        <p class="empty">Bạn chưa được xếp vào căn hộ nào.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="stack">
        <thead><tr><th>Tòa nhà</th><th>Căn hộ</th><th class="num">Tầng</th><th class="num">Diện tích</th><th>Trạng thái</th></tr></thead>
        <tbody>
        <?php foreach ($data['apartments'] as $room): ?>
            <tr>
                <td data-label="Tòa nhà"><?php echo e($room->building_name); ?></td>
                <td data-label="Căn hộ"><?php echo e($room->full_room_name); ?></td>
                <td data-label="Tầng" class="num"><?php echo (int)$room->floor_number; ?></td>
                <td data-label="Diện tích" class="num"><?php echo e(rtrim(rtrim(number_format((float)$room->area, 2), '0'), '.')); ?> m²</td>
                <td data-label="Trạng thái"><?php echo e($roomStatus[$room->status] ?? 'Đang đứng tên'); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>

<?php foreach ($cards as [$building, $roomName, $bill]): ?>
<section class="bill-card">
    <h2 class="bill-title">Hóa đơn kỳ <?php echo e($monthLabel($data['period'])); ?> — <?php echo e($roomName); ?></h2>
    <p class="muted"><?php echo e($building); ?></p>
    <?php if (!$bill): ?>
        <p><span class="badge badge-none">CHƯA PHÁT HÀNH</span></p>
        <p class="empty">Chưa có hóa đơn phát hành cho bạn trong kỳ này. Đây không phải là một khoản nợ.</p>
    <?php else: ?>
        <p><span class="badge badge-<?php echo e($bill->state); ?>"><?php echo e($states[$bill->state]); ?></span></p>
        <?php if ($bill->amount !== null): ?>
            <p class="amount current-total"><?php echo e($money($bill->amount)); ?></p>
        <?php else: ?>
            <p class="empty">Số tiền đang chờ Ban quản lý xác minh.</p>
        <?php endif; ?>
        <p><a class="link" href="<?php echo URLROOT; ?>/portal/bill/<?php echo (int)$bill->id; ?>">Xem chi tiết hóa đơn</a></p>
    <?php endif; ?>
</section>
<?php endforeach; ?>

<p class="note">Bản demo không có thanh toán trực tuyến. Vui lòng nộp tiền trực tiếp cho Ban quản lý; trạng thái
    “Đã thanh toán” do Quản trị viên hoặc Quản lý xác nhận.</p>

<section class="card" id="services">
    <h2 class="card-title">Dịch vụ đã đăng ký</h2>
    <?php if (!$data['services']): ?>
        <p class="empty">Bạn chưa đăng ký dịch vụ nào.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="stack">
        <thead><tr><th>Dịch vụ</th><th>Mô tả</th><th class="num">Đơn giá hiện tại</th><th>Đơn vị</th><th>Căn hộ</th><th>Trạng thái</th></tr></thead>
        <tbody>
        <?php foreach ($data['services'] as $service): ?>
            <tr>
                <td data-label="Dịch vụ"><?php echo e($service->name); ?></td>
                <td data-label="Mô tả"><?php echo e($service->description ?: '—'); ?></td>
                <td data-label="Đơn giá hiện tại" class="num"><?php echo e($money($service->price)); ?></td>
                <td data-label="Đơn vị"><?php echo e($service->unit); ?></td>
                <td data-label="Căn hộ"><?php echo e($service->full_room_name); ?></td>
                <td data-label="Trạng thái">Đã đăng ký</td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    <p class="muted">Để đăng ký hoặc hủy dịch vụ, vui lòng liên hệ Ban quản lý.</p>
</section>

<section class="card" id="vehicles">
    <h2 class="card-title">Phương tiện của bạn</h2>
    <?php if (!$data['vehicles']): ?>
        <p class="empty">Bạn chưa đăng ký phương tiện nào.</p>
    <?php else: ?>
    <div class="table-wrap"><table class="stack">
        <thead><tr><th>Loại xe</th><th>Biển số</th><th>Nhãn hiệu</th><th>Tòa nhà</th><th>Hầm xe</th></tr></thead>
        <tbody>
        <?php foreach ($data['vehicles'] as $vehicle): ?>
            <tr>
                <td data-label="Loại xe"><?php echo e($vehicleTypes[$vehicle->vehicle_type] ?? $vehicle->vehicle_type); ?></td>
                <td data-label="Biển số"><?php echo e($vehicle->license_plate); ?></td>
                <td data-label="Nhãn hiệu"><?php echo e($vehicle->brand ?: '—'); ?></td>
                <td data-label="Tòa nhà"><?php echo e($vehicle->building_name); ?></td>
                <td data-label="Hầm xe"><?php echo e($vehicle->basement_name ?: 'Chưa xếp hầm'); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
    <p class="muted">Để đăng ký hoặc hủy xe, vui lòng liên hệ Ban quản lý.</p>
</section>
<?php require APPROOT . '/views/portal/bottom.php'; ?>
