# Resident portal: data shown, invoice ownership and isolation, deletion protection, migration 005.
# LOCAL test site and TEST database only. It reloads the fake demo data before and after the run.
. "$PSScriptRoot\http-test-common.ps1"

function Check([string]$Group, [string]$Case, [bool]$Ok, [string]$Detail = '') { Add-Result $Group $Case $Ok $Detail }
function Seed {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $script:admin = New-User 'admin' 'admin@example.test'
    $script:r1 = New-User 'resident 1' 'resident1@example.test'
    $script:r2 = New-User 'resident 2' 'resident2@example.test'
    $script:r3 = New-User 'resident 3' 'resident3@example.test'
}
function Body($Who, [string]$Path) { (Get-Page $Who $Path).Body }
# Ids of the bills listed in the history page.
function Get-Owned($Who, [string]$Query = '') {
    @([regex]::Matches((Body $Who "/portal/bills$Query"), 'data-bill="(\d+)"') | ForEach-Object { [int]$_.Groups[1].Value } | Sort-Object) -join ','
}
function Stat([string]$Html, [string]$Id) { [regex]::Match($Html, "id=`"$Id`">([\d,]+)").Groups[1].Value }
function Current([string]$Html) { @([regex]::Matches($Html, 'current-total">([\d,]+)') | ForEach-Object { $_.Groups[1].Value }) -join ';' }
function Flash([string]$Html) {
    $m = [regex]::Match($Html, 'var msg = ("(?:\\.|[^"\\])*")')
    if ($m.Success) { [string](ConvertFrom-Json $m.Groups[1].Value) } else { $Html }
}
function Money([string]$Number) { '{0:N0}' -f [long]$Number }
function Owner($Where) { Val "SELECT CONCAT_WS('/', IFNULL(billed_resident_id,'-'), IFNULL(billed_user_id,'-')) FROM bills WHERE $Where" }
# The detail page of a bill against its stored snapshot, item by item.
function Matches-Snapshot($Who, [int]$Id) {
    $html = Body $Who "/portal/bill/$Id"
    foreach ($item in 'rent', 'water', 'vehicle', 'service', 'management') {
        $stored = Val "SELECT JSON_VALUE(calculation_snapshot,'$.items.$item') FROM bills WHERE id=$Id"
        if ($html -notmatch "data-item=`"$item`"><td>[^<]+</td><td class=`"num`">$(Money $stored) ") { return $false }
    }
    $total = Val "SELECT total_money FROM bills WHERE id=$Id"
    return $html -match "id=`"billTotal`">$(Money $total) "
}

$scratch = 'apartment_portal_migration'
try {
    Seed
    $month = Val 'SELECT month FROM bills WHERE id=6'

    # ------------------------------------------------------------ data from the database
    $d3 = Body $r3 '/dashboard'
    Check 'data' 'current bill and totals of resident 3' ((Current $d3) -eq '6,434,000' -and (Stat $d3 'outstandingTotal') -eq '6,434,000' -and (Stat $d3 'unpaidCount') -eq '1')
    Check 'data' 'apartment comes from the database' ($d3 -match 'Demo Tower B-101' -and $d3 -match '60 m²' -and $d3 -match 'Đang thuê' -and $d3 -match 'Demo Resident Three')
    Check 'data' 'only the services of the own apartment' ($d3 -match 'Demo Pool' -and $d3 -match '150,000' -and $d3 -notmatch 'Demo Gym|Demo Cleaning|Demo Hall' -and (Stat $d3 'serviceCount') -eq '1')
    Check 'data' 'only the own vehicles, with basement' ($d3 -match 'TEST-003' -and $d3 -match 'Hầm B1' -and $d3 -notmatch 'TEST-001|TEST-002' -and (Stat $d3 'vehicleCount') -eq '1')
    Sql "UPDATE residents SET fullname='Ten Moi Tu DB' WHERE id=3; UPDATE services SET name='Dich vu doi ten' WHERE id=3; UPDATE vehicles SET license_plate='DB-999' WHERE id=3"
    $d3 = Body $r3 '/dashboard'
    Check 'data' 'the dashboard follows the database' ($d3 -match 'Ten Moi Tu DB' -and $d3 -match 'Dich vu doi ten' -and $d3 -match 'DB-999')
    Check 'data' 'no invented or simulated element' ($d3 -notmatch 'Tạm mua|qrModal|btn-pay|1,331,636|Giặt ủi|href="#"|<script')
    Check 'data' 'history lists the own bills only' ((Get-Owned $r3) -eq '3,6' -and (Get-Owned $r2) -eq '2')
    Check 'data' 'detail matches the stored snapshot' ((Matches-Snapshot $r3 6) -and (Matches-Snapshot $r3 3) -and (Matches-Snapshot $r2 2))
    $d2 = Body $r2 '/dashboard'
    Check 'data' 'resident 2: earlier unpaid bill counted, ownerless current bill hidden' ((Stat $d2 'outstandingTotal') -eq '4,418,800' -and $d2 -notmatch '3,350,000' -and $d2 -match 'Chưa có hóa đơn dành cho bạn' -and $d2 -notmatch 'CHƯA PHÁT HÀNH')
    $d1 = Body $r1 '/dashboard'
    Check 'legacy' 'bills without an owner belong to nobody: no debt, no history' ((Stat $d1 'outstandingTotal') -eq '0' -and (Stat $d1 'unpaidCount') -eq '0' -and $d1 -notmatch '3,320,000|3,290,000|3,300,000' -and (Get-Owned $r1) -eq '' -and (Body $r1 '/portal/bills') -match 'Bạn chưa có hóa đơn nào')

    # ------------------------------------------------------------ isolation
    $missing = (Get-Page $r1 '/portal/bill/999999')
    foreach ($case in @(@($r1, @(1, 2, 3, 4, 5, 6, 7)), @($r2, @(1, 3, 4, 5, 6, 7)), @($r3, @(1, 2, 4, 5, 7)))) {
        $who = $case[0]; $leaks = @()
        foreach ($id in $case[1]) {
            $r = Get-Page $who "/portal/bill/$id"
            if ($r.Status -ne 404 -or $r.Body -ne $missing.Body) { $leaks += $id }
        }
        Check 'isolation' "$($who.Name): every other bill answers like a missing one (404)" ($missing.Status -eq 404 -and -not $leaks) "bills $($leaks -join ',')"
    }
    # Apache itself refuses an encoded space in the path (AH10411), before PHP runs.
    $r = Get-Page $r2 '/portal/bill/6%20OR%201=1'
    Check 'isolation' 'bill id with an encoded space is refused by the web server, no data' ($r.Status -eq 403 -and $r.Body -notmatch 'Demo|6,434,000') "status $($r.Status)"
    foreach ($bad in 'abc', '-1', '0', '6abc', "6'") {
        $r = Get-Page $r2 "/portal/bill/$bad"
        Check 'isolation' "bill id '$bad' -> 404" ($r.Status -eq 404) "status $($r.Status)"
    }
    $r = Get-Page $r2 '/portal/bill'
    Check 'isolation' 'bill page without an id -> 404' ($r.Status -eq 404) "status $($r.Status)"
    $r = Send-Request $r2 'GET' '/portal/bill/6' $null @{ 'X-Requested-With' = 'XMLHttpRequest' }
    Check 'isolation' 'AJAX request for another bill -> 404, no data' ($r.Status -eq 404 -and $r.Body -notmatch '6434000|6,434,000') "status $($r.Status)"
    Check 'isolation' 'filters cannot widen: room, month, year, status' ((Get-Owned $r2 '?room=4') -eq '' -and (Get-Owned $r2 "?month=$month") -eq '' -and
        (Get-Owned $r1 '?room=2') -eq '' -and (Get-Owned $r1 '?status=unpaid') -eq '' -and (Get-Owned $r2 '?year=2000') -eq '')
    Check 'isolation' 'ids of other people in the query are ignored' ((Get-Owned $r2 '?user_id=6&resident_id=3&billed_user_id=6&billed_resident_id=3') -eq '2')
    $r = Get-Page $r2 '/portal/bills?room[]=4&month[]=x&year=abcd&status=%27'
    Check 'isolation' 'invalid filter values are ignored without error' ($r.Status -eq 200 -and (Get-Owned $r2 '?room=abc&month=2026-13&status=all') -eq '2') "status $($r.Status)"
    Check 'filter' 'own filters work' ((Get-Owned $r3 '?status=paid') -eq '3' -and (Get-Owned $r3 '?status=unpaid') -eq '6' -and (Get-Owned $r3 "?month=$month") -eq '6' -and (Get-Owned $r3 '?room=4') -eq '3,6')

    $guest = New-Guest
    foreach ($path in '/dashboard', '/portal/bills', '/portal/bill/6') {
        $r = Get-Page $guest $path
        Check 'access' "guest is sent to the login page: $path" ($r.Status -eq 302 -and $r.Location -match '/users/login$' -and $r.Body -notmatch 'Demo') "status $($r.Status)"
    }
    $mgr = New-User 'manager A' 'manager.a@example.test'
    foreach ($w in $admin, $mgr) {
        Check 'access' "$($w.Name) has no resident portal (403)" ((Get-Page $w '/portal/bills').Status -eq 403 -and (Get-Page $w '/portal/bill/6').Status -eq 403)
    }

    # ------------------------------------------------------------ a resident cannot change anything
    $before = Get-Sum
    foreach ($case in @(
            @('/residents/issue_bill', @{ room_id = '2'; month = $month; total_money = '1' }),
            @('/residents/confirm_payment', @{ room_id = '4'; month = $month; total_money = '6434000' }),
            @('/residents/save_utility', @{ room_id = '4'; month = $month; water_new = '1' }),
            @('/residents/save_services', @{ room_id = '4' }),
            @('/residents/add_vehicle', @{ resident_id = '3'; building_id = '2'; basement_id = '2'; vehicle_type = 'car'; license_plate = 'X-1' }),
            @('/residents/delete_vehicle/3', @{}),
            @('/buildings/delete/2', @{}))) {
        $r = Send-Post $r3 $case[0] $case[1]
        Check 'readonly' "resident POST $($case[0]) -> 403, nothing written" ($r.Status -eq 403 -and (Get-Sum) -eq $before) "status $($r.Status)"
    }
    foreach ($path in '/portal/bills', '/portal/bill/6') {
        $r = Send-Post $r3 $path @{ total_money = '1'; status = '1' }
        Check 'readonly' "POST $path is not accepted (405)" ($r.Status -eq 405 -and (Get-Sum) -eq $before) "status $($r.Status)"
    }

    # ------------------------------------------------------------ forced password change
    Sql 'UPDATE users SET must_change_password=1 WHERE id=6'
    foreach ($path in '/dashboard', '/portal/bills', '/portal/bill/6') {
        $r = Get-Page $r3 $path
        Check 'password' "pending password change blocks $path" ($r.Status -eq 302 -and $r.Location -match '/users/change_password$' -and $r.Body -notmatch '6,434,000') "status $($r.Status)"
    }
    Sql 'UPDATE users SET must_change_password=0 WHERE id=6'

    # ------------------------------------------------------------ owner recorded at issue time
    Sql 'DELETE FROM bills WHERE id=5'
    $null = Send-Post $admin '/residents/issue_bill' @{ room_id = '2'; month = $month; total_money = '4437900'; billed_user_id = '4'; billed_resident_id = '1'; resident_id = '1' }
    $new = [int](Val "SELECT id FROM bills WHERE room_id=2 AND month='$month'")
    Check 'owner' 'owner comes from the database, not from the request' ((Owner "id=$new") -eq '2/5') (Owner "id=$new")
    $snapshot = Val "SELECT calculation_snapshot FROM bills WHERE id=$new"
    Check 'owner' 'snapshot holds no personal data' ($snapshot -notmatch 'TEST0000|0000000005|@|Demo Resident')
    $d2 = Body $r2 '/dashboard'
    Check 'owner' 'the new bill appears for its owner' ((Current $d2) -eq '4,437,900' -and (Stat $d2 'outstandingTotal') -eq '8,856,700' -and (Stat $d2 'unpaidCount') -eq '2' -and (Matches-Snapshot $r2 $new))

    Sql 'UPDATE apartments SET rent_price=9000000, management_price=9000, area=99 WHERE id=2; UPDATE services SET price=999999; UPDATE basements SET fee_car=7777777; UPDATE utility_prices SET price_lv1=50000'
    Check 'integrity' 'price changes do not change issued bills' ((Matches-Snapshot $r2 $new) -and (Current (Body $r2 '/dashboard')) -eq '4,437,900' -and (Body $r2 "/portal/bill/$new") -match 'id="billTotal">4,437,900 ')

    $null = Send-Post $admin '/residents/confirm_payment' @{ room_id = '2'; month = $month; total_money = '4437900' }
    $d2 = Body $r2 '/dashboard'
    Check 'owner' 'payment confirmed by staff is shown to the resident' ($d2 -match 'ĐÃ THANH TOÁN' -and (Stat $d2 'outstandingTotal') -eq '4,418,800' -and (Get-Owned $r2 '?status=paid') -eq "$new" -and (Body $r2 "/portal/bill/$new") -match 'Ngày thanh toán</span>\d\d/\d\d/\d{4}')

    # ------------------------------------------------------------ moving: history stays with its owner
    $null = Send-Post $admin '/residents/unassign/2' @{}
    Check 'move' 'after leaving, the history is still readable' ((Get-Owned $r2) -eq "2,$new" -and (Matches-Snapshot $r2 2) -and (Body $r2 '/dashboard') -match 'Bạn chưa được xếp vào căn hộ nào')
    Sql "UPDATE apartments SET resident_id=1, status='rented' WHERE id=2; UPDATE apartments SET resident_id=2, status='rented' WHERE id=3"
    Check 'move' 'the new occupant sees nothing of the previous one' ((Get-Owned $r1) -eq '' -and (Get-Page $r1 '/portal/bill/2').Status -eq 404 -and (Get-Page $r1 "/portal/bill/$new").Status -eq 404 -and
        (Body $r1 '/dashboard') -notmatch '4,437,900|4,418,800')
    $d2 = Body $r2 '/dashboard'
    Check 'move' 'moved resident: new apartment shown, this period''s own bill of the old one kept' ($d2 -match 'Demo Tower A-201' -and $d2 -match 'Demo Tower A-102' -and (Current $d2) -eq '4,437,900' -and (Get-Owned $r2) -eq "2,$new")
    $d1 = Body $r1 '/dashboard'
    Check 'apartments' 'two apartments are both listed, each with its own bill state' ($d1 -match 'Demo Tower A-101' -and $d1 -match 'Demo Tower A-102' -and ([regex]::Matches($d1, 'class="bill-card"')).Count -eq 2)

    # ------------------------------------------------------------ untrustworthy or incomplete ownership
    Sql 'UPDATE bills SET total_money=1 WHERE id=6'
    $d3 = Body $r3 '/dashboard'
    Check 'verify' 'altered bill: no amount, no debt, marked for verification' ((Current $d3) -eq '' -and (Stat $d3 'outstandingTotal') -eq '0' -and $d3 -match 'CẦN XÁC MINH' -and (Body $r3 '/portal/bill/6') -notmatch 'id="billTotal"|data-item')
    Sql 'UPDATE bills SET total_money=6434000, billed_user_id=NULL WHERE id=6'
    Check 'verify' 'a bill with a resident but no account is not shown' ((Get-Owned $r3) -eq '3' -and (Get-Page $r3 '/portal/bill/6').Status -eq 404)
    Sql 'UPDATE bills SET billed_user_id=5 WHERE id=6'
    Check 'verify' 'account and resident profile must both match' ((Get-Owned $r2).Split(',') -notcontains '6' -and (Get-Owned $r3) -eq '3' -and (Get-Page $r2 '/portal/bill/6').Status -eq 404)

    Seed
    Sql "DELETE FROM bills WHERE id=5; UPDATE residents SET user_id=NULL WHERE id=2"
    $null = Send-Post $admin '/residents/issue_bill' @{ room_id = '2'; month = $month; total_money = '4437900' }
    Check 'owner' 'a resident without an account: bill has a resident and no user' ((Owner "room_id=2 AND month='$month'") -eq '2/-') (Owner "room_id=2 AND month='$month'")
    $d2 = Body $r2 '/dashboard'
    Check 'access' 'an unlinked account sees no data of anybody' ($d2 -match 'chưa được liên kết' -and $d2 -notmatch 'bill-card|outstandingTotal|Demo Tower|TEST-00')
    foreach ($path in '/portal/bills', '/portal/bill/2') {
        $r = Get-Page $r2 $path
        Check 'access' "unlinked account: $path shows the notice only" ($r.Status -eq 200 -and $r.Body -match 'chưa được liên kết' -and $r.Body -notmatch 'Demo Tower|data-bill|billTotal') "status $($r.Status)"
    }

    # ------------------------------------------------------------ empty states
    Seed
    Sql 'DELETE FROM vehicles WHERE resident_id=1; DELETE FROM apartment_services WHERE apartment_id=1; UPDATE apartments SET resident_id=NULL WHERE resident_id=1'
    $d1 = Body $r1 '/dashboard'
    Check 'empty' 'no apartment, service, vehicle or bill: stated, not invented' ($d1 -match 'chưa được xếp vào căn hộ' -and $d1 -match 'chưa đăng ký dịch vụ' -and $d1 -match 'chưa đăng ký phương tiện' -and
        (Stat $d1 'outstandingTotal') -eq '0' -and $d1 -notmatch 'class="bill-card"' -and $d1 -notmatch 'Warning|Notice|Fatal')

    # ------------------------------------------------------------ identity of a profile that owns bills
    Seed
    $mgrB = New-User 'manager B' 'manager.b@example.test'
    $keep = @{ fullname = 'Demo Resident Three'; phone = '0000000006'; id_card = 'TEST00000003'; email = 'resident3@example.test'; dob = '1992-03-03'; gender = 'Nam'; building_id = '2' }
    function Edited([hashtable]$Change) { $form = $keep.Clone(); foreach ($k in $Change.Keys) { $form[$k] = $Change[$k] }; $form }
    $profile = "SELECT CONCAT_WS('|', fullname, phone, id_card, email, dob, HEX(gender), user_id) FROM residents WHERE id=3"
    $account = "SELECT CONCAT_WS('|', fullname, phone, email, password, auth_version) FROM users WHERE id=6"
    $owners = "SELECT GROUP_CONCAT(CONCAT_WS('/', id, billed_resident_id, billed_user_id) ORDER BY id) FROM bills"
    $before = Get-Sum
    foreach ($w in $admin, $mgrB) {
        foreach ($case in @(@{ fullname = 'Somebody New' }, @{ id_card = 'TEST00009999' }, @{ dob = '2000-01-01' }, @{ gender = 'Nữ' },
                @{ fullname = 'Somebody New'; id_card = 'TEST00009999'; phone = '0000000099' })) {
            $r = Send-Post $w '/residents/edit/3' (Edited $case)
            $text = Flash (Body $w '/residents/edit/3?building_id=2')
            Check 'identity' "$($w.Name): $($case.Keys -join '+') of a profile with bills is refused" ((Get-Sum) -eq $before -and $text -match 'đã đứng tên hóa đơn') "status $($r.Status)"
        }
        $page = Body $w '/residents/edit/3?building_id=2'
        Check 'identity' "$($w.Name): the edit page opens and marks the identity read only" ($page -notmatch 'Access Denied' -and $page -match 'name="fullname" readonly' -and
            $page -match 'name="id_card" readonly' -and $page -notmatch 'name="phone" readonly')
    }
    Check 'identity' 'only the admin page offers the account button' ((Body $admin '/residents/edit/3') -match '/residents/reset_account/3' -and (Body $mgrB '/residents/edit/3') -notmatch 'reset_account')
    $acc = Val $account; $own = Val $owners
    $null = Send-Post $mgrB '/residents/edit/3' (Edited @{ phone = '0000000096'; email = 'contact.three@example.test'; user_id = '4' })
    Check 'identity' 'contact details can change' ((Val $profile) -match '^Demo Resident Three\|0000000096\|TEST00000003\|contact\.three@example\.test\|.*\|6$') (Val $profile)
    Check 'identity' 'a contact change leaves the login account and the bill owners alone' ((Val $account) -eq $acc -and (Val $owners) -eq $own)
    Sql "UPDATE users SET email=NULL WHERE id=6"
    $before = Get-Sum
    $null = Send-Post $admin '/residents/edit/3' (Edited @{ phone = '0000000096'; email = 'takeover@example.test' })
    Check 'identity' 'account without a login e-mail: the profile e-mail cannot change either' ((Get-Sum) -eq $before)
    $null = Send-Post $admin '/residents/edit/1' @{ fullname = 'Renamed One'; phone = '0000000004'; id_card = 'TEST00000001'; email = 'resident1@example.test'; dob = '1990-01-01'; gender = 'Nam'; building_id = '1' }
    Check 'identity' 'a profile without bills can still be corrected' ((Val 'SELECT fullname FROM residents WHERE id=1') -eq 'Renamed One')
    $null = Send-Post $admin '/residents/add?building_id=2' @{ fullname = 'New Person'; phone = '0000000077'; id_card = 'TEST00000077'; email = 'new.person@example.test'; dob = '1995-05-05'; gender = 'Nam' }
    $null = Body $admin '/residents?building_id=2'   # show the pending message, or it hides the next one
    $newId = Val "SELECT id FROM residents WHERE phone='0000000077'"
    Check 'identity' 'a new person gets a new profile and account with no bills' ($newId -and $newId -ne '3' -and (Val "SELECT COUNT(*) FROM bills WHERE billed_resident_id=$newId OR billed_user_id=(SELECT user_id FROM residents WHERE id=$newId)") -eq '0')

    # ------------------------------------------------------------ deleting must not lose billing history    Seed
    $mgrB = New-User 'manager B' 'manager.b@example.test'
    $before = Get-Sum
    foreach ($id in 1, 2) {
        $null = Send-Post $admin "/buildings/delete/$id" @{}
        $text = Flash (Body $admin '/buildings')
        Check 'delete' "building $id with bills is kept, with a clear message" ((Get-Sum) -eq $before -and $text -match 'đã có hóa đơn')
    }
    foreach ($w in $admin, $mgrB) {
        $null = Send-Post $w '/residents/delete/3' @{ return_building = 2 }
        $text = Flash (Body $w '/residents?building_id=2')
        Check 'delete' "$($w.Name): a resident who owns bills is kept, and stays in the room" ((Get-Sum) -eq $before -and $text -match 'đã đứng tên hóa đơn')
    }
    foreach ($sql in 'DELETE FROM buildings WHERE id=2', 'DELETE FROM apartments WHERE id=4', 'DELETE FROM residents WHERE id=3', 'DELETE FROM users WHERE id=6') {
        $refused = $false
        try { Sql $sql 2>$null | Out-Null } catch { $refused = $true }
        Check 'delete' "the database itself refuses: $sql" ($refused -and (Get-Sum) -eq $before)
    }
    $null = Send-Post $admin '/residents/delete/1' @{ return_building = 1 }
    Check 'delete' 'a resident without owned bills can still be deleted; legacy bills remain' ((Val 'SELECT COUNT(*) FROM residents WHERE id=1') -eq '0' -and (Val 'SELECT COUNT(*) FROM bills WHERE room_id=1') -eq '3')
    Sql "INSERT INTO buildings (id, name, address, total_floors) VALUES (90, 'No bills', 'x', 1); INSERT INTO apartments (id, building_id, floor_number, room_number_suffix, full_room_name, area) VALUES (90, 90, 1, '01', 'NB-101', 30)"
    $null = Send-Post $admin '/buildings/delete/90' @{}
    Check 'delete' 'a building without bills can still be deleted' ((Val 'SELECT COUNT(*) FROM buildings WHERE id=90') -eq '0')

    # ------------------------------------------------------------ migration 005 on a scratch database
    Invoke-TestSql "DROP DATABASE IF EXISTS $scratch; CREATE DATABASE $scratch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" | Out-Null
    Invoke-TestSqlFile "$Repo\database\schema.sql" $scratch | Out-Null
    # back to the shape before 005, with old rows
    Invoke-TestSql "ALTER TABLE bills DROP FOREIGN KEY fk_bill_user, DROP FOREIGN KEY fk_bill_resident, DROP FOREIGN KEY fk_bill_apartment; ALTER TABLE bills DROP COLUMN billed_user_id, DROP COLUMN billed_resident_id; DELETE FROM schema_migrations WHERE version='005_bill_ownership'; INSERT INTO buildings (id,name,address,total_floors) VALUES (1,'a','a',1); INSERT INTO apartments (id,building_id,floor_number,room_number_suffix,full_room_name,area) VALUES (1,1,1,'1','a1',1); INSERT INTO bills (id,room_id,month,total_money,issued_at,status,paid_at) VALUES (1,1,'2026-01',111,NULL,1,'2026-01-05 00:00:00'),(2,1,'2026-02',222,'2026-02-01 00:00:00',0,NULL)" $scratch | Out-Null
    $values = "SELECT GROUP_CONCAT(CONCAT_WS('|',id,room_id,month,total_money,status,IFNULL(issued_at,'-'),IFNULL(paid_at,'-')) ORDER BY id SEPARATOR ';') FROM bills"
    $old = [string](Invoke-TestSql $values $scratch)
    1..2 | ForEach-Object { Invoke-TestSqlFile "$Repo\database\migrations\005_bill_ownership.sql" $scratch | Out-Null }
    Check 'migration' 'applies twice, old values unchanged' ([string](Invoke-TestSql $values $scratch) -eq $old)
    Check 'migration' 'no owner is invented for old bills' ((Invoke-TestSql 'SELECT COUNT(*) FROM bills WHERE billed_resident_id IS NULL AND billed_user_id IS NULL' $scratch) -eq '2')
    Check 'migration' 'three restricting keys exist once' ((Invoke-TestSql "SELECT CONCAT(COUNT(*),'/',SUM(delete_rule='RESTRICT')) FROM information_schema.referential_constraints WHERE constraint_schema='$scratch' AND table_name='bills'") -eq '3/3')
} finally {
    Invoke-TestSql "DROP DATABASE IF EXISTS $scratch" | Out-Null
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}

exit (Complete-Run 'resident-portal-results.csv')
