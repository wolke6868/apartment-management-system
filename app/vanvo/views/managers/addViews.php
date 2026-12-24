<?php require_once APPROOT . '/views/inc/header.php'; ?>
<div class="wrapper main-page" style="max-width: 600px; margin: 0 auto;">
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/managers" style="color: #666;"><i class="fas fa-arrow-left"></i> Quay lại</a>
        <h2 style="color: #CF4B00;">Thêm Manager Mới</h2>
    </div>
    <div style="background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);">
        <form action="<?php echo URLROOT; ?>/managers/add" method="post">
            <?php Csrf::field(); ?>
            <div class="form-group"><label>Họ tên *</label><input type="text" name="fullname" required></div>
            <div class="form-group"><label>SĐT*</label><input type="text" name="phone" required></div>
            <div class="form-group"><label>Email (Login ID) *</label><input type="text" name="email" required></div>
            <div style="margin-top: 15px; font-size: 0.9em; background: #FFF8E1; padding: 10px; border-radius: 5px;">Mật khẩu tạm thời được tạo ngẫu nhiên, chỉ hiển thị một lần sau khi tạo.</div>
            <button type="submit" class="btn-buy" style="margin-top: 20px; width: 100%;">Tạo mới</button>
        </form>
    </div>
</div>
<?php require_once APPROOT . '/views/inc/footer.php'; ?>