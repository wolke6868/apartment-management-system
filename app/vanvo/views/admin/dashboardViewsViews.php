<?php require_once APPROOT . '/views/inc/header.php'; ?>
<script src="<?php echo URLROOT; ?>/public/vendor/chartjs/chart.umd.min.js"></script>

<style>
    /* --- KHUNG BAO NGOÀI --- */
    .wrapper.dashboard { width: 100%; max-width: 1400px; margin: 0 auto; padding: 20px; box-sizing: border-box; }
    
    /* Grid chia 2 cột: Trái (Biểu đồ) - Phải (Menu) */
    .admin-layout {
        display: flex;
        gap: 30px;
        align-items: flex-start;
        margin-top: 30px;
    }

    /* --- CỘT TRÁI: THỐNG KÊ & BIỂU ĐỒ --- */
    .left-column {
        flex: 3; /* Chiếm khoảng 30% */
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    /* 2 ô số liệu nhỏ */
    .stats-row-mini {
        display: flex;
        gap: 15px;
    }
    .mini-card {
        flex: 1;
        padding: 20px;
        border-radius: 12px;
        color: white;
        text-align: center;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }
    .mini-card h3 { margin: 0; font-size: 2em; font-weight: 800; }
    .mini-card p { margin: 5px 0 0; font-size: 0.9em; font-weight: 500; opacity: 0.9; }

    /* Ô chứa biểu đồ */
    .chart-container {
        background: white;
        padding: 20px;
        border-radius: 12px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        border: 1px solid #eee;
        text-align: center;
    }

    /* --- CỘT PHẢI: MENU CHỨC NĂNG --- */
    .right-column {
        flex: 7; /* Chiếm khoảng 70% */
        display: flex;
        gap: 20px;
        flex-wrap: wrap; /* Cho phép xuống dòng trên màn hình nhỏ */
    }

    /* Style cho Card chức năng (Copy từ code bạn gửi và chỉnh lại chút cho đẹp) */
    .product-card {
        flex: 1;
        min-width: 220px;
        background: white;
        border-radius: 15px;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        border: 1px solid #eee;
        transition: transform 0.3s ease, box-shadow 0.3s ease;
        display: flex;
        flex-direction: column;
    }
    
    .product-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(0,0,0,0.1);
    }

    .card-icon-header {
        height: 120px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-bottom: 1px solid #f0f0f0;
    }

    .card-body {
        padding: 20px;
        text-align: center;
        flex-grow: 1;
    }
    
    .card-footer {
        padding: 20px;
        text-align: center;
        background: white;
    }

    .btn-buy {
        display: inline-block;
        width: 100%;
        text-decoration: none;
        color: white;
        font-weight: bold;
        transition: opacity 0.2s;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
    }
    .btn-buy:hover { opacity: 0.9; color: white; }

    /* Responsive cho mobile */
    @media (max-width: 992px) {
        .admin-layout { flex-direction: column; }
        .left-column, .right-column { width: 100%; flex: auto; }
    }
</style>

<div class="wrapper dashboard">
    <div style="text-align: center; margin-bottom: 10px;">
        <h2 style="color: #5C4033; font-size: 2em; margin-bottom: 10px;">
            <i class="fas fa-tachometer-alt"></i> Bảng Điều Khiển Admin
        </h2>
        <p style="color: #666; font-size: 1.1em;">
            Chào mừng <b><?php echo e($_SESSION['user_name']); ?></b> đã quay trở lại hệ thống!
        </p>
    </div>

    <div class="admin-layout">
        
        <div class="left-column">
            <div class="stats-row-mini">
                <div class="mini-card" style="background: linear-gradient(135deg, #667eea, #764ba2);">
                    <h3><?php echo e($data['stats']['total_buildings']); ?></h3>
                    <p>Tòa nhà</p>
                </div>
                <div class="mini-card" style="background: linear-gradient(135deg, #2ecc71, #27ae60);">
                    <h3><?php echo e($data['stats']['total_rooms']); ?></h3>
                    <p>Tổng số phòng</p>
                </div>
            </div>

            <div class="chart-container">
                <h4 style="margin-bottom: 15px; color: #333; font-size: 1em;">Tỷ lệ phòng theo Tòa nhà</h4>
                <div style="position: relative; height: 250px; width: 100%;">
                    <canvas id="buildingPieChart"></canvas>
                </div>
            </div>
        </div>


        <div class="right-column">
            
            <div class="product-card">
                <div class="card-icon-header" style="background: #FFF8E1;">
                    <i class="fas fa-city" style="font-size: 4em; color: #CF4B00;"></i>
                </div>
                <div class="card-body">
                    <h3 style="font-size: 1.3em; color: #CF4B00; margin-bottom: 10px;">Quản lý Tòa nhà</h3>
                    <p style="color: #666; font-size: 0.9em;">Thiết lập danh sách tòa nhà, số tầng, hầm và cấu trúc phòng.</p>
                </div>
                <div class="card-footer">
                    <a href="<?php echo URLROOT; ?>/buildings" class="btn-buy" style="background-color: #CF4B00; border-radius: 20px; padding: 10px 0;">
                        <i class="fas fa-arrow-right"></i> Truy cập
                    </a>
                </div>
            </div>

            <div class="product-card">
                <div class="card-icon-header" style="background: #E0F2F1;">
                    <i class="fas fa-door-open" style="font-size: 4em; color: #00897B;"></i>
                </div>
                <div class="card-body">
                    <h3 style="font-size: 1.3em; color: #00897B; margin-bottom: 10px;">Quản lý Căn hộ</h3>
                    <p style="color: #666; font-size: 0.9em;">Quản lý danh sách phòng, giá thuê, trạng thái và tạo phòng hàng loạt.</p>
                </div>
                <div class="card-footer">
                    <a href="<?php echo URLROOT; ?>/apartments" class="btn-buy" style="background-color: #00897B; border-radius: 20px; padding: 10px 0;">
                        <i class="fas fa-arrow-right"></i> Truy cập
                    </a>
                </div>
            </div>

            <div class="product-card">
                <div class="card-icon-header" style="background: #EFEBE9;">
                    <i class="fas fa-user-tie" style="font-size: 4em; color: #5C4033;"></i>
                </div>
                <div class="card-body">
                    <h3 style="font-size: 1.3em; color: #5C4033; margin-bottom: 10px;">Quản lý Nhân sự</h3>
                    <p style="color: #666; font-size: 0.9em;">Cấp tài khoản Manager, phân công quản lý và Import dữ liệu.</p>
                </div>
                <div class="card-footer">
                    <a href="<?php echo URLROOT; ?>/managers" class="btn-buy" style="background-color: #5C4033; border-radius: 20px; padding: 10px 0;">
                        <i class="fas fa-arrow-right"></i> Truy cập
                    </a>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
    const ctx = document.getElementById('buildingPieChart').getContext('2d');
    
    // Dữ liệu từ Controller PHP truyền sang
    const labels = <?php echo js(array_column($data['chartData'], 'building_name')); ?>;
    const roomCounts = <?php echo js(array_column($data['chartData'], 'room_count')); ?>;

    new Chart(ctx, {
        type: 'pie',
        data: {
            labels: labels,
            datasets: [{
                data: roomCounts,
                backgroundColor: [
                    '#FF6384', '#36A2EB', '#FFCE56', '#4BC0C0', '#9966FF', '#FF9F40', '#00D100'
                ],
                borderWidth: 2,
                borderColor: '#ffffff'
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { 
                    position: 'bottom',
                    labels: { boxWidth: 10, font: { size: 11 } }
                }
            }
        }
    });
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>