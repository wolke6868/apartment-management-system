<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Quicksand', sans-serif; }
        body { background-color: #f5f7fa; display: flex; height: 100vh; overflow: hidden; }

        /* --- SIDEBAR MÀU #7994a0 --- */
        .sidebar {
            width: 280px;
            background-color: #7994a0; /* MÀU THEO YÊU CẦU */
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 40px 20px;
            color: white;
            flex-shrink: 0;
        }

        /* Avatar Tròn */
        .avatar-container {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: white;
            overflow: hidden;
            margin-bottom: 40px;
            border: 4px solid rgba(255,255,255,0.3);
            position: relative;
        }
        .avatar-container img {
            width: 100%; height: 100%; object-fit: cover;
        }
        /* Nút chỉnh sửa avatar nhỏ (Option) */
        .edit-avatar {
            position: absolute; bottom: 5px; right: 20px;
            background: #fff; color: #333; border-radius: 50%;
            width: 25px; height: 25px; display: flex; align-items: center; justify-content: center;
            font-size: 12px; cursor: pointer;
        }

        /* Menu Buttons */
        .menu-group { width: 100%; display: flex; flex-direction: column; gap: 20px; }
        
        .menu-btn {
            background: white;
            color: #5d7580; /* Màu chữ tối để nổi trên nền trắng */
            border: none;
            padding: 12px 20px;
            border-radius: 25px; /* Bo tròn kiểu Pill */
            font-weight: 600;
            font-size: 1rem;
            text-align: center;
            text-decoration: none;
            cursor: pointer;
            transition: transform 0.2s, box-shadow 0.2s;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }

        .menu-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 12px rgba(0,0,0,0.15);
            background: #f0f0f0;
        }

        .logout-btn {
            margin-top: auto; /* Đẩy xuống đáy */
            background: white;
            color: #5d7580;
        }

        /* --- MAIN CONTENT --- */
        .main-content {
            flex: 1;
            padding: 40px 60px;
            overflow-y: auto;
            background: #f9f9f9;
        }

        /* Header Text */
        .welcome-header {
            text-align: center;
            margin-bottom: 40px;
            color: #3e5362;
        }
        .welcome-header h1 { font-size: 2.2rem; margin-bottom: 10px; font-weight: 300; }
        .welcome-header h2 { font-size: 1.8rem; color: #5d7580; font-weight: 600; }

        /* Grid Tòa nhà */
        .building-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 30px;
            justify-content: center; /* Căn giữa */
        }

        .building-card {
            background: white;
            width: 320px;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            transition: transform 0.3s;
            border: 1px solid #eee;
        }
        .building-card:hover { transform: translateY(-5px); box-shadow: 0 10px 20px rgba(0,0,0,0.1); }

        .card-img {
            height: 180px;
            background-color: #ddd;
            position: relative;
        }
        .card-img img { width: 100%; height: 100%; object-fit: cover; }

        .card-body { padding: 20px; }
        .b-name { color: #7994a0; font-size: 1.2rem; font-weight: bold; margin-bottom: 10px; }
        .b-info { color: #666; font-size: 0.9rem; margin-bottom: 5px; }
        .b-info i { width: 20px; text-align: center; margin-right: 5px; }

        .btn-view {
            display: block;
            background: #7994a0;
            color: white;
            text-align: center;
            padding: 10px;
            margin-top: 15px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: bold;
        }
        .btn-view:hover { background: #7994a0; }

        /* Empty State */
        .empty-state {
            text-align: center;
            margin-top: 50px;
            color: #999;
        }
        .empty-icon { font-size: 5rem; margin-bottom: 20px; color: #ccc; }

    </style>
</head>
<body>
<?php 
    $active = 'dashboard'; // hoặc 'apartments', 'services', ...
    require APPROOT . '/views/inc/sidebar_manager.php'; 
?>

   

    <div class="main-content">
        
        <div class="welcome-header">
            <div style="display: flex; justify-content: center; gap: 15px; margin-bottom: 10px;">
                <span style="width: 20px; height: 20px; background:#7994a0; border-radius: 50%; opacity: 0.6;"></span>
                <span style="width: 20px; height: 20px; background:#7994a0; border-radius: 50%; opacity: 0.8;"></span>
                <span style="width: 20px; height: 20px; background:#7994a0; border-radius: 50%;"></span>
                <span style="width: 20px; height: 20px; background:#7994a0; border-radius: 50%; opacity: 0.8;"></span>
                <span style="width: 20px; height: 20px; background:#7994a0; border-radius: 50%; opacity: 0.6;"></span>
            </div>
            
            <h1>Xin chào, quản lý</h1>
            
            <div style="width: 80%; height: 2px; background: #7994a0; margin: 10px auto; opacity: 0.5;"></div>
            
            <h2>Các tòa nhà đang quản lý</h2>
        </div>

        <div class="building-grid">
            
            <?php if (!empty($data['buildings'])): ?>
                <?php foreach($data['buildings'] as $b): ?>
                    <div class="building-card">
                        <div class="card-img">
                            <?php 
                                $b_img = !empty($b->image) ? URLROOT . '/public/uploads/buildings/' . $b->image : 'https://img.freepik.com/free-photo/modern-residential-district-with-green-roof-balcony-generated-by-ai_188544-10276.jpg';
                            ?>
                            <img src="<?php echo $b_img; ?>" alt="<?php echo $b->name; ?>">
                        </div>
                        <div class="card-body">
                            <div class="b-name"><?php echo $b->name; ?></div>
                            <div class="b-info">
                                <i class="fas fa-map-marker-alt"></i> <?php echo $b->address; ?>
                            </div>
                            <div class="b-info">
                                <i class="fas fa-layer-group"></i> <?php echo $b->total_floors; ?> Tầng 
                                <span style="margin: 0 5px;">|</span> 
                                <i class="fas fa-dungeon"></i> <?php echo $b->total_basements; ?> Hầm
                            </div>
                            
                            <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo $b->id; ?>" class="btn-view">
                                <i class="fas fa-door-open"></i> Xem Danh sách Phòng
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-city empty-icon"></i>
                    <h3>Chưa có tòa nhà nào được phân công.</h3>
                    <p>Vui lòng liên hệ Admin để được cấp quyền quản lý.</p>
                </div>
            <?php endif; ?>

        </div>

    </div>

</body>
</html>