<?php require_once APPROOT . '/views/inc/header.php'; ?>
<script src="<?php echo URLROOT; ?>/public/vendor/chartjs/chart.umd.min.js"></script>

<style>
    /* CSS Layout chính */
    .wrapper.dashboard { width: 100%; max-width: 1400px; margin: 0 auto; padding: 20px; }
    
    .dashboard-container {
        display: flex;
        gap: 30px;
        align-items: flex-start; /* Căn hàng đầu */
    }

    /* --- CỘT TRÁI (Biểu đồ & Stats) --- */
    .left-sidebar {
        width: 350px; /* Cố định chiều rộng cột trái */
        flex-shrink: 0;
        display: flex;
        flex-direction: column;
        gap: 20px;
    }

    .mini-stats-row {
        display: flex;
        gap: 15px;
    }

    .stat-box {
        flex: 1;
        padding: 20px;
        border-radius: 12px;
        color: white;
        text-align: left;
        box-shadow: 0 4px 6px rgba(0,0,0,0.1);
    }

    .stat-box h3 { margin: 0; font-size: 2em; font-weight: bold; }
    .stat-box p { margin: 5px 0 0; font-size: 0.9em; opacity: 0.9; }

    .chart-card {
        background: white;
        padding: 20px;
        border-radius: 15px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        text-align: center;
        border: 1px solid #eee;
    }

    /* --- CỘT PHẢI (Navigation) --- */
    .right-content {
        flex: 1;
        display: flex;
        gap: 20px;
        flex-wrap: wrap; /* Cho phép xuống dòng nếu màn hình nhỏ */
    }

    .nav-card {
        flex: 1;
        min-width: 250px;
        background: white;
        border-radius: 15px;
        overflow: hidden;
        box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        border: 1px solid #eee;
        transition: transform 0.2s;
        display: flex;
        flex-direction: column;
    }
    
    .nav-card:hover { transform: translateY(-5px); }

    .nav-card-icon {
        height: 120px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .nav-card-body { padding: 20px; text-align: center; flex: 1; }
    .nav-card-body h3 { margin: 0 0 10px; font-size: 1.2em; font-weight: bold; }
    .nav-card-body p { font-size: 0.9em; color: #666; margin: 0; }

    .nav-card-footer {
        padding: 15px;
        text-align: center;
        background: white;
    }

    .btn-access {
        display: block;
        width: 80%;
        margin: 0 auto;
        padding: 10px 0;
        border-radius: 50px;
        color: white;
        font-weight: bold;
        text-decoration: none;
        transition: opacity 0.2s;
    }
    .btn-access:hover { opacity: 0.9; color: white; }

</style>

<div class="wrapper dashboard">
    <div style="text-align: center; margin-bottom: 40px;">
        <h2 style="color: #5C4033; font-size: 2em; margin-bottom: 10px;">Bảng Điều Khiển Admin</h2>
        <p style="color: #666; font-size: 1.1em;">
            Chào mừng <b><?php echo e($_SESSION['user_name']); ?></b> đã quay trở lại hệ thống!
        </p>
    </div>

    <div class="dashboard-container">
        
        <div class="left-sidebar">
            <div class="mini-stats-row">
                <div class="stat-box" style="background-color: #6c5ce7;">
                    <h3><?php echo e($data['stats']['total_buildings']); ?></h3>
                    <p>Tòa nhà</p>
                </div>
                <div class="stat-box" style="background-color: #27ae60;">
                    <h3><?php echo e($data['stats']['total_rooms']); ?></h3>
                    <p>Tổng số phòng</p>
                </div>
            </div>

            <div class="chart-card">
                <h4 style="margin-bottom: 20px; font-size: 1em; color: #333;">Tỷ lệ phòng theo từng Tòa nhà</h4>
                <div style="position: relative; height: 250px; width: 100%;">
                    <canvas id="buildingPieChart"></canvas>
                </div>
            </div>
        </div>


        <div class="right-content">
            
            <div class="nav-card">
                <div class="nav-card-icon" style="background: #FFF3E0;">
                    <i class="fas fa-city" style="font-size: 4em; color: #E65100;"></i>
                </div>
                <div class="nav-card-body">
                    <h3 style="color: #E65100;">Quản lý Tòa nhà</h3>
                    <p>Thiết lập danh sách tòa nhà, số tầng, hầm và cấu trúc phòng.</p>
                </div>
                <div class="nav-card-footer">
                    <a href="<?php echo URLROOT; ?>/buildings" class="btn-access" style="background: #E65100;">
                        <i class="fas fa-arrow-right"></i> Truy cập
                    </a>
                </div>
            </div>

            <div class="nav-card">
                <div class="nav-card-icon" style="background: #E0F2F1;">
                    <i class="fas fa-door-open" style="font-size: 4em; color: #00695C;"></i>
                </div>
                <div class="nav-card-body">
                    <h3 style="color: #00695C;">Quản lý Căn hộ</h3>
                    <p>Quản lý danh sách phòng, giá thuê, trạng thái và tạo phòng hàng loạt.</p>
                </div>
                <div class="nav-card-footer">
                    <a href="<?php echo URLROOT; ?>/apartments" class="btn-access" style="background: #00695C;">
                        <i class="fas fa-arrow-right"></i> Truy cập
                    </a>
                </div>
            </div>

            <div class="nav-card">
                <div class="nav-card-icon" style="background: #EFEBE9;">
                    <i class="fas fa-user-tie" style="font-size: 4em; color: #4E342E;"></i>
                </div>
                <div class="nav-card-body">
                    <h3 style="color: #4E342E;">Quản lý Nhân sự</h3>
                    <p>Cấp tài khoản Manager, phân công quản lý và Import dữ liệu.</p>
                </div>
                <div class="nav-card-footer">
                    <a href="<?php echo URLROOT; ?>/managers" class="btn-access" style="background: #4E342E;">
                        <i class="fas fa-arrow-right"></i> Truy cập
                    </a>
                </div>
            </div>

        </div>
    </div>
</div>

<script>
    const ctx = document.getElementById('buildingPieChart').getContext('2d');
    
    // Dữ liệu từ PHP (Controller đã truyền sang)
    const labels = <?php echo js(array_column($data['chartData'], 'building_name')); ?>;
    const roomCounts = <?php echo js(array_column($data['chartData'], 'room_count')); ?>;

    new Chart(ctx, {
        type: 'pie',
        data: {
            labels: labels,
            datasets: [{
                data: roomCounts,
                backgroundColor: [
                    '#a29bfe', '#ff7675', '#00b894', '#0984e3', '#fdcb6e', '#e17055', '#636e72'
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
                    labels: { boxWidth: 12, font: { size: 10 } }
                }
            }
        }
    });
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>