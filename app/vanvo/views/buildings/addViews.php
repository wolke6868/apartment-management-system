<?php require_once APPROOT . '/views/inc/header.php'; ?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.15.2/css/selectize.bootstrap4.min.css" />

<style>
    /* Tùy chỉnh Selectize */
    .selectize-input {
        border: 1px solid #A08358 !important;
        border-radius: 8px !important;
        padding: 10px 12px !important;
        box-shadow: none !important;
        background: #fff;
        
        /* FIX LỖI NHẢY DÒNG: Buộc chữ nằm trên 1 hàng */
        white-space: nowrap !important; 
        overflow: hidden;
        text-overflow: ellipsis;
    }
    
    .selectize-input.focus {
        border-color: #CF4B00 !important;
        box-shadow: 0 0 5px rgba(207, 75, 0, 0.3) !important;
    }
    
    .selectize-dropdown {
        border: 1px solid #A08358 !important;
        border-radius: 0 0 8px 8px;
        z-index: 1000; /* Đảm bảo menu xổ xuống đè lên các phần khác */
    }

    /* Chỉnh item trong danh sách xổ xuống thoáng hơn */
    .selectize-dropdown-content .option {
        padding: 8px 12px;
        font-size: 14px;
    }
</style>

<div class="wrapper" style="width: 700px; max-width: 95%;">
    
    <h2 style="margin-top: 10px;">THÊM TÒA NHÀ MỚI</h2>
    
    <form action="<?php echo URLROOT; ?>/buildings/add" method="post">
        <?php Csrf::field(); ?>

        <?php if(!empty($data['error'])): ?>
            <div style="background: #f8d7da; color: #721c24; padding: 10px; margin-bottom: 20px; border-radius: 5px; text-align: center;">
                <?php echo e($data['error']); ?>
            </div>
        <?php endif; ?>

        <div class="form-group">
            <label>Tên Tòa nhà <span style="color:red">*</span></label>
            <input type="text" name="name" value="<?php echo e($data['name']); ?>" placeholder="VD: Landmark 81, Block A..." required>
        </div>

        <div class="form-group">
            <label>Quy tắc đặt tên phòng (Prefix)</label>
            <input type="text" name="room_prefix" value="<?php echo e($data['room_prefix']); ?>" placeholder="VD: L81 (sẽ thành L81-101)">
            <small style="color: #666; font-weight: normal; margin-top:5px; display:block;">Để trống nếu chỉ muốn dùng số (VD: 101, 102)</small>
        </div>

        <div class="form-group" style="background: #FFF8E1; padding: 15px; border-radius: 8px; border: 1px dashed #A08358;">
            <label style="color: #CF4B00; margin-bottom: 10px;"><i class="fas fa-map-marker-alt"></i> Địa chỉ Tòa nhà <span style="color:red">*</span></label>
            
            <div style="display: flex; flex-direction: column; gap: 15px; margin-bottom: 15px;">
                <select id="province" placeholder="Tỉnh/Thành phố..."></select>

                <div style="display: flex; gap: 15px;">
                    <div style="flex: 1; min-width: 0;"> <select id="district" placeholder="Quận/Huyện..."></select>
                    </div>
                    <div style="flex: 1; min-width: 0;">
                        <select id="ward" placeholder="Phường/Xã..."></select>
                    </div>
                </div>
            </div>

            <input type="text" id="street_name" placeholder="Số nhà, tên đường cụ thể..." 
                   style="width: 100%; padding: 10px; border: 1px solid #A08358; border-radius: 8px;">
            
            <input type="hidden" name="address" id="full_address" value="<?php echo e($data['address']); ?>">
        </div>
        <div style="display: flex; gap: 20px;">
            <div class="form-group" style="flex: 1;">
                <label>Tổng số tầng <span style="color:red">*</span></label>
                <input type="number" name="total_floors" value="<?php echo e($data['total_floors']); ?>" min="1" required 
                       style="text-align: center; font-size: 1.1em; font-weight: bold; color: #CF4B00;">
            </div>
            <div class="form-group" style="flex: 1;">
                <label>Số tầng hầm</label>
                <input type="number" name="total_basements" value="<?php echo e($data['total_basements']); ?>" min="0"
                       style="text-align: center; font-size: 1.1em;">
            </div>
        </div>

        <div class="form-group" style="margin-top: 30px; overflow: hidden; border-top: 1px solid #A08358; padding-top: 20px;">
            <button type="submit" style="background-color: #CF4B00; color: white; border: none; padding: 12px 30px; border-radius: 8px; font-weight: bold; cursor: pointer; float: left;">
                <i class="fas fa-save"></i> LƯU TÒA NHÀ
            </button>
            
            <a href="<?php echo URLROOT; ?>/buildings" 
               style="float: right; padding: 12px 25px; background: #999; color: white; border-radius: 8px; text-decoration: none; font-weight: bold;">
               <i class="fas fa-times"></i> Hủy
            </a>
        </div>
    </form>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/axios/0.21.1/axios.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/selectize.js/0.15.2/js/selectize.min.js"></script>

