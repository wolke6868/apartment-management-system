<?php
$title = 'Tài khoản chưa được liên kết';
$active = 'home';
require APPROOT . '/views/portal/top.php';
?>
<section class="card">
    <h1 class="card-title">Tài khoản chưa được liên kết</h1>
    <p>Tài khoản của bạn chưa gắn với hồ sơ cư dân nên chưa xem được dữ liệu căn hộ.
       Vui lòng liên hệ Ban quản trị để được xác minh và xử lý.</p>
    <p><a class="link" href="<?php echo URLROOT; ?>/users/profile">Tài khoản của tôi</a></p>
</section>
<?php require APPROOT . '/views/portal/bottom.php'; ?>
