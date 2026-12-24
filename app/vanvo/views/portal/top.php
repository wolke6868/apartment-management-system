<?php
/** Shared frame of the resident portal. Expects $title and $active. */
$money = function ($amount) { return number_format((float)$amount) . ' đ'; };
$date = function ($value) { return $value ? date('d/m/Y H:i', strtotime($value)) : '—'; };
$monthLabel = function ($month) { return substr($month, 5, 2) . '/' . substr($month, 0, 4); };
$states = ['paid' => 'ĐÃ THANH TOÁN', 'issued' => 'CHƯA THANH TOÁN', 'unverified' => 'CẦN XÁC MINH'];
$menu = [
    'home' => ['/dashboard', 'Tổng quan'],
    'bills' => ['/portal/bills', 'Hóa đơn'],
    'account' => ['/users/profile', 'Tài khoản'],
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e($title); ?></title>
    <link href="<?php echo URLROOT; ?>/public/vendor/quicksand/quicksand.css" rel="stylesheet">
    <link href="<?php echo URLROOT; ?>/public/css/portal.css" rel="stylesheet">
</head>
<body>
    <div class="sidebar">
        <div class="avatar-container">
            <img alt="Ảnh đại diện" src="<?php echo e(MediaStorage::avatarUrl($_SESSION['user_id'] ?? 0, $_SESSION['user_avatar'] ?? null)); ?>"
                 onerror="this.onerror=null;this.src='<?php echo URLROOT; ?>/public/images/avatars/default_user.png'">
        </div>
        <nav class="menu-group">
            <?php foreach ($menu as $key => $item): ?>
            <a href="<?php echo URLROOT; ?><?php echo e($item[0]); ?>" class="menu-btn<?php echo $key === $active ? ' active' : ''; ?>"><?php echo e($item[1]); ?></a>
            <?php endforeach; ?>
        </nav>
        <form class="logout-form" action="<?php echo URLROOT; ?>/users/logout" method="post">
            <?php Csrf::field(); ?>
            <button type="submit" class="menu-btn">Đăng xuất</button>
        </form>
    </div>
    <main class="main-content">
