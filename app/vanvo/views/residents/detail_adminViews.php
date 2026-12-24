<?php require_once APPROOT . '/views/inc/header.php'; ?>

<?php
// Bản demo chưa cấu hình thanh toán: không có tài khoản ngân hàng, không gọi dịch vụ QR bên ngoài.

// --- TẠO NỘI DUNG CHUYỂN KHOẢN ---
// Helper function xử lý tiếng Việt (nếu chưa có trong Controller, dùng tạm regex đơn giản)
function clean_str($str) {
    $str = preg_replace("/(à|á|ạ|ả|ã|â|ầ|ấ|ậ|ẩ|ẫ|ă|ằ|ắ|ặ|ẳ|ẵ)/", "a", $str);
    $str = preg_replace("/(è|é|ẹ|ẻ|ẽ|ê|ề|ế|ệ|ể|ễ)/", "e", $str);
    $str = preg_replace("/(ì|í|ị|ỉ|ĩ)/", "i", $str);
    $str = preg_replace("/(ò|ó|ọ|ỏ|õ|ô|ồ|ố|ộ|ổ|ỗ|ơ|ờ|ớ|ợ|ở|ỡ)/", "o", $str);
    $str = preg_replace("/(ù|ú|ụ|ủ|ũ|ư|ừ|ứ|ự|ử|ữ)/", "u", $str);
    $str = preg_replace("/(ỳ|ý|ỵ|ỷ|ỹ)/", "y", $str);
    $str = preg_replace("/(đ)/", "d", $str);
    $str = preg_replace("/(À|Á|Ạ|Ả|Ã|Â|Ầ|Ấ|Ậ|Ẩ|Ẫ|Ă|Ằ|Ắ|Ặ|Ẳ|Ẵ)/", "A", $str);
    $str = preg_replace("/(È|É|Ẹ|Ẻ|Ẽ|Ê|Ề|Ế|Ệ|Ể|Ễ)/", "E", $str);
    $str = preg_replace("/(Ì|Í|Ị|Ỉ|Ĩ)/", "I", $str);
    $str = preg_replace("/(Ò|Ó|Ọ|Ỏ|Õ|Ô|Ồ|Ố|Ộ|Ổ|Ỗ|Ơ|Ờ|Ớ|Ợ|Ở|Ỡ)/", "O", $str);
    $str = preg_replace("/(Ù|Ú|Ụ|Ủ|Ũ|Ư|Ừ|Ứ|Ự|Ử|Ữ)/", "U", $str);
    $str = preg_replace("/(Ỳ|Ý|Ỵ|Ỷ|Ỹ)/", "Y", $str);
    $str = preg_replace("/(Đ)/", "D", $str);
    return str_replace(' ', '', $str); // Xóa khoảng trắng để QR gọn hơn
}

$resident_name = isset($data['head']) ? clean_str($data['head']->fullname) : 'CuDan';
$room_num = $data['room']->full_room_name;
$bill_date = date('m-Y'); // Format ngắn gọn T012026
$memo = "{$resident_name} _ {$room_num} _ T{$bill_date}";
?>

