<?php require_once APPROOT . '/views/inc/header.php'; ?>

<div class="wrapper main-page" style="width: 100%; max-width: 900px;">
    
    <div style="margin-bottom: 20px;">
        <a href="<?php echo URLROOT; ?>/apartments" style="color: #666;"><i class="fas fa-arrow-left"></i> Quay lại danh sách</a>
        <h2 style="color: #CF4B00; margin-top: 5px;">Tạo phòng</h2>
    </div>

    <form action="<?php echo URLROOT; ?>/apartments/add_bulk" method="post" id="genForm">
        <?php Csrf::field(); ?>
        
        <div style="display: flex; gap: 30px;">
            
            <div style="flex: 1; background: #fff; padding: 25px; border-radius: 10px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); height: fit-content;">
                <h3 style="margin-top: 0; color: #5C4033;">1. Cấu hình cơ bản</h3>
                
                <div class="form-group">
                    <label>Chọn Tòa nhà *</label>
                    <select name="building_id" id="buildingSelect" class="form-control" required onchange="updateMaxFloor()">
    <option value="" data-floors="0">-- Chọn tòa nhà --</option>
    <?php foreach($data['buildings'] as $b): ?>
        <option value="<?php echo e($b->id); ?>" 
                data-floors="<?php echo e($b->total_floors); ?>"
                <?php echo (isset($data['selected_id']) && $data['selected_id'] == $b->id) ? 'selected' : ''; ?>>
            <?php echo e($b->name); ?> (Max: <?php echo e($b->total_floors); ?> tầng)
        </option>
    <?php endforeach; ?>
</select>
                </div>

                <div style="display: flex; gap: 10px;">
                    <div class="form-group" style="flex:1">
                        <label>Từ tầng *</label>
                        <input type="number" name="start_floor" id="start_floor" value="1" min="1" required class="trigger-calc">
                    </div>
                    <div class="form-group" style="flex:1">
                        <label>Đến tầng *</label>
                        <input type="number" name="end_floor" id="end_floor" value="5" min="1" required class="trigger-calc">
                    </div>
                </div>

                <div class="form-group">
                    <label>Số phòng mỗi tầng (VD: 8) *</label>
                    <input type="number" name="rooms_per_floor" value="8" min="1" required>
                </div>

                <div style="display: flex; gap: 10px;">
                     <div class="form-group" style="flex:1">
                        <label>Loại phòng</label>
                        <select name="room_type">
                            <option value="Studio">Studio</option>
                            <option value="1PN">1 Phòng ngủ</option>
                            <option value="2PN">2 Phòng ngủ</option>
                            <option value="Duplex">Duplex</option>
                        </select>
                    </div>
                    <div class="form-group" style="flex:1">
                        <label>Diện tích (m2)</label>
                        <input type="number" name="area" value="30">
                    </div>
                </div>

                <hr>
                <div class="form-group" style="background: #e9ecef; padding: 15px; border-radius: 5px;">
                    <label style="color: #28a745; font-weight: bold;">💰 Giá thuê cơ bản (VNĐ)</label>
                    <input type="number" id="base_price" placeholder="Nhập giá chung để áp dụng..." style="font-weight: bold;">
                    <button type="button" onclick="applyBasePrice()" style="margin-top: 5px; width: 100%; padding: 5px; background: #28a745; color: white; border: none; cursor: pointer; border-radius: 3px;">
                        <i class="fas fa-check-double"></i> Áp dụng cho tất cả các tầng
                    </button>
                    <small style="color: #666;">Nhập giá vào đây rồi bấm nút để điền nhanh cho bảng bên phải.</small>
                </div>

            </div>

            <div style="flex: 1; background: #fff; padding: 25px; border-radius: 10px; box-shadow: 0 2px 5px rgba(0,0,0,0.05);">
                <h3 style="margin-top: 0; color: #5C4033;">2. Chi tiết giá theo tầng</h3>
                <p style="font-size: 0.9em; color: #666;">Bạn có thể chỉnh sửa giá riêng cho từng tầng tại đây (Tầng cao giá cao).</p>
                
                <div style="max-height: 450px; overflow-y: auto; border: 1px solid #ddd; border-radius: 5px;">
                    <table class="table" style="width: 100%; border-collapse: collapse;">
                        <thead style="background: #eee; position: sticky; top: 0;">
                            <tr>
                                <th style="padding: 10px; text-align: center; width: 80px;">Tầng</th>
                                <th style="padding: 10px; text-align: left;">Giá thuê (VNĐ)</th>
                            </tr>
                        </thead>
                        <tbody id="priceTableBody">
                            </tbody>
                    </table>
                </div>

                <button type="submit" class="btn-buy" style="width: 100%; margin-top: 20px; font-size: 1.1em;">
                    <i class="fas fa-magic"></i> Tạo Phòng Ngay
                </button>
            </div>
        </div>
    </form>
