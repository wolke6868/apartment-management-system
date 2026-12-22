</div> <footer class="main-footer" style="text-align: center; padding: 20px; margin-top: 30px; border-top: 1px solid #eee; color: #777;">
        <p>&copy; <?php echo date('Y'); ?> Hệ thống Quản lý Chung cư Cao cấp</p>
        <p><a href="#" style="color: #CF4B00;">Trợ giúp</a> | <a href="#" style="color: #CF4B00;">Liên hệ Admin</a></p>
    </footer>

    <div id="globalModal" style="display: none; position: fixed; z-index: 99999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center;">
        <div style="background-color: #fff; padding: 30px; border-radius: 12px; width: 450px; text-align: center; box-shadow: 0 5px 25px rgba(0,0,0,0.2); animation: slideDown 0.3s ease-out;">
            
            <div id="globalIcon" style="font-size: 4em; margin-bottom: 15px;"></div>
            
            <h3 id="globalTitle" style="color: #333; margin-top: 0;">Thông báo</h3>
            
            <div id="globalMsg" style="color: #555; font-size: 1.1em; margin-bottom: 25px; line-height: 1.6; text-align: left; background: #f9f9f9; padding: 15px; border-radius: 8px;"></div>
            
            <button onclick="closeGlobalModal()" style="padding: 10px 30px; background: #CF4B00; color: white; border: none; border-radius: 20px; cursor: pointer; font-weight: bold;">Đã hiểu</button>
        </div>
    </div>

    <script>
        // --- HÀM ĐÓNG MODAL ---
        function closeGlobalModal() {
            document.getElementById('globalModal').style.display = 'none';
        }

        // --- 1. SCRIPT XEM MẬT KHẨU ---
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');
        if (togglePassword && password) {
            togglePassword.addEventListener('click', function (e) {
                const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
                password.setAttribute('type', type);
                this.classList.toggle('fa-eye');
                this.classList.toggle('fa-eye-slash');
            });
        }

        // --- 2. SCRIPT XÁC NHẬN XÓA ---
        document.querySelectorAll('.delete-form').forEach(form => {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        title: 'Bạn chắc chắn chứ?',
                        text: "Dữ liệu sẽ bị xóa vĩnh viễn!",
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonColor: '#d33',
                        cancelButtonColor: '#3085d6',
                        confirmButtonText: 'Xóa ngay',
                        cancelButtonText: 'Hủy bỏ'
                    }).then((result) => {
                        if (result.isConfirmed) form.submit();
                    })
                } else {
                    if(confirm("Cảnh báo: Bạn có chắc chắn muốn xóa?")) form.submit();
                }
            });
        });
    </script>

    <?php if(isset($_SESSION['msg_flash'])) : ?>
    <script>
        document.addEventListener("DOMContentLoaded", function() {
            // Lấy dữ liệu từ PHP
            var msg = `<?php echo $_SESSION['msg_flash']; ?>`; 
            
            // Lấy type từ PHP, mặc định là success
            // Lưu ý: Kiểm tra cả 2 biến 'msg_flash_class' và 'msg_flash_type' để chắc chắn bắt được
            var type = "<?php echo isset($_SESSION['msg_flash_class']) ? $_SESSION['msg_flash_class'] : (isset($_SESSION['msg_flash_type']) ? $_SESSION['msg_flash_type'] : 'success'); ?>";

            // --- [QUAN TRỌNG] ĐOẠN CODE MỚI THÊM VÀO ---
            // Tự động kiểm tra nội dung tin nhắn. Nếu có chữ "Lỗi" -> Ép kiểu thành error
            var lowerMsg = msg.toLowerCase();
            if (lowerMsg.includes('lỗi') || lowerMsg.includes('thất bại') || lowerMsg.includes('error') || lowerMsg.includes('không thể')) {
                type = 'error';
            }
            // ------------------------------------------------

            var modal = document.getElementById('globalModal');
            var icon = document.getElementById('globalIcon');
            var title = document.getElementById('globalTitle');
            var msgDiv = document.getElementById('globalMsg');

            // Cấu hình giao diện theo loại tin nhắn
            if (type === 'error' || type === 'danger') {
                icon.innerHTML = '<i class="fas fa-times-circle" style="color: #dc3545;"></i>';
                title.innerText = 'Thất bại!';
                title.style.color = '#dc3545';
            } else if (type === 'warning') {
                icon.innerHTML = '<i class="fas fa-exclamation-circle" style="color: #ffc107;"></i>';
                title.innerText = 'Cảnh báo!';
                title.style.color = '#ffc107';
            } else {
                icon.innerHTML = '<i class="fas fa-check-circle" style="color: #28a745;"></i>';
                title.innerText = 'Thành công!';
                title.style.color = '#28a745';
            }

            msgDiv.innerHTML = msg;

            if(modal) modal.style.display = 'flex';
        });
    </script>
    <?php 
        // Xóa session sau khi đã hiển thị
        unset($_SESSION['msg_flash']);
        unset($_SESSION['msg_flash_type']);
        unset($_SESSION['msg_flash_class']);
    ?>
    <?php endif; ?>

</body>
</html>