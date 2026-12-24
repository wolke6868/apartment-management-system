<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đổi mật khẩu</title>
    <link rel="stylesheet" href="<?php echo URLROOT; ?>/public/css/style.css">
</head>
<body>
<div class="wrapper">
    <h2>ĐỔI MẬT KHẨU</h2>
    <p>Bạn đang dùng mật khẩu tạm thời hoặc mật khẩu cũ. Hãy đặt mật khẩu mới để tiếp tục.</p>
    <?php flash('msg_flash'); ?>
    <form action="<?php echo URLROOT; ?>/users/change_password" method="post">
        <?php Csrf::field(); ?>
        <div class="form-group">
            <label for="current_password">Mật khẩu hiện tại</label>
            <input type="password" name="current_password" id="current_password" autocomplete="current-password" required>
        </div>
        <div class="form-group">
            <label for="new_password">Mật khẩu mới (ít nhất <?php echo PasswordHelper::MIN_LENGTH; ?> ký tự, có thể là một câu dài)</label>
            <input type="password" name="new_password" id="new_password" autocomplete="new-password" required>
        </div>
        <div class="form-group">
            <label for="confirm_password">Xác nhận mật khẩu mới</label>
            <input type="password" name="confirm_password" id="confirm_password" autocomplete="new-password" required>
        </div>
        <button type="submit">Cập nhật mật khẩu</button>
    </form>
    <form action="<?php echo URLROOT; ?>/users/logout" method="post" style="margin-top: 15px;">
        <?php Csrf::field(); ?>
        <button type="submit">Đăng xuất</button>
    </form>
</div>
</body>
</html>