<style>
    /* CSS Layout */
    .wrapper.main-page { width: 100%; padding: 20px; box-sizing: border-box; max-width: 1200px; margin: 0 auto; }
    .top-section-grid { display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 20px; align-items: flex-start; }
    .col-left { flex: 1.6; min-width: 400px; }
    .col-right { flex: 1; min-width: 350px; }
    .bottom-section-bill { width: 100%; display: block; clear: both; }

    /* Box Card */
    .box-card { background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); border-left: 5px solid #CF4B00; margin-bottom: 20px; position: relative; }
    .box-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 15px; font-weight: bold; font-size: 1.1em; color: #333; }

    /* Table & Forms */
    .water-table { width: 100%; font-size: 0.9em; border-collapse: collapse; margin-top: 15px; border: 1px solid #eee; }
    .water-table th { text-align: left; padding: 8px; background: #f0f8ff; color: #0d6efd; font-weight: 600; border-bottom: 2px solid #fff; }
    .water-table td { padding: 8px; border-bottom: 1px dashed #eee; color: #444; }
    .water-table tr:last-child td { border-bottom: none; font-weight: bold; color: #0d6efd; background: #f9f9f9; border-top: 2px solid #eee; }
    .form-control { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
    .input-wrapper { position: relative; }
    .input-unit { position: absolute; right: 10px; top: 50%; transform: translateY(-50%); color: #999; font-size: 0.9em; }

    /* Bill Section */
    .bill-container { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 40px; }
    .bill-col { flex: 1; min-width: 250px; }
    .bill-row { display: flex; justify-content: space-between; padding: 10px 0; border-bottom: 1px dashed #e0e0e0; color: #555; }
    .bill-row b { color: #333; }
    .bill-total-area { margin-top: 20px; padding-top: 15px; border-top: 2px solid #eee; text-align: right; }
    .bill-total-text { font-size: 1.2em; color: #555; margin-right: 15px; font-weight: bold; }
    .bill-total-num { font-size: 2em; color: #dc3545; font-weight: bold; }

    /* Responsive */
    @media (max-width: 900px) { .top-section-grid { flex-direction: column; } .col-left, .col-right { width: 100%; } }

    /* Modal Styles */
    .custom-modal { display: none; position: fixed; z-index: 9999; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
    .modal-content { background-color: #fff; padding: 25px; border-radius: 12px; width: 500px; max-width: 90%; animation: slideDown 0.3s ease-out; position: relative; }
    @keyframes slideDown { from {transform: translateY(-50px); opacity: 0;} to {transform: translateY(0); opacity: 1;} }

    /* Receipt Modal Specifics */
    #receiptModal .modal-content { width: 850px; max-width: 95%; padding: 0; display: flex; flex-direction: column; }
    .receipt-body { display: flex; flex-direction: row; }
    .receipt-details { flex: 1.5; padding: 30px; border-right: 2px dashed #eee; }
    .receipt-qr { flex: 1; padding: 30px; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #f9f9f9; }
    .receipt-title { text-align: center; font-size: 1.6em; font-weight: bold; color: #333; margin-bottom: 25px; text-transform: uppercase; letter-spacing: 1px; }
    .receipt-line { display: flex; justify-content: space-between; margin-bottom: 10px; font-size: 1em; color: #555; }
    .receipt-line.header { font-weight: bold; color: #000; border-bottom: 2px solid #333; padding-bottom: 8px; margin-bottom: 15px; margin-top: 20px; }
    .receipt-total { font-size: 1.5em; color: #dc3545; font-weight: bold; text-align: right; margin-top: 25px; border-top: 2px solid #333; padding-top: 15px; }
    
    /* Print Styles */
    @media print {
        body * { visibility: hidden; }
        #receiptModal, #receiptModal * { visibility: visible; }
        #receiptModal { position: absolute; left: 0; top: 0; width: 100%; height: 100%; background: white; z-index: 99999; display: block !important; }
        .modal-content { box-shadow: none; border: none; width: 100% !important; }
        .no-print { display: none !important; }
    }
</style>

<div class="wrapper main-page">
    
    <div style="margin-bottom: 15px;">
        <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['room']->building_id ?? ''); ?>" style="color: #666; font-weight: 600; text-decoration: none;">
            <i class="fas fa-arrow-left"></i> Quay lại Danh sách phòng
        </a>
    </div>

    <div style="display: flex; align-items: center; margin-bottom: 20px;">
        <h2 style="margin: 0; color: #333; margin-right: 15px;">
            Phòng <?php echo e($data['room']->full_room_name ?? '---'); ?>
        </h2>
        <span style="background: #e3f2fd; color: #0d47a1; padding: 5px 12px; border-radius: 20px; font-weight: bold; font-size: 0.9em;">
            <?php echo ($data['room']->status ?? '') == 'rented' ? 'Đang thuê' : 'Trống'; ?>
        </span>
    </div>

    <div class="top-section-grid">
        
        <div class="col-left">
            <div class="box-card" style="border-left: 5px solid #333;">
                <div class="box-header"><span><i class="fas fa-users"></i> Thông tin cư dân</span>
                    <?php if(!empty($data['head'])): ?><a href="<?php echo URLROOT; ?>/residents/edit/<?php echo e($data['head']->id); ?>?building_id=<?php echo e($data['room']->building_id); ?>" style="font-size: 0.8em; background: #eee; border: none; padding: 5px 10px; border-radius: 4px; cursor: pointer; text-decoration: none; color: #333;"><i class="fas fa-edit"></i> Cập nhật</a><?php endif; ?>
                </div>
                <?php if(!empty($data['head'])): ?>
                    <div style="display: flex; gap: 15px;">
                        <div style="width: 50px; height: 50px; background: #f0f0f0; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.5em; color: #999;"><i class="fas fa-user"></i></div>
                        <div><div style="font-weight: bold; font-size: 1.1em;"><?php echo e($data['head']->fullname); ?> <span style="font-size: 0.7em; background: #28a745; color: white; padding: 2px 5px; border-radius: 4px;">Chủ hộ</span></div><div style="color: #555; margin-top: 3px;"><i class="fas fa-phone"></i> <?php echo e($data['head']->phone); ?></div><div style="color: #777; font-size: 0.9em;"><i class="far fa-envelope"></i> <?php echo e($data['head']->email); ?></div></div>
                    </div>
                    <?php if(!empty($data['residents'])): ?>
                        <div style="margin-top: 15px; border-top: 1px solid #eee; padding-top: 10px;">
                            <?php foreach($data['residents'] as $res): if($res->id == $data['head']->id) continue; ?>
                                <div style="display: flex; justify-content: space-between; margin-top: 5px; font-size: 0.9em;"><span>- <?php echo e($res->fullname); ?></span><span style="color: #666;"><?php echo e($res->phone); ?></span></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php else: ?><div style="text-align: center; color: #999; padding: 15px;">Chưa có chủ hộ.</div><?php endif; ?>
            </div>
             <div class="box-card" style="border-left: 5px solid #0d6efd;">
                <div class="box-header"><span style="color: #0d6efd;"><i class="fas fa-tint"></i> Quản lý Nước T<?php echo date('m'); ?></span></div>
                <form action="<?php echo URLROOT; ?>/residents/save_utility" method="POST">
                    <?php Csrf::field(); ?>
                    <input type="hidden" name="room_id" value="<?php echo e($data['room']->id ?? ''); ?>">
                    <input type="hidden" name="month" value="<?php echo e($data['utility']['month'] ?? date('Y-m')); ?>">
                    <input type="hidden" name="elec_old" value="0"><input type="hidden" name="elec_new" value="0"><input type="hidden" name="water_old" value="0">
                    <div style="display: flex; gap: 10px; align-items: flex-end; margin-bottom: 15px;">
                        <div style="flex: 1;"><label style="font-size: 0.85em; font-weight: bold; color: #555;">Số nước dùng:</label><div class="input-wrapper"><input type="number" name="water_new" value="<?php echo e($data['utility']['usage_water'] ?? 0); ?>" class="form-control" style="border-color: #0d6efd; color: #0d6efd; font-weight: bold; font-size: 1.1em;"><span class="input-unit">m³</span></div></div>
                        <button type="submit" style="height: 38px; width: 50px; background: #0d6efd; color: white; border: none; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center;"><i class="fas fa-save"></i></button>
                    </div>
                    <div style="background: #f8f9fa; padding: 10px; border-radius: 4px; border: 1px dashed #ccc; margin-bottom: 15px;">
                        <div style="font-size: 0.8em; font-weight: bold; color: #666; margin-bottom: 5px;">Cấu hình Đơn giá (VNĐ):</div>
                        <div style="display: flex; gap: 5px;">
                            <div style="flex: 1;"><label style="font-size: 0.7em; display: block; color: #888;">Mức 1</label><input type="number" name="price_lv1" value="<?php echo e($data['utility']['prices']['lv1']); ?>" class="form-control" style="padding: 4px; font-size: 0.85em;"></div>
                            <div style="flex: 1;"><label style="font-size: 0.7em; display: block; color: #888;">Mức 2</label><input type="number" name="price_lv2" value="<?php echo e($data['utility']['prices']['lv2']); ?>" class="form-control" style="padding: 4px; font-size: 0.85em;"></div>
                            <div style="flex: 1;"><label style="font-size: 0.7em; display: block; color: #888;">Ngoài</label><input type="number" name="price_lv3" value="<?php echo e($data['utility']['prices']['lv3']); ?>" class="form-control" style="padding: 4px; font-size: 0.85em;"></div>
                        </div>
                        <div style="font-size: 0.7em; color: #dc3545; margin-top: 5px; font-style: italic;">* Lưu ý: Thay đổi đơn giá sẽ áp dụng cho toàn bộ tòa nhà.</div>
                    </div>
                </form>
                <?php if(!empty($data['utility']['detail_water'])): ?>
                    <table class="water-table">
                        <thead><tr><th>Mức</th><th style="text-align: center;">SL</th><th style="text-align: right;">Đơn giá</th><th style="text-align: right;">Thành tiền</th></tr></thead>
                        <tbody>
                            <?php foreach($data['utility']['detail_water'] as $row): ?>
                            <tr><td><?php echo e($row['name']); ?></td><td style="text-align: center; font-weight: bold;"><?php echo e($row['vol']); ?></td><td style="text-align: right; color: #666;"><?php echo number_format($row['price']); ?></td><td style="text-align: right;"><?php echo number_format($row['total']); ?></td></tr>
                            <?php endforeach; ?>
                            <tr><td colspan="3" style="text-align: right;">TỔNG TIỀN NƯỚC:</td><td style="text-align: right; color: #0d6efd; font-size: 1.1em;"><?php echo number_format($data['bill']['water'] ?? 0); ?> đ</td></tr>
                        </tbody>
                    </table>
                <?php else: ?><div style="text-align: center; color: #999; font-style: italic; margin-top: 15px; padding: 10px;">Vui lòng nhập số nước dùng.</div><?php endif; ?>
            </div>

            
        </div>

        <div class="col-right">
            <div class="box-card" style="border-left: 5px solid #6f42c1;">
                <div class="box-header"><span><i class="fas fa-motorcycle"></i> Danh sách Phương tiện</span><span style="font-size: 0.8em; background: #f3e5f5; color: #6f42c1; padding: 2px 8px; border-radius: 10px;"><?php echo e(count($data['vehicles'] ?? [])); ?> xe</span></div>
                <?php if(empty($data['vehicles'])): ?><div style="text-align: center; color: #999; padding: 10px; font-style: italic;">Chưa có xe nào.</div><?php else: ?>
                    <table style="width: 100%; border-collapse: collapse; font-size: 0.95em;">
                        <?php foreach($data['vehicles'] as $v): ?>
                        <tr style="border-bottom: 1px dashed #eee;">
                            <td style="padding: 8px 0;"><?php if($v->vehicle_type == 'motorbike'): ?><i class="fas fa-motorcycle" style="color: #ccc;"></i><?php else: ?><i class="fas fa-car" style="color: #ccc;"></i><?php endif; ?> <b><?php echo e($v->license_plate); ?></b> <span style="color:#888; font-size: 0.9em;"> - <?php echo e($v->brand); ?></span></td>
                            <td style="text-align: right; font-weight: bold; color: #555;"><?php echo number_format($v->parking_fee ?? 0); ?> đ</td>
                            <td style="text-align: right; color:#666; font-size: 0.9em; padding-left: 10px;"><?php echo e($v->basement_name ?? 'Hầm ?'); ?></td>
                            <td style="text-align: right; width: 20px;"><a href="javascript:void(0)" onclick="openDeleteModal('<?php echo URLROOT; ?>/residents/delete_vehicle/<?php echo (int)$v->id; ?>')" style="color: #dc3545; cursor: pointer;"><i class="fas fa-times"></i></a></td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                <?php endif; ?>
                <?php if(!empty($data['head'])): ?><div style="margin-top: 15px; text-align: center;"><a href="<?php echo URLROOT; ?>/residents/edit/<?php echo e($data['head']->id); ?>?building_id=<?php echo e($data['room']->building_id); ?>#vehicle-section" style="display: block; border: 1px dashed #6f42c1; padding: 8px; color: #6f42c1; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 0.9em;">+ Đăng ký thêm xe</a></div><?php endif; ?>
            </div>
           

            <div class="box-card" style="border-left: 5px solid #fd7e14;">
                <div class="box-header"><span style="color: #fd7e14;"><i class="fas fa-building"></i> Phí Quản lý</span></div>
                <form action="<?php echo URLROOT; ?>/residents/save_management" method="POST">
                    <?php Csrf::field(); ?>
                    <input type="hidden" name="room_id" value="<?php echo e($data['room']->id ?? ''); ?>">
                    <div style="display: flex; gap: 10px; align-items: flex-end;">
                        <div style="flex: 1;"><label style="font-size: 0.85em; font-weight: bold; color: #555;">Diện tích (m²):</label><div class="input-wrapper"><input type="number" id="auto_area" value="<?php echo e($data['management']['area'] ?? 0); ?>" class="form-control" readonly style="background: #e9ecef; font-weight: bold; color: #555;"></div></div>
                        <div style="flex: 1.2;"><label style="font-size: 0.85em; font-weight: bold; color: #555;">Đơn giá/m²:</label><div class="input-wrapper"><input type="number" name="management_price" id="auto_price" value="<?php echo e($data['management']['price'] ?? 6000); ?>" class="form-control" style="border-color: #fd7e14; color: #fd7e14; font-weight: bold;" oninput="calculateManagementFee()"><span class="input-unit">đ</span></div></div>
                        <button type="submit" style="height: 38px; width: 40px; background: #fd7e14; color: white; border: none; border-radius: 4px; cursor: pointer; display: flex; align-items: center; justify-content: center;"><i class="fas fa-save"></i></button>
                    </div>
                    <div style="text-align: right; margin-top: 10px; padding-top: 10px; border-top: 1px dashed #eee;"><span style="color: #666; font-size: 0.9em;">Thành tiền:</span><b id="auto_total" style="color: #fd7e14; font-size: 1.2em; margin-left: 5px;"><?php echo number_format($data['management']['total'] ?? 0); ?> đ</b></div>
                </form>
            </div>

            <div class="box-card" style="border-left: 5px solid #20c997;">
                <div class="box-header"><span style="color: #20c997;"><i class="fas fa-concierge-bell"></i> Dịch vụ khác</span><button onclick="document.getElementById('serviceAssignModal').style.display='flex'" style="font-size: 0.8em; background: #e9ecef; border: none; padding: 4px 10px; border-radius: 4px; cursor: pointer; color: #555;"><i class="fas fa-cog"></i> Cài đặt</button></div>
                <?php if(empty($data['registered_services'])): ?><div style="text-align: center; color: #999; font-style: italic; padding: 10px;">Chưa đăng ký.</div>
                <?php else: ?>
                    <ul style="list-style: none; padding: 0; margin: 0;">
                        <?php foreach($data['registered_services'] as $sv): ?><li style="display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px dashed #eee; font-size: 0.95em;"><span><i class="fas fa-check" style="color: #20c997; margin-right: 5px;"></i> <?php echo e($sv->name); ?></span><b><?php echo number_format($sv->price); ?></b></li><?php endforeach; ?>
                    </ul>
                    <div style="text-align: right; margin-top: 10px; font-size: 0.9em; color: #666;">Tổng phí DV: <b style="color: #20c997;"><?php echo number_format($data['bill']['service'] ?? 0); ?> đ</b></div>
                <?php endif; ?>
            </div>
        </div>
    </div> 

    <?php 
        $is_paid = ($data['bill']['status'] == 1);
        $border_color = $is_paid ? '#28a745' : '#dc3545'; // Xanh lá hoặc Đỏ
        $bg_color = $is_paid ? '#e8f5e9' : '#fffbfb';     // Nền xanh nhạt hoặc đỏ nhạt
        $status_text = $is_paid ? 'ĐÃ THANH TOÁN' : 'CHƯA THANH TOÁN';
        $status_icon = $is_paid ? 'fa-check-circle' : 'fa-exclamation-circle';
    ?>

    <div class="bottom-section-bill">
        <div class="box-card" style="border-left: 8px solid <?php echo e($border_color); ?>; background: <?php echo e($bg_color); ?>;">
            <div class="box-header">
                <span style="color: <?php echo e($border_color); ?>; font-size: 1.3em;">
                    <i class="fas <?php echo e($status_icon); ?>"></i> 
                    HÓA ĐƠN T<?php echo date('m/Y'); ?> - <?php echo e($status_text); ?>
                </span>
                
                <div style="display: flex; gap: 10px;">
                    <button onclick="document.getElementById('receiptModal').style.display='flex'" 
                            style="padding: 8px 15px; background: #17a2b8; color: white; border: none; border-radius: 4px; font-weight: bold; cursor: pointer; height: 38px; display: flex; align-items: center; gap: 5px;">
                        <i class="fas fa-print"></i> Hóa đơn
                    </button>

                    <?php if(!$is_paid): ?>
                        <button type="button" onclick="document.getElementById('paymentConfirmModal').style.display='flex'" 
                                style="padding: 8px 15px; background: #28a745; color: white; border: none; border-radius: 4px; font-weight: bold; cursor: pointer; height: 38px; display: flex; align-items: center; gap: 5px;">
                            <i class="fas fa-money-bill-wave"></i> Xác nhận Đã thu
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            
            <div class="bill-container">
                <div class="bill-col">
                    <div class="bill-row"><span><i class="fas fa-home" style="width: 20px;"></i> Tiền thuê phòng:</span><b><?php echo number_format($data['bill']['rent'] ?? 0); ?> đ</b></div>
                    <div class="bill-row"><span><i class="fas fa-parking" style="width: 20px;"></i> Phí gửi xe:</span><b><?php echo number_format($data['bill']['vehicle'] ?? 0); ?> đ</b></div>
                </div>
                <div class="bill-col">
                    <div class="bill-row"><span><i class="fas fa-tint" style="width: 20px;"></i> Tiền Nước:</span><b style="color: #0d6efd;"><?php echo number_format($data['bill']['water'] ?? 0); ?> đ</b></div>
                    <div class="bill-row"><span><i class="fas fa-building" style="width: 20px;"></i> Phí Quản lý:</span><b style="color: #fd7e14;"><?php echo number_format($data['bill']['management'] ?? 0); ?> đ</b></div>
                </div>
                <div class="bill-col">
                    <div class="bill-row"><span><i class="fas fa-wifi" style="width: 20px;"></i> Dịch vụ khác:</span><b><?php echo number_format($data['bill']['service'] ?? 0); ?> đ</b></div>
                    <div class="bill-row" style="color: #999; font-style: italic;"><span><i class="fas fa-bolt" style="width: 20px;"></i> Tiền Điện:</span><span>Thu trực tiếp bởi EVN</span></div>
                </div>
            </div>

            <div class="bill-total-area">
                <span class="bill-total-text">TỔNG CỘNG PHẢI THU:</span>
                <span class="bill-total-num" style="color: <?php echo e($border_color); ?>;">
                    <?php echo number_format($data['bill']['total'] ?? 0); ?> đ
                </span>
            </div>
        </div>
    </div>
</div>

<div id="receiptModal" class="custom-modal">
    <div class="modal-content">
        <button onclick="document.getElementById('receiptModal').style.display='none'" class="no-print" style="position: absolute; right: 10px; top: 10px; border: none; background: none; font-size: 1.5em; cursor: pointer;">&times;</button>
        
        <div class="receipt-body">
            <div class="receipt-details">
                <div class="receipt-title">PHIẾU THU TIỀN NHÀ</div>
                <div style="text-align: center; color: #666; margin-bottom: 20px; font-style: italic;">Tháng <?php echo date('m/Y'); ?></div>
                
                <div class="receipt-line"><span>Phòng:</span> <b><?php echo e($data['room']->full_room_name); ?></b></div>
                <div class="receipt-line"><span>Khách thuê:</span> <b><?php echo e($data['head']->fullname ?? 'Khách'); ?></b></div>
                
                <div class="receipt-line header">CHI TIẾT THANH TOÁN</div>
                
                <div class="receipt-line"><span>Tiền phòng:</span> <span><?php echo number_format($data['bill']['rent']); ?></span></div>
                <div class="receipt-line"><span>Tiền nước:</span> <span><?php echo number_format($data['bill']['water']); ?></span></div>
                <div class="receipt-line"><span>Phí quản lý:</span> <span><?php echo number_format($data['bill']['management']); ?></span></div>
                <div class="receipt-line"><span>Gửi xe:</span> <span><?php echo number_format($data['bill']['vehicle']); ?></span></div>
                <div class="receipt-line"><span>Dịch vụ khác:</span> <span><?php echo number_format($data['bill']['service']); ?></span></div>
                
                
                <div class="receipt-total">TỔNG: <?php echo number_format($data['bill']['total']); ?> VNĐ</div>
                <div style="margin-top: 30px; font-size: 0.85em; font-style: italic; color: #666;">
                    * Nội dung CK: <b><?php echo e($memo); ?></b>
                </div>
            </div>
            
            <div class="receipt-qr">
                <div style="font-weight: bold; margin-bottom: 10px; color: #004085;">THANH TOÁN</div>
                <div style="font-size: 0.9em; text-align: center; color: #555;">Chức năng thanh toán QR chưa được cấu hình trong bản demo.</div>
            </div>
        </div>

        <div style="padding: 15px; background: #eee; text-align: right;" class="no-print">
            <button onclick="window.print()" style="padding: 10px 25px; background: #28a745; color: white; border: none; border-radius: 4px; font-weight: bold; cursor: pointer; margin-right: 10px;"><i class="fas fa-print"></i> IN PHIẾU</button>
            <button onclick="document.getElementById('receiptModal').style.display='none'" style="padding: 10px 20px; background: #6c757d; color: white; border: none; border-radius: 4px; font-weight: bold; cursor: pointer;">Đóng</button>
        </div>
    </div>
</div>

<div id="serviceAssignModal" class="custom-modal">
    <div class="modal-content">
        <div style="border-bottom: 1px solid #eee; padding-bottom: 10px; margin-bottom: 15px; display: flex; justify-content: space-between;">
            <h3 style="margin: 0; color: #CF4B00;">Đăng ký Dịch vụ</h3>
            <span onclick="document.getElementById('serviceAssignModal').style.display='none'" style="cursor: pointer; font-size: 1.5em;">&times;</span>
        </div>
        <form action="<?php echo URLROOT; ?>/residents/save_services" method="POST">
            <?php Csrf::field(); ?>
            <input type="hidden" name="room_id" value="<?php echo e($data['room']->id ?? ''); ?>">
            <div style="max-height: 300px; overflow-y: auto; margin-bottom: 20px;">
                <?php if(empty($data['all_services'])): ?><p style="color: #999; text-align: center;">Chưa có dịch vụ nào.</p>
                <?php else: ?><table style="width: 100%;"><?php foreach($data['all_services'] as $sv): 
                    $is_checked = '';
                    if(!empty($data['registered_services'])) { foreach($data['registered_services'] as $reg) { if($reg->id == $sv->id) { $is_checked = 'checked'; break; } } }
                ?><tr style="border-bottom: 1px solid #f0f0f0;"><td style="padding: 10px 0; width: 30px;"><input type="checkbox" name="services[]" value="<?php echo e($sv->id); ?>" <?php echo e($is_checked); ?> style="transform: scale(1.3); cursor: pointer;"></td><td style="padding: 10px 0; font-weight: bold; color: #333;"><?php echo e($sv->name); ?></td><td style="padding: 10px 0; text-align: right; color: #28a745; font-weight: bold;"><?php echo number_format($sv->price); ?></td></tr><?php endforeach; ?></table><?php endif; ?>
            </div>
            <div style="text-align: right;"><button type="submit" class="btn-save" style="background: #CF4B00; color: white; padding: 10px 25px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer;">Lưu thay đổi</button></div>
        </form>
    </div>
</div>

<div id="deleteConfirmModal" class="custom-modal">
    <div class="modal-content" style="width: 400px; text-align: center;">
        <div style="margin-bottom: 15px; font-size: 3em; color: #dc3545;"><i class="fas fa-exclamation-circle"></i></div>
        <h3 style="margin: 0 0 10px; color: #333;">Xác nhận xóa?</h3>
        <p style="color: #666; margin-bottom: 25px;">Bạn có chắc chắn muốn xóa phương tiện này khỏi hệ thống không?</p>
        <div style="display: flex; justify-content: center; gap: 10px;"><button onclick="closeDeleteModal()" class="btn-cancel" style="padding: 10px 20px; background: #eee; border: none; border-radius: 6px; cursor: pointer;">Hủy bỏ</button><form id="deleteVehicleForm" method="post" style="margin:0;"><?php Csrf::field(); ?><button type="submit" style="padding: 10px 20px; background: #dc3545; color: white; border: none; border-radius: 6px; text-decoration: none; font-weight: bold; cursor: pointer; width: auto;">Đồng ý Xóa</button></form></div>
    </div>
</div>

<div id="paymentConfirmModal" class="custom-modal">
    <div class="modal-content" style="width: 450px; text-align: center;">
        
        <form action="<?php echo URLROOT; ?>/residents/confirm_payment" method="POST">
            <?php Csrf::field(); ?>
            <input type="hidden" name="room_id" value="<?php echo e($data['room']->id); ?>">
            <input type="hidden" name="month" value="<?php echo e($data['utility']['month']); ?>">
            <input type="hidden" name="total_money" value="<?php echo e($data['bill']['total']); ?>">

            <div style="margin-bottom: 15px; font-size: 3em; color: #28a745;">
                <i class="fas fa-check-circle"></i>
            </div>
            
            <h3 style="margin: 0 0 10px; color: #333;">Xác nhận thu tiền?</h3>
            <p style="color: #666; margin-bottom: 25px;">
                Bạn xác nhận cư dân <b>đã chuyển khoản đủ</b> số tiền:<br>
                <b style="color: #dc3545; font-size: 1.2em;"><?php echo number_format($data['bill']['total']); ?> đ</b> ?
            </p>
            
            <div style="display: flex; justify-content: center; gap: 10px;">
                <button type="button" onclick="document.getElementById('paymentConfirmModal').style.display='none'" class="btn-cancel" style="padding: 10px 20px; background: #eee; border: none; border-radius: 6px; cursor: pointer; font-weight: bold;">Hủy bỏ</button>
                
                <button type="submit" class="btn-confirm" style="padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer;">Đồng ý</button>
            </div>
        </form>
        </div>
</div>

<script>
    function openDeleteModal(url) { document.getElementById('deleteVehicleForm').action = url; document.getElementById('deleteConfirmModal').style.display = 'flex'; }
    function closeDeleteModal() { document.getElementById('deleteConfirmModal').style.display = 'none'; }
    
    window.onclick = function(event) {
        var modalService = document.getElementById('serviceAssignModal');
        var modalDelete = document.getElementById('deleteConfirmModal');
        var modalReceipt = document.getElementById('receiptModal');
        if (event.target == modalService) modalService.style.display = "none";
        if (event.target == modalDelete) modalDelete.style.display = "none";
        if (event.target == modalReceipt) modalReceipt.style.display = "none";
    }

    function calculateManagementFee() {
        var area = document.getElementById('auto_area').value;
        var price = document.getElementById('auto_price').value;
        var numArea = area ? parseFloat(area) : 0;
        var numPrice = price ? parseFloat(price) : 0;
        var total = numArea * numPrice;
        var formattedTotal = new Intl.NumberFormat('vi-VN').format(total);
        document.getElementById('auto_total').innerText = formattedTotal + ' đ';
    }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>