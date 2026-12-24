<?php 
// 1. KIỂM TRA QUYỀN
$isManager = (isset($_SESSION['role']) && $_SESSION['role'] == 'manager');
$building_id = Auth::id($_GET['building_id'] ?? null) ?? '';

if ($isManager): 
?>
    <!DOCTYPE html>
    <html lang="vi">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Import Cư dân</title>
        <link href="https://fonts.googleapis.com/css2?family=Quicksand:wght@300;400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        
        <style>
            * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Quicksand', sans-serif; }
            body { background-color: #f5f7fa; display: flex; height: 100vh; overflow: hidden; }

            /* SIDEBAR (Dùng chung) */
            .sidebar { width: 280px; background-color: #7994a0; display: flex; flex-direction: column; align-items: center; padding: 40px 20px; color: white; flex-shrink: 0; }
            .avatar-container { width: 100px; height: 100px; border-radius: 50%; background: white; overflow: hidden; margin-bottom: 30px; border: 3px solid rgba(255,255,255,0.3); }
            .avatar-container img { width: 100%; height: 100%; object-fit: cover; }
            .menu-group { width: 100%; display: flex; flex-direction: column; gap: 15px; }
            .menu-btn { background: white; color: #5d7580; border: none; padding: 10px 20px; border-radius: 25px; font-weight: 600; text-align: center; text-decoration: none; transition: transform 0.2s; box-shadow: 0 4px 6px rgba(0,0,0,0.1); display: block; }
            .menu-btn:hover { transform: translateY(-2px); background: #f0f0f0; }
            .menu-btn.active { background: #d35400; color: white; }
            .logout-btn { margin-top: auto; background: white; color: #5d7580; }

            /* MAIN CONTENT CENTERED */
            .main-content { flex: 1; padding: 30px; overflow-y: auto; display: flex; justify-content: center; align-items: center; }
            
            /* IMPORT CARD STYLE */
            .import-card {
                background: white;
                width: 100%;
                max-width: 600px;
                border-radius: 15px;
                padding: 40px;
                box-shadow: 0 10px 30px rgba(0,0,0,0.05);
                text-align: center;
                border: 1px solid #f0f0f0;
            }

            .import-icon { font-size: 4rem; color: #2ecc71; margin-bottom: 20px; }
            
            .import-title { font-size: 1.5rem; color: #333; font-weight: 700; margin-bottom: 10px; }
            
            .import-desc { color: #666; font-size: 0.95rem; margin-bottom: 30px; line-height: 1.5; }

            .btn-download-sample {
                background: #f8f9fa; border: 1px solid #ddd; color: #555;
                padding: 8px 15px; border-radius: 6px; font-size: 0.9rem;
                text-decoration: none; font-weight: 600; display: inline-block; margin-bottom: 25px;
                transition: background 0.2s;
            }
            .btn-download-sample:hover { background: #eee; }

            /* FILE INPUT BOX */
            .file-upload-box {
                border: 2px dashed #2ecc71; /* Viền đứt màu xanh lá */
                background: #f0fff4;
                padding: 20px;
                border-radius: 10px;
                margin-bottom: 25px;
                position: relative;
                cursor: pointer;
                transition: background 0.2s;
            }
            .file-upload-box:hover { background: #e6fffa; }
            
            .file-label { font-size: 1rem; color: #2ecc71; font-weight: 600; display: block; cursor: pointer; }
            .file-input { 
                position: absolute; top: 0; left: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer;
            }

            /* SUBMIT BUTTON */
            .btn-submit-import {
                background: #7994a0; /* Màu cam đậm */
                color: white;
                border: none;
                width: 100%;
                padding: 12px;
                border-radius: 8px;
                font-size: 1rem;
                font-weight: bold;
                cursor: pointer;
                transition: background 0.2s;
                border-bottom: 4px solid #a04000; /* Hiệu ứng 3D nhẹ */
            }
            .btn-submit-import:hover { background: #7994a0; }

        </style>
    </head>
    <body>

        <?php 
            $active = 'residents'; 
            require_once APPROOT . '/views/inc/sidebar_manager.php'; 
        ?>

        <div class="main-content">
           
            
            <div class="import-card">
                <i class="fas fa-file-csv import-icon"></i>
                
                <h2 class="import-title">Import Cư dân vào Hệ thống</h2>
                
                <p class="import-desc">
                    Dữ liệu sẽ được thêm vào "Danh sách chờ" của Tòa nhà.<br>
                    Vui lòng sử dụng file mẫu chuẩn để tránh lỗi dữ liệu.
                </p>

                <a href="<?php echo URLROOT; ?>/residents/download_sample" class="btn-download-sample">
                    <i class="fas fa-download"></i> Tải file mẫu
                </a>

                <form action="<?php echo URLROOT; ?>/residents/import" method="POST" enctype="multipart/form-data">
                    <?php Csrf::field(); ?>
                    <input type="hidden" name="return_building" value="<?php echo e($building_id); ?>">
                    
                    <div class="file-upload-box">
                        <span class="file-label" id="fileLabel">Chọn file .csv</span>
                        <input type="file" name="file_excel" class="file-input" accept=".csv" required onchange="updateFileName(this)">
                    </div>

                    <button type="submit" class="btn-submit-import">
                        Tiến hành Import
                    </button>
                </form>
            </div>

        </div>

        <script>
            function updateFileName(input) {
                var label = document.getElementById('fileLabel');
                if (input.files && input.files.length > 0) {
                    label.innerText = input.files[0].name;
                    label.style.color = '#333';
                } else {
                    label.innerText = 'Chọn file .csv';
                    label.style.color = '#2ecc71';
                }
            }
        </script>

    </body>
    </html>

<?php else: ?>
    <?php require_once APPROOT . '/views/inc/header.php'; ?>
    <div class="wrapper" style="padding: 20px;">
        <h2>Import Cư dân (Admin)</h2>
        <a href="<?php echo URLROOT; ?>/apartments">Quay lại</a>
    </div>
    <?php require_once APPROOT . '/views/inc/footer.php'; ?>
<?php endif; ?>