</div>

<script>
    // 1. HÀM TẠO BẢNG GIÁ
    function renderPriceTable() {
        let start = parseInt(document.getElementById('start_floor').value) || 1;
        let end = parseInt(document.getElementById('end_floor').value) || 1;
        
        if(end < start) end = start;

        const tbody = document.getElementById('priceTableBody');
        
        // Lưu giá cũ
        let currentValues = {};
        document.querySelectorAll('.price-input').forEach(input => {
            currentValues[input.dataset.floor] = input.value;
        });

        tbody.textContent = '';

        for(let i = start; i <= end; i++) {
            let val = currentValues[i] || ''; 
            const tr = tbody.appendChild(document.createElement('tr'));
            tr.style.borderBottom = '1px solid #eee';
            const label = tr.appendChild(document.createElement('td'));
            label.setAttribute('style', 'padding: 10px; text-align: center; font-weight: bold; color: #CF4B00;');
            label.textContent = 'Tầng ' + i;
            const cell = tr.appendChild(document.createElement('td'));
            cell.style.padding = '10px';
            const input = cell.appendChild(document.createElement('input'));
            input.type = 'number';
            input.name = 'price_floor[' + i + ']';
            input.className = 'price-input';
            input.dataset.floor = i;
            input.value = val;
            input.placeholder = 'Nhập giá tầng ' + i + '...';
            input.setAttribute('style', 'width: 100%; padding: 8px; border: 1px solid #ccc; border-radius: 4px;');
        }
    }

    // 2. HÀM ÁP DỤNG GIÁ CHUNG
    function applyBasePrice() {
        let basePrice = document.getElementById('base_price').value;
        if(!basePrice) return alert("Vui lòng nhập giá cơ bản trước!");
        
        document.querySelectorAll('.price-input').forEach(input => {
            input.value = basePrice;
        });
    }

    // 3. HÀM CẬP NHẬT GIỚI HẠN TẦNG (QUAN TRỌNG)
    function updateMaxFloor() {
        const select = document.getElementById('buildingSelect');
        const selectedOption = select.options[select.selectedIndex];
        
        // Lấy số tầng max từ data-floors (nếu không có thì mặc định 0)
        const maxFloors = parseInt(selectedOption.getAttribute('data-floors')) || 0;
        
        const endFloorInput = document.getElementById('end_floor');
        const startFloorInput = document.getElementById('start_floor');

        if (maxFloors > 0) {
            // Cập nhật thuộc tính max HTML
            endFloorInput.max = maxFloors;
            startFloorInput.max = maxFloors;
            
            // LOGIC SỬA LỖI: Kiểm tra ngay lập tức, nếu giá trị đang nhập > Max thì ép về Max
            if (parseInt(endFloorInput.value) > maxFloors) {
                endFloorInput.value = maxFloors;
            }
            if (parseInt(startFloorInput.value) > maxFloors) {
                startFloorInput.value = maxFloors;
            }
            
            endFloorInput.title = `Tòa nhà này chỉ có tối đa ${maxFloors} tầng`;
        }
        
        // Vẽ lại bảng giá
        renderPriceTable();
    }

    // 4. KÍCH HOẠT SỰ KIỆN KHI TRANG LOAD XONG
    document.addEventListener("DOMContentLoaded", function() {
        
        // Lắng nghe sự kiện đổi tòa nhà
        const buildingSelect = document.getElementById('buildingSelect');
        if(buildingSelect) {
            buildingSelect.addEventListener('change', updateMaxFloor);
        }

        // Lắng nghe sự kiện nhập số tầng
        document.querySelectorAll('.trigger-calc').forEach(el => {
            el.addEventListener('change', renderPriceTable);
            el.addEventListener('keyup', renderPriceTable);
            // Thêm sự kiện input để chặn ngay khi gõ
            el.addEventListener('input', function() {
                let max = parseInt(this.max);
                if(max > 0 && parseInt(this.value) > max) {
                    this.value = max; // Tự động sửa về max nếu gõ lố
                    alert("Tòa nhà này chỉ có tối đa " + max + " tầng!");
                }
            });
        });

        // QUAN TRỌNG NHẤT: CHẠY HÀM 1 LẦN NGAY KHI VÀO TRANG
        // Để xử lý trường hợp tòa nhà đã được chọn sẵn (Block D)
        updateMaxFloor();
    });
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>