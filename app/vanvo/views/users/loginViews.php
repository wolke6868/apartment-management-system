<?php require_once APPROOT . '/views/inc/header.php'; ?>

<div class="wrapper">
    <h2>ĐĂNG NHẬP</h2>

    <?php if(!empty($data['email_err']) || !empty($data['password_err']) || !empty($data['login_err'])): ?>
        <div style="background: rgba(255,255,255,0.5); color: #8B0000; padding: 10px; border-radius: 5px; margin-bottom: 20px; text-align: center; border: 1px solid #A08358;">
            <i class="fas fa-exclamation-circle"></i> <?php echo e($data['login_err'] ?: 'Thông tin đăng nhập chưa đúng'); ?>
        </div>
    <?php endif; ?>
    
    <form action="<?php echo URLROOT; ?>/users/login" method="post">
        <?php Csrf::field(); ?>

        <div class="form-group">
            <label for="email"><i class="fas fa-envelope"></i> Email / Tài khoản</label>
            <input type="text" name="email" id="email" value="<?php echo htmlspecialchars($data['email'], ENT_QUOTES, 'UTF-8'); ?>" 
                   placeholder="Nhập email của bạn..."
                   class="<?php echo (!empty($data['email_err'])) ? 'is-invalid' : ''; ?>">
            <span style="color:#8B0000; font-size:0.85em; margin-top: 5px; display:block;">
                <?php echo e($data['email_err']); ?>
            </span>
        </div>

        <div class="form-group">
            <label for="password"><i class="fas fa-lock"></i> Mật khẩu</label>
            <div style="position: relative;">
                <input type="password" name="password" id="password" autocomplete="current-password"
                       placeholder="Nhập mật khẩu..." style="padding-right: 40px;">
                <i class="fas fa-eye" id="togglePassword" 
                   style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); cursor: pointer; color: #A08358;"></i>
            </div>
            <span style="color:#8B0000; font-size:0.85em; margin-top: 5px; display:block;">
                <?php echo e($data['password_err']); ?>
            </span>
        </div>

       <div class="form-group" style="margin-top: 30px; display: flex; justify-content: space-between; gap: 15px;">
            <button type="submit" 
                    style="background-color: #CF4B00; color: white; border: none; 
                           padding: 12px; border-radius: 8px; font-weight: bold; cursor: pointer; 
                           text-align: center; flex: 1; transition: transform 0.2s;">
                <i class="fas fa-sign-in-alt"></i> Đăng Nhập
            </button>
            <!-- <a href="<?php echo URLROOT; ?>/users/register" 
               style="background-color: #FCF6D9; color: #5C4033; border: 1px solid #A08358; 
                      padding: 12px; border-radius: 8px; font-weight: bold; text-decoration: none; 
                      text-align: center; flex: 1; transition: transform 0.2s; display: block;">
               <i class="fas fa-user-plus"></i> Đăng ký
            </a> -->

            
            
        </div>
        
        <!-- <div style="text-align: center; margin-top: 20px; border-top: 1px solid #A08358; padding-top: 15px;">
            <a href="#" style="color: #5C4033; text-decoration: none; font-size: 0.9em;">
                <i class="fas fa-question-circle"></i> Quên mật khẩu?
            </a>
        </div> -->
    </form>
</div>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>