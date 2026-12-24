<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hồ sơ cá nhân</title>
    <link href="<?php echo URLROOT; ?>/public/vendor/quicksand/quicksand.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo URLROOT; ?>/public/vendor/fontawesome/css/all.min.css">
    
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Quicksand', sans-serif; }
        body { background-color: #f5f7fa; display: flex; height: 100vh; overflow: hidden; }

        /* --- SIDEBAR (Giữ nguyên style như Dashboard) --- */
        .sidebar {
            width: 280px;
            background-color: #7994a0;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 40px 20px;
            color: white;
            flex-shrink: 0;
        }
        .avatar-container {
            width: 120px; height: 120px; border-radius: 50%;
            background: white; overflow: hidden; margin-bottom: 40px;
            border: 4px solid rgba(255,255,255,0.3);
        }
        .avatar-container img { width: 100%; height: 100%; object-fit: cover; }
        .menu-group { width: 100%; display: flex; flex-direction: column; gap: 20px; }
        .menu-btn {
            background: white; color: #5d7580; border: none; padding: 12px 20px;
            border-radius: 25px; font-weight: 600; text-align: center; text-decoration: none;
            transition: transform 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .menu-btn:hover { transform: translateY(-2px); background: #f0f0f0; }
        .menu-btn.active { background: #d35400; color: white; } /* Highlight nút đang chọn */
        .logout-btn { margin-top: auto; background: white; color: #5d7580; }

        /* --- MAIN CONTENT (Form chỉnh sửa) --- */
        .main-content { flex: 1; padding: 40px 60px; overflow-y: auto; display: flex; justify-content: center; align-items: center; }
        
        .profile-card {
            background: white; width: 100%; max-width: 600px;
            padding: 40px; border-radius: 15px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.05);
        }
        .profile-header { text-align: center; margin-bottom: 30px; color: #3e5362; }
        
        .form-group { margin-bottom: 20px; }
        .form-label { display: block; margin-bottom: 8px; font-weight: 600; color: #555; }
        .form-control {
            width: 100%; padding: 12px 15px; border-radius: 8px;
            border: 1px solid #ddd; font-size: 1rem;
        }
        .form-control:focus { outline: none; border-color: #7994a0; }
        .form-control[readonly] { background-color: #f9f9f9; color: #888; cursor: not-allowed; }

        .btn-save {
            width: 100%; padding: 15px; background: #7994a0; color: white;
            border: none; border-radius: 8px; font-size: 1.1rem; font-weight: bold;
            cursor: pointer; transition: background 0.3s; margin-top: 10px;
        }
        .btn-save:hover { background: #5d7580; }

        .file-upload-wrapper {
            position: relative; text-align: center; margin-bottom: 20px;
        }
        .preview-img {
            width: 100px; height: 100px; border-radius: 50%; object-fit: cover;
            border: 3px solid #7994a0; margin-bottom: 10px;
        }
        .profile-wrapper {
    display: flex;
    gap: 30px;
    width: 100%;
    max-width: 1100px;
    margin: auto;
}

.profile-wrapper .profile-card {
    flex: 1;
}

/* Responsive */
@media (max-width: 900px) {
    .profile-wrapper {
        flex-direction: column;
    }
}

/* Small screens: the sidebar moves above the form and the page scrolls */
@media (max-width: 800px) {
    body { display: block; height: auto; overflow: auto; }
    .sidebar { width: 100%; padding: 20px; }
    .avatar-container { display: none; }
    .menu-group { flex-direction: row; justify-content: center; }
    .main-content { padding: 15px; }
    .profile-card { padding: 20px; }
}

    </style>
</head>
<body>

    <div class="sidebar">
        <div class="avatar-container">
             <img src="<?php echo e(MediaStorage::avatarUrl($data['user']->id, $data['user']->avatar)); ?>" 
                  onerror="this.onerror=null;this.src='<?php echo URLROOT; ?>/public/images/avatars/default_user.png'">
        </div>

        <div class="menu-group">
            <a href="<?php echo URLROOT; ?>/dashboard" class="menu-btn">Trang chủ</a>
            <a href="<?php echo URLROOT; ?>/users/profile" class="menu-btn active">Tài khoản</a>
           
        </div>

        <form action="<?php echo URLROOT; ?>/users/logout" method="post" style="margin-top:auto; width:100%;">
            <?php Csrf::field(); ?>
            <button type="submit" class="menu-btn logout-btn" style="width:100%; cursor:pointer;">Đăng xuất</button>
        </form>
    </div>

    <div class="main-content">

    <div class="profile-wrapper">

        <!-- ===== CỘT TRÁI: THÔNG TIN CÁ NHÂN ===== -->
        <div class="profile-card">
            <h2 class="profile-header">Thông tin cá nhân</h2>

            <?php flash('msg_flash'); ?>

            <form action="<?php echo URLROOT; ?>/users/profile" method="POST" enctype="multipart/form-data">
                <?php Csrf::field(); ?>

                <div class="file-upload-wrapper">
                    <img src="<?php echo e(MediaStorage::avatarUrl($data['user']->id, $data['user']->avatar)); ?>" 
                         class="preview-img" id="preview"
                         onerror="this.onerror=null;this.src='<?php echo URLROOT; ?>/public/images/avatars/default_user.png'">
                    <br>
                    <label for="avatar" style="cursor: pointer; color: #7994a0; font-weight: 600;">
                        <i class="fas fa-camera"></i> Đổi ảnh đại diện
                    </label>
                    <input type="file" name="avatar" id="avatar" accept=".jpg,.jpeg,.png" style="display:none" onchange="previewImage(event)">
                </div>

                <div class="form-group">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" value="<?php echo e($data['user']->email); ?>" readonly>
                </div>

                <div class="form-group">
                    <label class="form-label">Họ và tên</label>
                    <input type="text" name="fullname" class="form-control" value="<?php echo e($data['user']->fullname); ?>">
                </div>

                <div class="form-group">
                    <label class="form-label">Số điện thoại</label>
                    <input type="text" name="phone" class="form-control" value="<?php echo e($data['user']->phone); ?>">
                </div>

                <button type="submit" class="btn-save">Lưu thông tin</button>
            </form>
        </div>

        <!-- ===== CỘT PHẢI: ĐỔI MẬT KHẨU ===== -->
        <div class="profile-card">
            <h2 class="profile-header">Đổi mật khẩu</h2>

            <form action="<?php echo URLROOT; ?>/users/change_password" method="POST">
                <?php Csrf::field(); ?>
                <div class="form-group" style="position: relative;">
    <label class="form-label">Mật khẩu hiện tại</label>
    <input type="password" name="current_password" id="current_password"
           class="form-control" placeholder="Nhập mật khẩu hiện tại">

    <i class="fas fa-eye toggle-password"
       data-target="current_password"
       style="position: absolute; right: 15px; top: 48px; cursor: pointer; color: #7994a0;">
    </i>
</div>

<div class="form-group" style="position: relative;">
    <label class="form-label">Mật khẩu mới</label>
    <input type="password" name="new_password" id="new_password" class="form-control">
    <i class="fas fa-eye toggle-password"
       data-target="new_password"
       style="position: absolute; right: 15px; top: 48px; cursor: pointer; color: #7994a0;">
    </i>
</div>

<div class="form-group" style="position: relative;">
    <label class="form-label">Xác nhận mật khẩu</label>
    <input type="password" name="confirm_password" id="confirm_password" class="form-control">
    <i class="fas fa-eye toggle-password"
       data-target="confirm_password"
       style="position: absolute; right: 15px; top: 48px; cursor: pointer; color: #7994a0;">
    </i>
</div>


                <button type="submit" class="btn-save">
                    <i class="fas fa-key"></i> Cập nhật mật khẩu
                </button>
            </form>
        </div>

    </div>
</div>


    <script>
        function previewImage(event) {
            var reader = new FileReader();
            reader.onload = function(){
                var output = document.getElementById('preview');
                output.src = reader.result;
            };
            reader.readAsDataURL(event.target.files[0]);
        }
        document.querySelectorAll('.toggle-password').forEach(icon => {
    icon.addEventListener('click', function () {
        const input = document.getElementById(this.dataset.target);

        if (input.type === "password") {
            input.type = "text";
            this.classList.remove("fa-eye");
            this.classList.add("fa-eye-slash");
        } else {
            input.type = "password";
            this.classList.remove("fa-eye-slash");
            this.classList.add("fa-eye");
        }
    });
});
    </script>
</body>
</html>