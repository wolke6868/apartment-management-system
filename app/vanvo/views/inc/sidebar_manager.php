<?php
    // 1. LOGIC LẤY ID TÒA NHÀ TỪ URL
    // Nếu trên thanh địa chỉ có ?building_id=..., ta sẽ giữ lại nó để gắn vào các link khác
    $current_bid = Auth::id($_GET['building_id'] ?? null) ?? '';
    
    // Tạo chuỗi query để gắn vào link (Ví dụ: ?building_id=5)
    $query_params = $current_bid ? '?building_id=' . $current_bid : '';
?>

<style>
    .sidebar { width: 280px; background-color: #7994a0; display: flex; flex-direction: column; align-items: center; padding: 40px 20px; color: white; flex-shrink: 0; height: 100vh; position: sticky; top: 0; }
    .avatar-container { width: 100px; height: 100px; border-radius: 50%; background: white; overflow: hidden; margin-bottom: 30px; border: 3px solid rgba(255,255,255,0.3); }
    .avatar-container img { width: 100%; height: 100%; object-fit: cover; }
    .menu-group { width: 100%; display: flex; flex-direction: column; gap: 15px; }
    .menu-btn { background: white; color: #5d7580; border: none; padding: 10px 20px; border-radius: 25px; font-weight: 600; text-align: center; text-decoration: none; transition: transform 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.1); display: block; }
    .menu-btn:hover { transform: translateY(-2px); background: #f0f0f0; }
    .menu-btn.active { background: #d35400; color: white; box-shadow: 0 4px 10px rgba(211, 84, 0, 0.4); }
    .menu-btn.disabled { background: #cfd8dc; color: #90a4ae; cursor: not-allowed; pointer-events: none; }
    .logout-btn { margin-top: auto; background: white; color: #5d7580; }
    .logout-btn:hover { background: #fee; color: #c0392b; }
    
    /* Label nhỏ để phân biệt */
    .menu-label { font-size: 0.75rem; color: #e0e0e0; margin-top: 15px; margin-bottom: 5px; text-transform: uppercase; letter-spacing: 1px; width: 100%; text-align: left; padding-left: 10px; }
</style>

<div class="sidebar">
    <div class="avatar-container">
        <img src="<?php echo e(MediaStorage::avatarUrl($_SESSION['user_id'] ?? 0, $_SESSION['user_avatar'] ?? null)); ?>" 
             onerror="this.onerror=null;this.src='<?php echo URLROOT; ?>/public/images/avatars/default_user.png'">
    </div>

    <div class="menu-group">
        
        <a href="<?php echo URLROOT; ?>/dashboard" 
           class="menu-btn <?php echo (isset($active) && $active == 'dashboard') ? 'active' : ''; ?>">
           <i class="fas fa-th-large"></i> Trang chủ
        </a>

        <a href="<?php echo URLROOT; ?>/users/profile" 
           class="menu-btn <?php echo (isset($active) && $active == 'profile') ? 'active' : ''; ?>">
           <i class="fas fa-user-circle"></i> Tài khoản
        </a>

        <?php if(!empty($current_bid)): ?>
            
            <div class="menu-label">Quản lý Tòa nhà</div>

            <a href="<?php echo URLROOT; ?>/apartments<?php echo e($query_params); ?>" 
               class="menu-btn <?php echo (isset($active) && $active == 'apartments') ? 'active' : ''; ?>">
               <i class="fas fa-door-open"></i> Danh sách Phòng
            </a>

            <a href="<?php echo URLROOT; ?>/residents<?php echo e($query_params); ?>" 
               class="menu-btn <?php echo (isset($active) && $active == 'residents') ? 'active' : ''; ?>">
               <i class="fas fa-users"></i> Cư dân
            </a>

            <a href="<?php echo URLROOT; ?>/services<?php echo e($query_params); ?>" 
               class="menu-btn <?php echo (isset($active) && $active == 'services') ? 'active' : ''; ?>">
               Dịch vụ
            </a>

            <a href="<?php echo URLROOT; ?>/apartments/basement<?php echo e($query_params); ?>" 
               class="menu-btn <?php echo (isset($active) && $active == 'basement') ? 'active' : ''; ?>">
               Hầm xe
            </a>

            <?php else: ?>
            <div style="text-align: center; color: #fff; margin-top: 20px; font-size: 0.9em; background: rgba(0,0,0,0.1); padding: 10px; border-radius: 10px;">
                <i class="fas fa-arrow-up"></i><br>
                Vui lòng chọn Tòa nhà<br>từ Trang chủ để quản lý.
            </div>
        <?php endif; ?>

    </div>

    <form action="<?php echo URLROOT; ?>/users/logout" method="post" style="margin-top:auto; width:100%;">
        <?php Csrf::field(); ?>
        <button type="submit" class="menu-btn logout-btn" style="width:100%; border:none; cursor:pointer;">
            <i class="fas fa-sign-out-alt"></i> Đăng xuất
        </button>
    </form>
</div>