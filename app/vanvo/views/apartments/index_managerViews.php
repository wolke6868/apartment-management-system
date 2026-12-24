<?php 
// 1. KIỂM TRA QUYỀN
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    require_once APPROOT . '/views/inc/header.php';
    echo "Access Denied"; return;
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Căn hộ</title>
    <link href="<?php echo URLROOT; ?>/public/vendor/quicksand/quicksand.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo URLROOT; ?>/public/vendor/fontawesome/css/all.min.css">
    <script src="<?php echo URLROOT; ?>/public/vendor/chartjs/chart.umd.min.js"></script>
    
    <style>
        /* --- CORE STYLES --- */
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Quicksand', sans-serif; }
        body { background-color: #f5f7fa; display: flex; height: 100vh; overflow: hidden; }

        /* SIDEBAR */
        .sidebar { width: 280px; background-color: #7994a0; display: flex; flex-direction: column; align-items: center; padding: 40px 20px; color: white; flex-shrink: 0; }
        .avatar-container { width: 100px; height: 100px; border-radius: 50%; background: white; overflow: hidden; margin-bottom: 30px; border: 3px solid rgba(255,255,255,0.3); }
        .avatar-container img { width: 100%; height: 100%; object-fit: cover; }
        .menu-group { width: 100%; display: flex; flex-direction: column; gap: 15px; }
        .menu-btn { background: white; color: #5d7580; border: none; padding: 10px 20px; border-radius: 25px; font-weight: 600; text-align: center; text-decoration: none; transition: transform 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.1); display: block; }
        .menu-btn:hover { transform: translateY(-2px); background: #f0f0f0; }
        .menu-btn.active { background: #d35400; color: white; }
        .logout-btn { margin-top: auto; background: white; color: #5d7580; }

        /* CONTENT */
        .main-content { flex: 1; padding: 30px; overflow-y: auto; display: flex; flex-direction: column; }
        
        .page-header { margin-bottom: 20px; color: #3e5362; display: flex; align-items: center; gap: 15px; }
        .building-select { padding: 10px 15px; border-radius: 20px; border: 2px solid #7994a0; color: #555; font-weight: 600; outline: none; cursor: pointer; }

        .content-grid { display: flex; gap: 20px; height: 100%; }
        .left-panel { width: 320px; flex-shrink: 0; display: flex; flex-direction: column; gap: 20px; }
        .stats-card { background: white; padding: 25px; border-radius: 15px; box-shadow: 0 5px 15px rgba(0,0,0,0.05); text-align: center; }
        
        .right-panel { flex: 1; background: #eaeff2; border-radius: 15px; padding: 20px; overflow-y: auto; }
        .apartment-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 20px; }

        /* CARD PHÒNG */
        .apt-card {
            background: white; border-radius: 10px; padding: 15px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05); position: relative;
            border-left: 5px solid #ddd; transition: transform 0.2s;
            display: flex; flex-direction: column;
        }
        .apt-card:hover { transform: translateY(-3px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
        
        /* Màu trạng thái */
        .apt-card.rented { border-left-color: #3498db; }     
        .apt-card.available { border-left-color: #2ecc71; }  
        .apt-card.maintenance { border-left-color: #f1c40f; } 
        .apt-card.debt { border-left-color: #e74c3c; }       
        
        .apt-header { display: flex; justify-content: space-between; margin-bottom: 10px; font-weight: bold; color: #333; }
        .apt-info { font-size: 0.85rem; color: #666; margin-bottom: 5px; }
        .apt-price { font-size: 1.1rem; color: #d35400; font-weight: bold; text-align: right; margin-top: auto; padding-top: 10px; border-top: 1px dashed #eee; margin-bottom: 10px; }
        
        /* ACTION BUTTONS */
        .action-container { display: flex; gap: 8px; }
        .btn-action {
            padding: 8px 0; border-radius: 6px; text-decoration: none; 
            font-size: 0.85rem; font-weight: 600; text-align: center;
            display: flex; align-items: center; justify-content: center; gap: 5px;
            border: none; cursor: pointer;
        }
        .btn-edit { flex: 1; background: #fff; border: 1px solid #ccc; color: #555; }
        .btn-edit:hover { background: #f8f9fa; color: #333; }
        
        .btn-main { flex: 2; color: white; }
        .btn-green { background: #28a745; }
        .btn-green:hover { background: #218838; }
        .btn-blue { background: #3498db; }
        .btn-blue:hover { background: #2980b9; }
        .btn-disabled { background: #e9ecef; color: #aaa; cursor: not-allowed; }

        .room-search-box { margin-bottom: 20px; position: relative; }
        .room-search-box input { width: 100%; padding: 10px 15px 10px 40px; border-radius: 20px; border: 1px solid #ccc; outline: none; }
        .room-search-box i { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #aaa; }

    </style>
</head>
<body>

    <?php 
        $active = 'apartments'; 
        require_once APPROOT . '/views/inc/sidebar_manager.php'; 
    ?>

    <div class="main-content">
        
        <div class="page-header">
            <h2>Danh sách Phòng</h2>
            <form action="" method="GET">
                <select name="building_id" class="building-select" onchange="this.form.submit()">
                    <?php foreach($data['buildings'] as $b): ?>
                        <option value="<?php echo e($b->id); ?>" <?php echo ($data['filter_id'] == $b->id) ? 'selected' : ''; ?>>
                            <?php echo e($b->name); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <div class="content-grid">
            
            <div class="left-panel">
                <div class="stats-card">
                    <div style="background: #FFCDD2; color: #C62828; padding: 10px 20px; border-radius: 30px; display: inline-block; font-weight: bold; margin-bottom: 20px;">
                        Tổng số: <?php echo e($data['stats']['total'] ?? 0); ?>
                    </div>
                    
                    <div style="height: 250px; position: relative; display: flex; justify-content: center;">
                        <canvas id="statusChart"></canvas>
                    </div>
                    
                    <div style="margin-top: 20px; text-align: left; font-size: 0.9rem; line-height: 1.8;">
                        <p><i class="fas fa-circle" style="color: #2ecc71;"></i> Trống: <b><?php echo e($data['stats']['empty'] ?? 0); ?></b></p>
                        <p><i class="fas fa-circle" style="color: #f1c40f;"></i> Bảo trì: <b><?php echo e($data['stats']['maintenance'] ?? 0); ?></b></p>
                        <p><i class="fas fa-circle" style="color: #3498db;"></i> Đã thu: <b><?php echo e($data['stats']['paid'] ?? 0); ?></b></p>
                        <p><i class="fas fa-circle" style="color: #e74c3c;"></i> Chưa thu: <b><?php echo e($data['stats']['unpaid'] ?? 0); ?></b></p>
                    </div>
                </div>
            </div>

            <div class="right-panel">
                
                <div class="room-search-box">
                    <i class="fas fa-search"></i>
                    <input type="text" id="roomSearch" placeholder="Tìm phòng nhanh..." onkeyup="filterRooms()">
                </div>

                <div class="apartment-grid" id="roomGrid">
                    <?php if(empty($data['apartments'])): ?>
                        <p style="text-align: center; width: 100%; color: #999;">Chưa có dữ liệu phòng.</p>
                    <?php else: ?>
                        <?php foreach($data['apartments'] as $apt): ?>
                            <?php 
                                $statusClass = $apt->status;
                                $statusText = 'Trống';
                                
                                if($apt->status == 'rented') {
                                    $isPaid = ($apt->payment_status == 1);
                                    $statusClass = $isPaid ? 'rented' : 'debt';
                                    $statusText = $isPaid ? 'Đã thu' : 'Chưa thu';
                                } elseif ($apt->status == 'maintenance') {
                                    $statusText = 'Bảo trì';
                                }
                            ?>
                            
                            <div class="apt-card <?php echo e($statusClass); ?> item-room">
                                <div class="apt-header">
                                    <span><?php echo e($apt->full_room_name); ?></span>
                                    <span style="font-size: 0.8em; opacity: 0.7; font-weight: normal;">
                                        <i class="fas fa-tag"></i> <?php echo e($apt->room_type); ?>
                                    </span>
                                </div>
                                
                                <div class="apt-info">
                                    <div><i class="fas fa-ruler-combined" style="width: 20px; text-align:center;"></i> <?php echo e($apt->area); ?> m²</div>
                                    <div><i class="fas fa-layer-group" style="width: 20px; text-align:center;"></i> Tầng <?php echo e($apt->floor_number); ?></div>
                                    
                                    <div style="margin-top: 5px; font-weight: bold; color: #555;">
                                        Trạng thái: <?php echo e($statusText); ?>
                                    </div>
                                </div>
                                
                                <div class="apt-price"><?php echo number_format($apt->rent_price); ?> đ</div>

                                <div class="action-container">
                                    <a href="<?php echo URLROOT; ?>/apartments/edit/<?php echo e($apt->id); ?>" class="btn-action btn-edit" title="Sửa thông tin">
                                        <i class="fas fa-pen"></i> Sửa
                                    </a>

                                    <a href="<?php echo URLROOT; ?>/apartments/dashboard/<?php echo (int)$apt->id; ?>" class="btn-action btn-edit" title="Dashboard căn hộ">
                                        <i class="fas fa-chart-pie"></i>
                                    </a>

                                    <?php if($apt->status == 'available'): ?>
                                        <a href="<?php echo URLROOT; ?>/residents/assign/<?php echo e($apt->id); ?>" class="btn-action btn-main btn-green">
                                            <i class="fas fa-user-plus"></i> Thêm Cư Dân
                                        </a>
                                    <?php elseif($apt->status == 'rented' || $apt->status == 'debt'): ?>
                                        <a href="<?php echo URLROOT; ?>/residents/detail/<?php echo e($apt->id); ?>" class="btn-action btn-main btn-blue">
                                            <i class="fas fa-file-invoice-dollar"></i> Quản lý
                                        </a>
                                    <?php else: ?>
                                        <button class="btn-action btn-main btn-disabled" disabled>
                                            <i class="fas fa-tools"></i> Bảo trì
                                        </button>
                                    <?php endif; ?>
                                </div>

                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>

    <script>
        const ctx = document.getElementById('statusChart').getContext('2d');
        const dataStats = {
            empty: <?php echo js((int)($data['stats']['empty'] ?? 0)); ?>,
            maint: <?php echo js((int)($data['stats']['maintenance'] ?? 0)); ?>,
            paid: <?php echo js((int)($data['stats']['paid'] ?? 0)); ?>,
            unpaid: <?php echo js((int)($data['stats']['unpaid'] ?? 0)); ?>
        };

        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Trống', 'Bảo trì', 'Đã thu', 'Chưa thu'],
                datasets: [{
                    data: [dataStats.empty, dataStats.maint, dataStats.paid, dataStats.unpaid],
                    backgroundColor: ['#2ecc71', '#f1c40f', '#3498db', '#e74c3c'],
                    borderWidth: 2, 
                    borderColor: '#ffffff',
                    hoverOffset: 4
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                plugins: { legend: { display: false } },
                cutout: '65%'
            }
        });

        function filterRooms() {
            var input = document.getElementById("roomSearch");
            var filter = input.value.toLowerCase();
            var items = document.getElementsByClassName("item-room");

            for (var i = 0; i < items.length; i++) {
                var txt = items[i].innerText.toLowerCase();
                if (txt.indexOf(filter) > -1) {
                    items[i].style.display = "flex";
                } else {
                    items[i].style.display = "none";
                }
            }
        }
    </script>

</body>
</html>