<script>
    var $selectProvince, selectProvince;
    var $selectDistrict, selectDistrict;
    var $selectWard, selectWard;

    $(document).ready(function() {
        var config = {
            valueField: 'code',
            labelField: 'name',
            searchField: 'name',
            create: false,
            sortField: 'name',
            render: {
                option: function(item, escape) {
                    return '<div class="option">' + escape(item.name) + '</div>';
                }
            }
        };

        $selectProvince = $('#province').selectize(config);
        $selectDistrict = $('#district').selectize(config);
        $selectWard = $('#ward').selectize(config);

        selectProvince = $selectProvince[0].selectize;
        selectDistrict = $selectDistrict[0].selectize;
        selectWard = $selectWard[0].selectize;

        selectProvince.on('change', function(value) {
            if(value) {
                selectDistrict.clear(); selectDistrict.clearOptions();
                selectWard.clear(); selectWard.clearOptions();
                callApiDistrict(host + "p/" + value + "?depth=2");
            } else {
                selectDistrict.clearOptions();
                selectWard.clearOptions();
            }
            updateAddress();
        });

        selectDistrict.on('change', function(value) {
            if(value) {
                selectWard.clear(); selectWard.clearOptions();
                callApiWard(host + "d/" + value + "?depth=2");
            } else {
                selectWard.clearOptions();
            }
            updateAddress();
        });

        selectWard.on('change', function() {
            updateAddress();
        });

        callAPI('https://provinces.open-api.vn/api/?depth=1');
    });

    const host = "https://provinces.open-api.vn/api/";
    
    var callAPI = (api) => {
        return axios.get(api).then((response) => {
            selectProvince.addOption(response.data); 
            selectProvince.refreshOptions();
        });
    }
    
    var callApiDistrict = (api) => {
        return axios.get(api).then((response) => {
            selectDistrict.addOption(response.data.districts);
            selectDistrict.refreshOptions();
        });
    }

    var callApiWard = (api) => {
        return axios.get(api).then((response) => {
            selectWard.addOption(response.data.wards);
            selectWard.refreshOptions();
        });
    }

    $("#street_name").on('input', () => { updateAddress(); })

    var updateAddress = () => {
        var pData = selectProvince.getItem(selectProvince.getValue());
        var dData = selectDistrict.getItem(selectDistrict.getValue());
        var wData = selectWard.getItem(selectWard.getValue());

        let provinceText = pData.text() || "";
        let districtText = dData.text() || "";
        let wardText = wData.text() || "";
        let streetText = $("#street_name").val() || "";

        let fullAddr = "";
        
        if(streetText) fullAddr += streetText;
        if(wardText) fullAddr += (fullAddr ? ", " : "") + wardText;
        if(districtText) fullAddr += (fullAddr ? ", " : "") + districtText;
        if(provinceText) fullAddr += (fullAddr ? ", " : "") + provinceText;

        $("#full_address").val(fullAddr);
        console.log("Địa chỉ: " + fullAddr);
    }
</script>

<?php require_once APPROOT . '/views/inc/footer.php'; ?>