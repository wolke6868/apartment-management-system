<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mật khẩu tạm thời</title>
    <style>
        body { font-family: sans-serif; max-width: 760px; margin: 40px auto; padding: 0 20px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #ccc; padding: 8px; text-align: left; }
        code { font-size: 1.1em; }
    </style>
</head>
<body>
    <h2>Mật khẩu tạm thời — chỉ hiển thị MỘT lần</h2>
    <p>Chuyển trực tiếp cho đúng người dùng (không gửi qua kênh công khai). Mật khẩu hết hạn sau
       <?php echo (int)TEMP_PASSWORD_HOURS; ?> giờ và phải được đổi ở lần đăng nhập đầu tiên.
       Sau khi rời trang này không thể xem lại; nếu mất, hãy cấp mật khẩu mới.</p>
    <?php if (!empty($data['note'])): ?><p><strong><?php echo htmlspecialchars($data['note']); ?></strong></p><?php endif; ?>
    <table>
        <tr><th>Họ tên</th><th>Email đăng nhập</th><th>Mật khẩu tạm thời</th></tr>
        <?php foreach ($data['accounts'] as $account): ?>
        <tr>
            <td><?php echo htmlspecialchars($account['fullname']); ?></td>
            <td><?php echo htmlspecialchars($account['email']); ?></td>
            <td><code class="temp-password"><?php echo htmlspecialchars($account['password']); ?></code></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <p><a href="<?php echo htmlspecialchars($data['back']); ?>">Quay lại</a></p>
</body>
</html>
