<?php 
    // Data giả lập (Cần lấy từ Controller truyền xuống)
    $bill = $data['bill'] ?? [
        'rent' => 1000000, 'water' => 151636, 'service' => 0, 
        'parking' => 0, 'management' => 180000, 
        'total' => 1331636, 'status' => 0 // 0: Chưa thanh toán
    ];
    $services = $data['services'] ?? [
        ['id'=>1, 'name'=>'Gym', 'price'=>200000, 'unit'=>'Tháng'],
        ['id'=>2, 'name'=>'Phòng cộng đồng', 'price'=>150000, 'unit'=>'Lần']
    ];
    $user = $_SESSION['user_name'] ?? 'Cư dân';
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trang chủ Cư dân</title>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Quicksand', sans-serif; }
        body { background-color: #f5f7fa; display: flex; height: 100vh; overflow: hidden; }

        /* --- SIDEBAR STYLE (Cư dân) --- */
        .sidebar { width: 280px; background-color: #7994a0; display: flex; flex-direction: column; align-items: center; padding: 40px 20px; color: white; flex-shrink: 0; }
        .avatar-container { width: 100px; height: 100px; border-radius: 50%; background: white; overflow: hidden; margin-bottom: 30px; border: 3px solid rgba(255,255,255,0.3); }
        .avatar-container img { width: 100%; height: 100%; object-fit: cover; }
        .menu-group { width: 100%; display: flex; flex-direction: column; gap: 15px; }
        .menu-btn { background: white; color: #5d7580; border: none; padding: 10px 20px; border-radius: 25px; font-weight: 600; text-align: center; text-decoration: none; transition: transform 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.1); display: block; }
        .menu-btn:hover { transform: translateY(-2px); background: #f0f0f0; }
        .menu-btn.active { background: #d35400; color: white; }
        .logout-btn { margin-top: auto; background: white; color: #5d7580; }

        /* --- MAIN CONTENT --- */
        .main-content { flex: 1; padding: 30px 50px; overflow-y: auto; display: flex; flex-direction: column; gap: 30px; }

        /* 1. BILL CARD (GIỐNG HÌNH TRÊN) */
        .bill-card {
            background: white; border-radius: 12px; padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            border-top: 5px solid #8e44ad; /* Màu tím đặc trưng */
        }
        .bill-header {
            display: flex; justify-content: space-between; align-items: center;
            border-bottom: 1px dashed #ddd; padding-bottom: 15px; margin-bottom: 20px;
        }
        .bill-title { font-size: 1.2rem; font-weight: bold; color: #8e44ad; display: flex; align-items: center; gap: 10px; }
        
        .bill-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-bottom: 20px; }
        .bill-item { font-size: 0.95rem; color: #555; display: flex; justify-content: space-between; }
        .bill-item b { color: #333; }
        .bill-item i { width: 20px; color: #7f8c8d; }

        .bill-total-row {
            display: flex; justify-content: flex-end; align-items: center; gap: 15px;
            border-top: 2px solid #eee; padding-top: 15px; margin-top: 10px;
        }
        .total-price { font-size: 1.8rem; font-weight: bold; color: #c0392b; }

        .btn-pay { background: #17a2b8; color: white; border: none; padding: 8px 20px; border-radius: 6px; cursor: pointer; font-weight: bold; transition: 0.2s; }
        .btn-pay:hover { background: #138496; }
        .btn-confirm { background: #28a745; color: white; border: none; padding: 8px 20px; border-radius: 6px; cursor: pointer; font-weight: bold; transition: 0.2s; }
        .btn-confirm:hover { background: #218838; }

        /* 2. SERVICE CARD (GIỐNG HÌNH DƯỚI) */
        .service-card {
            background: white; border-radius: 12px; padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        .service-header { font-size: 1.2rem; font-weight: bold; color: #d35400; margin-bottom: 5px; display: flex; align-items: center; gap: 10px; }
        .service-subtitle { color: #888; font-size: 0.9rem; margin-bottom: 20px; }

        .service-table { width: 100%; border-collapse: collapse; }
        .service-table th { background: #34495e; color: white; padding: 12px 15px; text-align: left; font-size: 0.95rem; }
        .service-table td { padding: 12px 15px; border-bottom: 1px solid #eee; color: #444; }
        .service-table tr:hover { background: #f9f9f9; }

        .price-tag { color: #27ae60; font-weight: bold; }
        .unit-tag { background: #eee; padding: 2px 6px; border-radius: 4px; font-size: 0.8rem; color: #666; margin-left: 5px; }

        .btn-buy { background: #7f8c8d; color: white; border: none; padding: 6px 15px; border-radius: 20px; cursor: pointer; font-size: 0.9rem; transition: 0.2s; }
        .btn-buy:hover { background: #95a5a6; transform: scale(1.05); }
        .btn-buy.selected { background: #e67e22; } /* Khi đã chọn tạm */

        /* MODAL QR */
        .qr-modal { display: none; position: fixed; z-index: 9999; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(3px); }
        .qr-content { background: white; padding: 30px; border-radius: 15px; text-align: center; width: 400px; box-shadow: 0 10px 30px rgba(0,0,0,0.2); animation: slideIn 0.3s; }
        @keyframes slideIn { from{transform: translateY(-50px); opacity:0} to{transform: translateY(0); opacity:1} }
    </style>
</head>
<body>

    <div class="sidebar">
        <div class="avatar-container">
            <img src="<?php echo e(MediaStorage::avatarUrl($_SESSION['user_id'] ?? 0, $_SESSION['user_avatar'] ?? null)); ?>" 
                 onerror="this.onerror=null;this.src='<?php echo URLROOT; ?>/public/images/avatars/default_user.png'">
        </div>
        <div class="menu-group">
            <a href="<?php echo URLROOT; ?>/users/profile" class="menu-btn active">Tài khoản</a>
            <a href="#" class="menu-btn">Cư dân</a>
            </div>
        <form action="<?php echo URLROOT; ?>/users/logout" method="post" style="margin-top:auto; width:100%;">
            <?php Csrf::field(); ?>
            <button type="submit" class="menu-btn logout-btn" style="width:100%; border:none; cursor:pointer;">Đăng xuất</button>
        </form>
    </div>

    <div class="main-content">
        
        <div class="bill-card">
            <div class="bill-header">
                <div class="bill-title">
                    <i class="fas fa-file-invoice-dollar"></i> 
                    HÓA ĐƠN T<?php echo date('m/Y'); ?> - 
                    <span style="color: <?php echo ($bill['status']==1)?'#27ae60':'#c0392b'; ?>">
                        <?php echo ($bill['status']==1)?'ĐÃ THANH TOÁN':'CHƯA THANH TOÁN'; ?>
                    </span>
                </div>
                
                <div style="display: flex; gap: 10px;">
                    <button class="btn-pay" onclick="showQR()"><i class="fas fa-qrcode"></i> Thanh toán</button>
                    <form id="confirmForm" action="" method="POST" style="display: none;">
                        <?php Csrf::field(); ?>
                        <input type="hidden" name="action" value="confirm_payment">
                    </form>
                </div>
            </div>

            <div class="bill-grid">
                <div class="bill-item"><span><i class="fas fa-home"></i> Tiền thuê phòng:</span> <b><?php echo number_format($bill['rent']); ?> đ</b></div>
                <div class="bill-item"><span><i class="fas fa-tint"></i> Tiền Nước:</span> <b><?php echo number_format($bill['water']); ?> đ</b></div>
                <div class="bill-item"><span><i class="fas fa-concierge-bell"></i> Dịch vụ khác:</span> <b id="displayServiceFee"><?php echo number_format($bill['service']); ?> đ</b></div>
                <div class="bill-item"><span><i class="fas fa-parking"></i> Phí gửi xe:</span> <b><?php echo number_format($bill['parking']); ?> đ</b></div>
                <div class="bill-item"><span><i class="fas fa-broom"></i> Phí Quản lý:</span> <b><?php echo number_format($bill['management']); ?> đ</b></div>
                <div class="bill-item"><span><i class="fas fa-bolt"></i> Tiền Điện:</span> <span style="font-style: italic;">Thu trực tiếp bởi EVN</span></div>
            </div>

            <div class="bill-total-row">
                <span style="color: #666; font-size: 1.1rem;">TỔNG CỘNG PHẢI THU:</span>
                <span class="total-price" id="displayTotal"><?php echo number_format($bill['total']); ?> đ</span>
            </div>
            
            <div id="tempBillArea" style="display: none; background: #fff3cd; padding: 10px; margin-top: 15px; border-radius: 8px; border: 1px dashed #e67e22; text-align: right;">
                <span style="color: #856404; font-weight: bold; margin-right: 15px;">
                    <i class="fas fa-shopping-cart"></i> Đang chọn thêm: <span id="tempAddedMoney">0</span> đ
                </span>
                <button class="btn-confirm" onclick="saveAddedServices()">
                    <i class="fas fa-check"></i> Xác nhận thêm vào Hóa đơn
                </button>
            </div>
        </div>

        <div class="service-card">
            <div class="service-header"><i class="fas fa-clipboard-list"></i> Bảng giá Dịch vụ</div>
            <div class="service-subtitle">Đăng ký thêm tiện ích cho căn hộ của bạn</div>

            <table class="service-table">
                <thead>
                    <tr>
                        <th width="5%">#</th>
                        <th width="30%">Tên dịch vụ</th>
                        <th width="40%">Mô tả</th>
                        <th width="15%">Đơn giá</th>
                        <th width="10%" style="text-align: center;">Hành động</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($services as $k => $sv): ?>
                    <tr>
                        <td><?php echo e($k+1); ?></td>
                        <td style="font-weight: bold;"><?php echo e($sv['name']); ?></td>
                        <td>Dịch vụ tiện ích cư dân</td>
                        <td>
                            <span class="price-tag"><?php echo number_format($sv['price']); ?></span>
                            <span class="unit-tag"><?php echo e($sv['unit']); ?></span>
                        </td>
                        <td style="text-align: center;">
                            <button class="btn-buy" id="btn_sv_<?php echo e($sv['id']); ?>" 
                                    onclick="toggleSelect(<?php echo (int)$sv['id']; ?>, <?php echo (int)$sv['price']; ?>)">
                                Tạm mua
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    </div>

    <div id="qrModal" class="qr-modal" onclick="closeQR(event)">
        <div class="qr-content">
            <h3 style="color: #2c3e50; margin-top: 0;">Thanh toán</h3>
            <p style="color: #666; margin: 15px 0;">Chức năng thanh toán QR chưa được cấu hình trong bản demo.</p>
            <button onclick="document.getElementById('qrModal').style.display='none'" style="padding: 8px 20px; cursor: pointer;">Đóng</button>
        </div>
    </div>

    <script>
        // DATA GỐC TỪ PHP
        let currentTotal = <?php echo js((float)$bill['total']); ?>;
        let currentServiceFee = <?php echo js((float)$bill['service']); ?>;
        
        let tempAdded = 0; // Tiền dịch vụ chọn thêm
        let selectedServices = []; // Mảng ID dịch vụ đã chọn

        function toggleSelect(id, price) {
            let btn = document.getElementById('btn_sv_' + id);
            
            if(selectedServices.includes(id)) {
                // Bỏ chọn
                selectedServices = selectedServices.filter(item => item !== id);
                tempAdded -= price;
                btn.classList.remove('selected');
                btn.innerText = "Tạm mua";
                btn.style.background = "#7f8c8d";
            } else {
                // Chọn
                selectedServices.push(id);
                tempAdded += price;
                btn.classList.add('selected');
                btn.innerText = "Đã chọn";
                btn.style.background = "#e67e22";
            }

            updateUI();
        }

        function updateUI() {
            // Hiển thị vùng Tạm tính nếu có chọn dịch vụ
            let tempArea = document.getElementById('tempBillArea');
            if(tempAdded > 0) {
                tempArea.style.display = 'block';
                document.getElementById('tempAddedMoney').innerText = new Intl.NumberFormat().format(tempAdded);
                
                // Cập nhật số tổng ảo (chưa lưu) để người dùng dễ hình dung
                let virtualTotal = currentTotal + tempAdded;
                let virtualService = currentServiceFee + tempAdded;
                
                document.getElementById('displayTotal').innerText = new Intl.NumberFormat().format(virtualTotal) + " đ";
                document.getElementById('displayTotal').style.color = "#e67e22"; // Đổi màu cam báo hiệu chưa lưu
                
                document.getElementById('displayServiceFee').innerText = new Intl.NumberFormat().format(virtualService) + " đ";
            } else {
                tempArea.style.display = 'none';
                // Reset về số gốc
                document.getElementById('displayTotal').innerText = new Intl.NumberFormat().format(currentTotal) + " đ";
                document.getElementById('displayTotal').style.color = "#c0392b";
                
                document.getElementById('displayServiceFee').innerText = new Intl.NumberFormat().format(currentServiceFee) + " đ";
            }
        }

        function saveAddedServices() {
            if(confirm("Bạn có chắc muốn thêm các dịch vụ này vào hóa đơn tháng này?")) {
                // Gửi Ajax hoặc Form submit lên Server để lưu vào DB
                // Ở đây giả lập reload lại trang
                alert("Đã gửi yêu cầu thêm dịch vụ thành công!");
                location.reload(); 
                // Thực tế: window.location.href = "/services/buy?ids=" + selectedServices.join(',');
            }
        }

        function showQR() {
            // Bản demo: chỉ hiện thông báo, không gửi request ra ngoài.
            document.getElementById('qrModal').style.display = 'flex';
        }

        function closeQR(e) {
            if(e.target.id === 'qrModal') {
                document.getElementById('qrModal').style.display = 'none';
            }
        }
    </script>

</body>
</html>