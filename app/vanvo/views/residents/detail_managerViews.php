<?php
// --- 1. LOGIC PHP & CẤU HÌNH (GIỮ NGUYÊN TỪ FILE ADMIN) ---
// Bản demo chưa cấu hình thanh toán: không có tài khoản ngân hàng, không gọi dịch vụ QR bên ngoài.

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
    return str_replace(' ', '', $str);
}

$resident_name = isset($data['head']) ? clean_str($data['head']->fullname) : 'CuDan';
$room_num = $data['room']->full_room_name;
$quote = $data['quote'];
$meter = $quote['meter'];
$items = $quote['items'];
$bill = $data['bill'];
$state = BillingService::state($bill);
$stored = in_array($state, ['issued', 'paid'], true) ? BillingService::snapshot($bill) : null;
$locked = BillingService::locksReading($bill);
// Before issuing: today's calculation. Afterwards: only what was stored.
$items = $state === 'none' ? $quote['items'] : ($stored['items'] ?? null);
$shown_total = $state === 'none' ? $quote['total'] : ($state === 'unverified' ? null : (int)$bill->total_money);
$water_lines = $state === 'none' ? $quote['water_lines'] : ($stored['water']['lines'] ?? []);
$shown_opening = $locked ? ($stored['water']['opening'] ?? $meter['stored_opening']) : $meter['opening'];
$shown_closing = $locked ? ($stored['water']['closing'] ?? $meter['closing']) : $meter['closing'];
$shown_usage = $locked ? ($shown_opening === null || $shown_closing === null ? null : $shown_closing - $shown_opening) : $meter['usage'];
$item_labels = ['rent' => ['fa-home', 'Tiền phòng'], 'water' => ['fa-tint', 'Tiền Nước'], 'service' => ['fa-concierge-bell', 'Dịch vụ'],
    'vehicle' => ['fa-parking', 'Phí gửi xe'], 'management' => ['fa-broom', 'Phí Quản lý']];
