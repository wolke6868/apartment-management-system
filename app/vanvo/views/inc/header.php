<!DOCTYPE html>
<html lang="vi">
<head>
    <script src="<?php echo URLROOT; ?>/public/vendor/sweetalert2/sweetalert2.all.min.js"></script>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo e(isset($data['title']) ? $data['title'] : SITENAME); ?></title>
    
    <link href="<?php echo URLROOT; ?>/public/vendor/quicksand/quicksand.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo URLROOT; ?>/public/vendor/fontawesome/css/all.min.css">
    
    <link rel="stylesheet" href="<?php echo URLROOT; ?>/public/css/style.css">
</head>
<body>

<header class="main-header">
    <div class="nav-container">
        <a href="<?php echo URLROOT; ?>/dashboard" class="logo">
            <i class="fas fa-building"></i> APARTMENT
        </a>

        <nav class="nav-links">
            <?php if(isset($_SESSION['user_id'])): ?>
                
                <a href="<?php echo URLROOT; ?>/dashboard">
                    <i class="fas fa-tachometer-alt"></i> Dashboard
                </a>

                <?php 
                $role = isset($_SESSION['role']) ? strtolower($_SESSION['role']) : '';
                if ($role == 'admin' || $role == 'super_admin'): 
                ?>
                    
                    <a href="<?php echo URLROOT; ?>/buildings">
                        <i class="fas fa-city"></i> Tòa nhà
                    </a>
                    
                    <a href="<?php echo URLROOT; ?>/managers">
                        <i class="fas fa-user-tie"></i> Nhân sự
                    </a>

                <?php endif; ?>

                <?php if ($role != 'resident'): ?>
                    <a href="<?php echo URLROOT; ?>/apartments">
                        <i class="fas fa-door-open"></i> Căn hộ
                    </a>
                <?php endif; ?>

                <div class="user-info">
                    <span style="margin-right: 15px;">
                        Xin chào, <b><?php echo e($_SESSION['user_name']); ?></b>
                    </span>
                    <form action="<?php echo URLROOT; ?>/users/logout" method="post" style="display:inline; margin:0;">
                        <?php Csrf::field(); ?>
                        <button type="submit" title="Đăng xuất" style="color:#FFEBEE; background:none; border:none; padding:0; width:auto; cursor:pointer;">
                            <i class="fas fa-sign-out-alt"></i>
                        </button>
                    </form>
                </div>

            <?php else: ?>
                <a href="<?php echo URLROOT; ?>/users/login">Đăng nhập</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<div class="container-main">