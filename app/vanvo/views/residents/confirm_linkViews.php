<?php require_once APPROOT . '/views/inc/header.php'; ?>
<div class="wrapper">
    <h2>Hồ sơ cư dân đã tồn tại</h2>
    <p>Số điện thoại này thuộc hồ sơ <strong><?php echo htmlspecialchars($data['resident']->fullname); ?></strong>.
       Trùng số điện thoại không chứng minh cùng một người: hãy xác minh trước khi liên kết vào tòa nhà
       <strong><?php echo htmlspecialchars($data['building']->name); ?></strong>. Thông tin vừa nhập sẽ không được lưu.</p>
    <form action="<?php echo URLROOT; ?>/residents/link_building" method="post">
        <?php Csrf::field(); ?>
        <input type="hidden" name="resident_id" value="<?php echo (int)$data['resident']->id; ?>">
        <input type="hidden" name="building_id" value="<?php echo (int)$data['building']->id; ?>">
        <input type="hidden" name="apartment_id" value="<?php echo e($data['apartment_id'] ? (int)$data['apartment_id'] : ''); ?>">
        <button type="submit">Liên kết hồ sơ này</button>
    </form>
    <p><a href="<?php echo URLROOT; ?>/residents?building_id=<?php echo (int)$data['building']->id; ?>">Hủy</a></p>
</div>
<?php require_once APPROOT . '/views/inc/footer.php'; ?>