$period_label = BillingPeriod::label($data['period']);
$bill_date = str_replace('/', '-', $period_label);
// Unknown amounts are shown as a dash, never as 0.
$money = function ($value) { return $value === null ? '—' : number_format($value) . ' đ'; };
$memo = "{$resident_name} _ {$room_num} _ T{$bill_date}";
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quản lý: <?php echo e($data['room']->full_room_name); ?></title>
    <link href="<?php echo URLROOT; ?>/public/vendor/quicksand/quicksand.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo URLROOT; ?>/public/vendor/fontawesome/css/all.min.css">
    
    <style>
        /* --- STYLE MANAGER (SIDEBAR + MODERN UI) --- */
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

        /* MAIN CONTENT */
        .main-content { flex: 1; padding: 30px; overflow-y: auto; display: flex; flex-direction: column; background: #eef2f5; }
        
        /* HEADER */
        .page-header { background: #34495e; color: white; padding: 15px 20px; border-radius: 8px 8px 0 0; display: flex; align-items: center; justify-content: space-between; }
        .room-title { font-size: 1.2rem; font-weight: bold; }
        .badge-status { background: white; color: #5d7580; padding: 3px 10px; border-radius: 12px; font-size: 0.8rem; margin-left: 10px; font-weight: bold;}

        /* LAYOUT GRID 2 CỘT */
        .detail-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-top: 20px; }
        .col-left { display: flex; flex-direction: column; gap: 20px; }
        .col-right { display: flex; flex-direction: column; gap: 20px; }

        /* CARD BOX (GIỐNG ADMIN NHƯNG MODERN HƠN) */
        .card-box { background: white; border-radius: 10px; padding: 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); border: 1px solid white; position: relative; }
        .card-title { font-size: 1rem; font-weight: bold; color: #2c3e50; margin-bottom: 15px; border-bottom: 2px solid #f0f0f0; padding-bottom: 10px; display: flex; align-items: center; gap: 10px; justify-content: space-between; }
        .card-title i { color: #5d7580; }

        /* ELEMENTS TỪ FILE ADMIN ĐƯỢC STYLE LẠI CHO MANAGER */
        .water-table { width: 100%; font-size: 0.9em; border-collapse: collapse; margin-top: 10px; }
        .water-table th { text-align: left; padding: 8px; border-bottom: 1px solid #eee; color: #7f8c8d; }
        .water-table td { padding: 8px; border-bottom: 1px dashed #eee; color: #444; }
        .form-control { width: 100%; padding: 8px 12px; border: 1px solid #ddd; border-radius: 6px; outline: none; }
        
        .price-config { display: flex; gap: 10px; background: #f9f9f9; padding: 10px; border-radius: 8px; margin-bottom: 10px; border: 1px dashed #ddd; }
        .price-col { flex: 1; } 
        .price-col label { font-size: 0.75rem; color: #888; display: block; margin-bottom: 3px; }
        
        /* BILL STYLES */
        .bill-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-bottom: 15px; }
        .bill-item { display: flex; justify-content: space-between; font-size: 0.9rem; color: #555; padding: 5px 0; border-bottom: 1px dashed #eee; }
        .bill-item b { color: #333; }
        .total-bill-display { font-size: 1.8rem; color: #c0392b; font-weight: 700; text-align: right; }

        /* MODAL (Copy y nguyên CSS Modal từ Admin sang đây) */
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

        @media print {
            body * { visibility: hidden; }
            #receiptModal, #receiptModal * { visibility: visible; }
            #receiptModal { position: absolute; left: 0; top: 0; width: 100%; height: 100%; background: white; z-index: 99999; display: block !important; }
            .modal-content { box-shadow: none; border: none; width: 100% !important; }
            .no-print { display: none !important; }
        }

        /* Buttons */
        .btn-update { font-size: 0.8rem; color: #7f8c8d; text-decoration: none; border: 1px solid #ddd; padding: 2px 8px; border-radius: 4px; }
        .btn-blue { background: #3498db; color: white; border: none; padding: 0 15px; border-radius: 6px; cursor: pointer; font-weight: bold; }
        .btn-confirm-pay { background: #27ae60; color: white; border: none; padding: 8px 15px; border-radius: 6px; font-weight: bold; cursor: pointer; float: right; margin-left: 10px; display: flex; align-items: center; gap: 5px; }
        .btn-print { background: #95a5a6; color: white; border: none; padding: 8px 15px; border-radius: 6px; font-weight: bold; cursor: pointer; float: right; display: flex; align-items: center; gap: 5px; }
    </style>
</head>
<body>

    <?php 
        $active = 'apartments'; 
        require_once APPROOT . '/views/inc/sidebar_manager.php'; 
    ?>

    <div class="main-content">
        
        <div class="page-header">
            <div class="room-title">
                Phòng <?php echo e($data['room']->full_room_name); ?>
                <span class="badge-status"><?php echo e(['rented' => 'Đang thuê', 'maintenance' => 'Bảo trì'][$data['room']->status] ?? 'Trống'); ?></span>
            </div>
            <a href="<?php echo URLROOT; ?>/apartments/dashboard/<?php echo (int)$data['room']->id; ?>" style="color: white; text-decoration: none; font-size: 0.9em; margin-left: auto; margin-right: 18px;">
                <i class="fas fa-chart-pie"></i> Dashboard căn hộ
            </a>
            <a href="<?php echo URLROOT; ?>/apartments?building_id=<?php echo e($data['room']->building_id); ?>" style="color: white; text-decoration: none; font-size: 0.9em;">
                <i class="fas fa-arrow-left"></i> Quay lại
            </a>
        </div>

        <?php flash('msg_flash'); ?>

        <div class="detail-grid">
            
            <div class="col-left">
                
                <div class="card-box">
                    <div class="card-title">
                        <span><i class="fas fa-users"></i> Thông tin cư dân</span>
                        <?php if(!empty($data['head'])): ?>
                            <a href="<?php echo URLROOT; ?>/residents/edit/<?php echo e($data['head']->id); ?>?building_id=<?php echo e($data['room']->building_id); ?>" class="btn-update"><i class="fas fa-edit"></i> Cập nhật</a>
                        <?php endif; ?>
                    </div>
                    <?php if(!empty($data['head'])): ?>
                        <div style="display: flex; gap: 15px; align-items: center;">
                            <img src="<?php echo URLROOT; ?>/public/images/avatars/default_user.png" style="width: 60px; height: 60px; border-radius: 50%; background: #eee;">
                            <div>
                                <div style="font-weight: bold; font-size: 1.1em; color: #333;"><?php echo e($data['head']->fullname); ?> <span style="background: #27ae60; color: white; padding: 2px 6px; border-radius: 4px; font-size: 0.7em;">Chủ hộ</span></div>
                                <div style="color: #555; font-size: 0.95em;"><i class="fas fa-phone-alt"></i> <?php echo e($data['head']->phone); ?></div>
                                <div style="color: #777; font-size: 0.9em;"><i class="far fa-envelope"></i> <?php echo e($data['head']->email); ?></div>
                            </div>
                        </div>
                        <?php if(!empty($data['residents'])): ?>
                            <div style="margin-top: 15px; border-top: 1px dashed #eee; padding-top: 10px;">
                                <?php foreach($data['residents'] as $res): if($res->id == $data['head']->id) continue; ?>
                                    <div style="font-size: 0.9em; color: #555; display: flex; justify-content: space-between; margin-top: 5px;">
                                        <span>- <?php echo e($res->fullname); ?></span>
                                        <span style="color: #888;"><?php echo e($res->phone); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <div style="text-align: center; color: #999; font-style: italic;">Chưa có thông tin chủ hộ.</div>
                    <?php endif; ?>
                </div>

                <div class="card-box">
                    <div class="card-title"><span><i class="fas fa-tint"></i> Quản lý Nước T<?php echo e($period_label); ?></span></div>

                    <form action="<?php echo URLROOT; ?>/residents/save_utility" method="POST">
                        <?php Csrf::field(); ?>
                        <input type="hidden" name="room_id" value="<?php echo e($data['room']->id); ?>">
                        <input type="hidden" name="month" value="<?php echo e($data['period']); ?>">

                        <div style="display: flex; gap: 10px; margin-bottom: 15px;">
                            <div style="flex: 1;">
                                <label style="font-size: 0.8em; font-weight: bold; color: #555;">Số cũ (m³):</label>
                                <?php if(!$locked && $meter['opening_source'] === 'manual'): ?>
                                    <input type="number" name="water_old" class="form-control" min="<?php echo e($meter['floor'] ?? 0); ?>" step="1" value="<?php echo e($meter['opening']); ?>" placeholder="Chỉ số đầu kỳ">
                                <?php else: ?>
                                    <input type="text" id="water_opening" class="form-control" readonly style="background: #eee;" value="<?php echo e($shown_opening); ?>">
                                <?php endif; ?>
                            </div>
                            <div style="flex: 1;">
                                <label style="font-size: 0.8em; font-weight: bold; color: #555;">Số mới (m³):</label>
                                <?php if(!$locked): ?>
                                    <input type="number" name="water_new" class="form-control" min="0" step="1" value="<?php echo e($meter['closing']); ?>" style="border-color: #3498db; color: #3498db; font-weight: bold;">
                                <?php else: ?>
                                    <input type="text" class="form-control" readonly style="background: #eee;" value="<?php echo e($shown_closing); ?>">
                                <?php endif; ?>
                            </div>
                            <div style="flex: 1;">
                                <label style="font-size: 0.8em; font-weight: bold; color: #555;">Tiêu thụ (m³):</label>
                                <input type="text" id="water_usage" class="form-control" readonly style="background: #eee;" value="<?php echo e($shown_usage ?? '—'); ?>">
                            </div>
                            <?php if(!$locked || Auth::isAdmin()): ?>
                                <button type="submit" class="btn-blue" style="margin-top: 19px;"><i class="fas fa-save"></i></button>
                            <?php endif; ?>
                        </div>
                        <?php if($locked): ?>
                            <div style="font-size: 0.8rem; color: #888; margin-bottom: 10px;">Hóa đơn kỳ này đã phát hành hoặc đã thu: chỉ số nước đã khóa.</div>
                        <?php endif; ?>
                        <?php if($meter['warning'] !== null): ?>
                            <div id="water-warning" style="font-size: 0.85rem; color: #c0392b; margin-bottom: 10px;"><i class="fas fa-exclamation-triangle"></i> <?php echo e($meter['warning']); ?></div>
                        <?php endif; ?>

                        <div class="price-config">
                            <?php foreach(['price_lv1' => 'Mức 1', 'price_lv2' => 'Mức 2', 'price_lv3' => 'Ngoài'] as $field => $title): ?>
                                <div class="price-col"><label><?php echo e($title); ?> (đ/m³)</label><input type="number" name="<?php echo e($field); ?>" class="form-control" min="0" step="1" <?php echo Auth::isAdmin() ? '' : 'readonly'; ?> value="<?php echo e($quote['water_prices'][(int)substr($field, -1) - 1] ?? ''); ?>" style="padding: 5px; font-size: 0.9em;"></div>
                            <?php endforeach; ?>
                        </div>
                        <div style="font-size: 0.75rem; color: #888; font-style: italic; margin-bottom: 10px;">* Đơn giá áp dụng cho tòa nhà này. Định mức: <?php echo e($quote['members']); ?> người.</div>

                        <?php if(!empty($water_lines)): ?>
                            <table class="water-table">
                                <thead><tr><th>Mức</th><th style="text-align: center;">SL</th><th style="text-align: right;">Đơn giá</th><th style="text-align: right;">Thành tiền</th></tr></thead>
                                <tbody>
                                    <?php foreach($water_lines as $row): ?>
                                    <tr>
                                        <td><?php echo e($row['name']); ?></td>
                                        <td style="text-align: center; font-weight: bold;"><?php echo e($row['vol']); ?></td>
                                        <td style="text-align: right;"><?php echo number_format($row['price']); ?></td>
                                        <td style="text-align: right;"><?php echo number_format($row['total']); ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <tr style="font-weight: bold; color: #2980b9; background: #f0f8ff;">
                                        <td colspan="3" style="text-align: right; border-bottom: none;">TỔNG TIỀN NƯỚC:</td>
                                        <td style="text-align: right; border-bottom: none;"><?php echo e($money($items['water'])); ?></td>
                                    </tr>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </form>
                </div>

                <?php
                    $status_color = ['none' => '#c0392b', 'issued' => '#d35400', 'paid' => '#27ae60', 'unverified' => '#8e44ad'][$state];
                    $status_text = ['none' => 'CHƯA PHÁT HÀNH', 'issued' => 'ĐÃ PHÁT HÀNH, CHƯA THANH TOÁN', 'paid' => 'ĐÃ THANH TOÁN', 'unverified' => 'CẦN XÁC MINH'][$state];
                ?>
                <div class="card-box" id="bill-card" style="border-top: 5px solid <?php echo e($status_color); ?>;">
                    <div class="card-title" style="color: <?php echo e($status_color); ?>;">
                        <span><i class="fas fa-file-invoice-dollar"></i> HÓA ĐƠN T<?php echo e($period_label); ?> - <?php echo e($status_text); ?></span>
                    </div>

                    <?php if($state === 'unverified'): ?>
                        <div style="color: #8e44ad; margin-bottom: 10px;">Hóa đơn cũ ghi <?php echo e($money((int)$bill->total_money)); ?> (chưa xác minh). Hệ thống không có căn cứ tính số tiền này nên không cho xác nhận thu. Cần đối chiếu thủ công.</div>
                    <?php else: ?>
                        <?php if($state === 'paid'): ?>
                            <div style="color: #555; margin-bottom: 10px;">Đã thu ngày <?php echo e($bill->paid_at ? date('d/m/Y H:i', strtotime($bill->paid_at)) : '—'); ?>.<?php echo $stored ? '' : ' Hóa đơn cũ: không lưu chi tiết từng khoản.'; ?></div>
                        <?php elseif($state === 'issued'): ?>
                            <div style="color: #555; margin-bottom: 10px;">Phát hành ngày <?php echo e(date('d/m/Y H:i', strtotime($bill->issued_at))); ?>. Số tiền đã cố định.</div>
                        <?php endif; ?>
                        <?php if($items !== null): ?>
                            <div class="bill-grid">
                                <?php foreach($item_labels as $key => [$icon, $label]): ?>
                                    <div class="bill-item"><span><i class="fas <?php echo e($icon); ?>"></i> <?php echo e($label); ?>:</span> <b><?php echo e($money($items[$key])); ?></b></div>
                                <?php endforeach; ?>
                                <div class="bill-item"><span><i class="fas fa-bolt"></i> Tiền Điện:</span> <span style="font-style: italic; color: #999;">Thu trực tiếp bởi EVN</span></div>
                            </div>
                        <?php endif; ?>
                        <?php if($state === 'none' && $quote['problems']): ?>
                            <ul id="bill-problems" style="color: #c0392b; font-size: 0.85rem; margin: 0 0 12px 18px;">
                                <?php foreach($quote['problems'] as $problem): ?><li><?php echo e($problem); ?></li><?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    <?php endif; ?>

                    <div style="border-top: 1px dashed #ddd; padding-top: 15px; display: flex; justify-content: space-between; align-items: center;">
                        <div>
                            <span style="font-size: 0.9rem; color: #666;">TỔNG CỘNG:</span>
                            <div class="total-bill-display"><?php echo e($money($shown_total)); ?></div>
                        </div>
                        <div>
                            <button class="btn-print" onclick="document.getElementById('receiptModal').style.display='flex'"><i class="fas fa-print"></i> Hóa đơn</button>
                            <?php if($state === 'paid'): ?>
                                <button class="btn-confirm-pay" style="background: #ccc; cursor: default;">Đã thanh toán</button>
                            <?php elseif($state === 'issued'): ?>
                                <button class="btn-confirm-pay" onclick="document.getElementById('paymentConfirmModal').style.display='flex'">
                                    <i class="fas fa-check-circle"></i> Xác nhận Thu
                                </button>
                            <?php elseif($state === 'none' && $shown_total !== null): ?>
                                <button class="btn-confirm-pay" style="background: #d35400;" onclick="document.getElementById('issueModal').style.display='flex'">
                                    <i class="fas fa-file-signature"></i> Phát hành hóa đơn
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if($data['earlier_bills']): ?>
                <div class="card-box" id="earlier-bills">
                    <div class="card-title"><span><i class="fas fa-history"></i> Hóa đơn các kỳ trước</span></div>
                    <table class="water-table">
                        <thead><tr><th>Kỳ</th><th style="text-align: right;">Số tiền</th><th>Trạng thái</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach($data['earlier_bills'] as $old): $old_state = BillingService::state($old); ?>
                            <tr data-period="<?php echo e($old->month); ?>">
                                <td><?php echo e(BillingPeriod::label($old->month)); ?></td>
                                <td style="text-align: right;"><?php echo e($money((int)$old->total_money)); ?></td>
                                <td><?php echo e($old_state === 'paid' ? 'Đã thu ' . ($old->paid_at ? date('d/m/Y', strtotime($old->paid_at)) : '') : ($old_state === 'issued' ? 'Chưa thu' : 'Cần xác minh')); ?></td>
                                <td style="text-align: right;">
                                    <?php if($old_state === 'issued'): ?>
                                    <form action="<?php echo URLROOT; ?>/residents/confirm_payment" method="POST" style="margin: 0;">
                                        <?php Csrf::field(); ?>
                                        <input type="hidden" name="room_id" value="<?php echo e($data['room']->id); ?>">
                                        <input type="hidden" name="month" value="<?php echo e($old->month); ?>">
                                        <input type="hidden" name="total_money" value="<?php echo e((int)$old->total_money); ?>">
                                        <button type="submit" class="btn-blue" style="padding: 4px 10px;" data-confirm="Xác nhận đã nhận đủ <?php echo e($money((int)$old->total_money)); ?> cho kỳ <?php echo e(BillingPeriod::label($old->month)); ?>?" onclick="return confirm(this.dataset.confirm)">Xác nhận thu</button>
                                    </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>

            <div class="col-right">
                
                <div class="card-box" style="border-left: 4px solid #9b59b6;">
                    <div class="card-title">
                        <span><i class="fas fa-motorcycle"></i> Phương tiện</span>
                        <span style="font-size: 0.8em; background: #f3e5f5; color: #6f42c1; padding: 2px 8px; border-radius: 10px;"><?php echo e(count($data['vehicles'])); ?> xe</span>
                    </div>
                    <?php if(empty($data['vehicles'])): ?>
                        <div style="text-align: center; color: #999; font-style: italic;">Chưa có xe.</div>
                    <?php else: ?>
                        <table style="width: 100%; font-size: 0.9em; border-collapse: collapse;">
                            <?php foreach($data['vehicles'] as $v): ?>
                            <tr style="border-bottom: 1px dashed #eee;">
                                <td style="padding: 8px 0;"><b><?php echo e($v->license_plate); ?></b><br><span style="color:#888; font-size: 0.85em;"><?php echo e($v->brand); ?></span></td>
                                <td style="text-align: right; color: #555; font-weight: bold;"><?php echo e($money($v->parking_fee)); ?></td>
                                <td style="text-align: right; width: 20px;"><a href="javascript:void(0)" onclick="openDeleteModal('<?php echo URLROOT; ?>/residents/delete_vehicle/<?php echo (int)$v->id; ?>')" style="color: #dc3545;"><i class="fas fa-times"></i></a></td>
                            </tr>
                            <?php endforeach; ?>
                        </table>
                    <?php endif; ?>
                    <?php if(!empty($data['head'])): ?>
                        <div style="text-align: center; margin-top: 10px; padding-top: 10px; border-top: 1px dashed #eee;">
                            <a href="<?php echo URLROOT; ?>/residents/edit/<?php echo e($data['head']->id); ?>?building_id=<?php echo e($data['room']->building_id); ?>#vehicle-section" style="color: #9b59b6; font-size: 0.85em; font-weight: bold; text-decoration: none;">+ Đăng ký xe</a>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card-box" style="border-left: 4px solid #2ecc71;">
                    <div class="card-title"><span><i class="fas fa-building"></i> Phí Quản lý</span></div>
                    <form action="<?php echo URLROOT; ?>/residents/save_management" method="POST">
                        <?php Csrf::field(); ?>
                        <input type="hidden" name="room_id" value="<?php echo e($data['room']->id); ?>">
                        <div style="display: flex; gap: 5px; margin-bottom: 10px;">
                            <div style="flex: 1;"><label style="font-size: 0.75em; color: #888;">Diện tích</label><input type="text" id="auto_area" value="<?php echo e($data['room']->area); ?>" class="form-control" readonly style="background: #eee;"></div>
                            <div style="flex: 1.5;"><label style="font-size: 0.75em; color: #888;">Đơn giá</label><input type="number" name="management_price" id="auto_price" value="<?php echo e($data['room']->management_price); ?>" class="form-control" oninput="calculateManagementFee()"></div>
                            <button type="submit" class="btn-blue" style="margin-top: 18px; background: #27ae60;"><i class="fas fa-save"></i></button>
                        </div>
                        <div style="text-align: right; font-size: 0.9rem;">Thành tiền: <b id="auto_total" style="color: #27ae60;"><?php echo e($money($quote['items']['management'])); ?></b></div>
                    </form>
                </div>

                <div class="card-box" style="border-left: 4px solid #e67e22;">
                    <div class="card-title">
                        <span><i class="fas fa-concierge-bell"></i> Dịch vụ khác</span>
                        <button onclick="document.getElementById('serviceAssignModal').style.display='flex'" style="border: none; background: none; color: #555; cursor: pointer; font-size: 0.9em;"><i class="fas fa-cog"></i> Cài đặt</button>
                    </div>
                    <?php if(empty($data['registered_services'])): ?>
                        <div style="text-align: center; color: #ccc;">Chưa đăng ký.</div>
                    <?php else: ?>
                        <ul style="list-style: none; padding: 0;">
                            <?php foreach($data['registered_services'] as $sv): ?>
                                <li style="display: flex; justify-content: space-between; font-size: 0.9em; padding: 5px 0; border-bottom: 1px dashed #eee;">
                                    <span><?php echo e($sv->name); ?></span>
                                    <b><?php echo number_format($sv->price); ?></b>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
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
                    <div style="text-align: center; color: #666; margin-bottom: 20px; font-style: italic;">Tháng <?php echo e($period_label); ?></div>
                    <div class="receipt-line"><span>Phòng:</span> <b><?php echo e($data['room']->full_room_name); ?></b></div>
                    <div class="receipt-line"><span>Khách thuê:</span> <b><?php echo e($data['head']->fullname ?? 'Khách'); ?></b></div>
                    <div class="receipt-line header">CHI TIẾT THANH TOÁN</div>
                    <div class="receipt-line"><span>Trạng thái:</span> <span><?php echo e($status_text); ?></span></div>
                    <?php if($items !== null): foreach($item_labels as $key => [$icon, $label]): ?>
                        <div class="receipt-line"><span><?php echo e($label); ?>:</span> <span><?php echo e($money($items[$key])); ?></span></div>
                    <?php endforeach; endif; ?>
                    <div class="receipt-total">TỔNG: <?php echo e($money($shown_total)); ?></div>
                    <div style="margin-top: 30px; font-size: 0.85em; font-style: italic; color: #666;">* Nội dung CK: <b><?php echo e($memo); ?></b></div>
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
                <h3 style="margin: 0; color: #e67e22;">Đăng ký Dịch vụ</h3>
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
                <div style="text-align: right;"><button type="submit" style="background: #e67e22; color: white; padding: 10px 25px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer;">Lưu thay đổi</button></div>
            </form>
        </div>
    </div>

    <div id="deleteConfirmModal" class="custom-modal">
        <div class="modal-content" style="width: 400px; text-align: center;">
            <div style="margin-bottom: 15px; font-size: 3em; color: #dc3545;"><i class="fas fa-exclamation-circle"></i></div>
            <h3 style="margin: 0 0 10px; color: #333;">Xác nhận xóa?</h3>
            <p style="color: #666; margin-bottom: 25px;">Bạn có chắc chắn muốn xóa phương tiện này?</p>
            <div style="display: flex; justify-content: center; gap: 10px;"><button onclick="closeDeleteModal()" style="padding: 10px 20px; background: #eee; border: none; border-radius: 6px; cursor: pointer;">Hủy bỏ</button><form id="deleteVehicleForm" method="post" style="margin:0;"><?php Csrf::field(); ?><button type="submit" style="padding: 10px 20px; background: #dc3545; color: white; border: none; border-radius: 6px; text-decoration: none; font-weight: bold; cursor: pointer; width: auto;">Đồng ý Xóa</button></form></div>
        </div>
    </div>

    <?php foreach([
        ['issueModal', 'issue_bill', $state === 'none', 'Phát hành hóa đơn?', 'Sau khi phát hành, số tiền được cố định và chỉ số nước của kỳ bị khóa. Tổng:'],
        ['paymentConfirmModal', 'confirm_payment', $state === 'issued', 'Xác nhận thu tiền?', 'Xác nhận đã nhận đủ:'],
    ] as [$modal_id, $action, $available, $heading, $question]): if(!$available || $shown_total === null) continue; ?>
    <div id="<?php echo e($modal_id); ?>" class="custom-modal">
        <div class="modal-content" style="width: 450px; text-align: center;">
            <form action="<?php echo URLROOT; ?>/residents/<?php echo e($action); ?>" method="POST">
                <?php Csrf::field(); ?>
                <input type="hidden" name="room_id" value="<?php echo e($data['room']->id); ?>">
                <input type="hidden" name="month" value="<?php echo e($data['period']); ?>">
                <input type="hidden" name="total_money" value="<?php echo e($shown_total); ?>">
                <div style="margin-bottom: 15px; font-size: 3em; color: #28a745;"><i class="fas fa-check-circle"></i></div>
                <h3 style="margin: 0 0 10px; color: #333;"><?php echo e($heading); ?></h3>
                <p style="color: #666; margin-bottom: 25px;"><?php echo e($question); ?> <b style="color: #dc3545; font-size: 1.2em;"><?php echo e($money($shown_total)); ?></b></p>
                <div style="display: flex; justify-content: center; gap: 10px;">
                    <button type="button" data-modal="<?php echo e($modal_id); ?>" onclick="document.getElementById(this.dataset.modal).style.display='none'" style="padding: 10px 20px; background: #eee; border: none; border-radius: 6px; cursor: pointer; font-weight: bold;">Hủy bỏ</button>
                    <button type="submit" style="padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer;">Đồng ý</button>
                </div>
            </form>
        </div>
    </div>
    <?php endforeach; ?>
    <script>
        function openDeleteModal(url) { document.getElementById('deleteVehicleForm').action = url; document.getElementById('deleteConfirmModal').style.display = 'flex'; }
        function closeDeleteModal() { document.getElementById('deleteConfirmModal').style.display = 'none'; }
        window.onclick = function(event) {
            var ms = document.getElementById('serviceAssignModal');
            var md = document.getElementById('deleteConfirmModal');
            var mr = document.getElementById('receiptModal');
            var mp = document.getElementById('paymentConfirmModal');
            var mi = document.getElementById('issueModal');
            if (mi && event.target == mi) mi.style.display = "none";
            if (event.target == ms) ms.style.display = "none";
            if (event.target == md) md.style.display = "none";
            if (event.target == mr) mr.style.display = "none";
            if (event.target == mp) mp.style.display = "none";
        }
        function calculateManagementFee() {
            var area = document.getElementById('auto_area').value;
            var price = document.getElementById('auto_price').value;
            var numArea = area ? parseFloat(area) : 0;
            var numPrice = price ? parseFloat(price) : 0;
            var total = Math.round(Math.round(numArea * 100) * numPrice / 100);
            var formattedTotal = new Intl.NumberFormat('vi-VN').format(total);
            document.getElementById('auto_total').innerText = formattedTotal + ' đ';
        }
    </script>

</body>
</html>