# CSRF and HTTP method tests against the LOCAL test site and the TEST database only.
# It reloads the fake demo data before and after the run (all rows in apartment_test are replaced).
# Every write action: refused without a valid token or with the wrong method (database checksum unchanged),
# then accepted with a valid token (the expected row is verified).
. "$PSScriptRoot\http-test-common.ps1"

$Zero = '0' * 64

# Refusals, then the accepted request. $PostOnly: every other method must answer 405.
# $Query must not return $Expected before the accepted request and must return it afterwards.
function Test-Action([string]$Name, $Who, $Other, [string]$Path, [hashtable]$Form, [string]$Query, [string]$Expected,
                     [switch]$PostOnly, $File) {
    $g = $Name
    $before = Get-Sum
    $old = Val $Query
    $bad = [ordered]@{ 'no token' = $null; 'wrong token' = $Zero; 'token of another session' = $Other.Token; 'empty token' = '' }
    foreach ($case in $bad.Keys) {
        $fields = @{}
        foreach ($k in $Form.Keys) { $fields[$k] = $Form[$k] }
        if ($null -ne $bad[$case]) { $fields['csrf_token'] = $bad[$case] }
        $r = Send-Request $Who 'POST' $Path $fields @{ Referer = "$Base/dashboard" } $File
        Add-Result $g "$case -> 403, nothing changed" ($r.Status -eq 403 -and $r.Body -match 'CSRF' -and (Get-Sum) -eq $before) "status $($r.Status)"
    }
    $sep = if ($Path.Contains('?')) { '&' } else { '?' }
    $fields = @{}
    foreach ($k in $Form.Keys) { $fields[$k] = $Form[$k] }
    $r = Send-Request $Who 'POST' ($Path + $sep + 'csrf_token=' + $Who.Token) $fields $null $File
    Add-Result $g 'token in the URL only -> 403' ($r.Status -eq 403 -and (Get-Sum) -eq $before) "status $($r.Status)"

    $urlQuery = ConvertTo-Query $fields
    $asUrl = $Path + $sep + $urlQuery + '&csrf_token=' + $Who.Token + '&_method=POST'
    foreach ($method in 'GET', 'HEAD') {
        $r = Send-Request $Who $method $asUrl $null @{ 'X-HTTP-Method-Override' = 'POST'; Referer = "$Base/dashboard" }
        $ok = (Get-Sum) -eq $before
        if ($PostOnly) { $ok = $ok -and $r.Status -eq 405 -and $r.Headers['Allow'] -eq 'POST' }
        Add-Result $g "$method with fields in the URL -> $(if ($PostOnly) { '405, ' })nothing changed" $ok "status $($r.Status)"
    }
    foreach ($method in 'PUT', 'DELETE', 'PATCH') {
        $fields['csrf_token'] = $Who.Token
        $r = Send-Request $Who $method $Path $fields
        Add-Result $g "$method -> 405, nothing changed" ($r.Status -eq 405 -and (Get-Sum) -eq $before) "status $($r.Status)"
    }

    $r = Send-Post $Who $Path $Form @{ Referer = "$Base/dashboard" } $File
    $actual = Val $Query
    Add-Result $g 'valid token -> accepted and written' (($r.Status -in 200, 302) -and $old -ne $Expected -and $actual -eq $Expected) "status $($r.Status), before='$old' after='$actual' expected='$Expected'"
}

function New-Csv([string]$Field, [string[]]$Lines) { @{ Field = $Field; Name = 'list.csv'; Content = ($Lines -join "`r`n") + "`r`n" } }
function Resident-Form([string]$Name, [string]$Phone, [string]$Card) {
    @{ fullname = $Name; phone = $Phone; id_card = $Card; email = ''; dob = '1990-01-01'; gender = 'Nam' }
}

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $month = Get-Date -Format 'yyyy-MM'
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'

    # ------------------------------------------------------------ GET pages never write business data
    Sql 'UPDATE buildings SET total_basements=3 WHERE id=1'   # two basements declared but not created
    $before = Get-Sum
    $pages = @('/', '/dashboard', '/apartments', '/apartments?building_id=1', '/apartments/edit/1', '/apartments/basement?building_id=1',
               '/residents?building_id=1', '/residents/detail/1', '/residents/detail_manager/1', '/residents/edit/1', '/residents/add?building_id=1',
               '/residents/assign/3', '/residents/assign_manager/3', '/residents/import_view?building_id=1', '/residents/download_sample',
               '/residents/get_vehicles_json/1', '/services?building_id=1', '/users/profile', '/users/change_password', '/users/login')
    foreach ($w in $admin, $mgr) {
        $extra = if ($w -eq $admin) { @('/buildings', '/buildings/add', '/buildings/edit/1', '/managers', '/managers/add', '/managers/edit/2',
                                        '/managers/assign/1', '/apartments/add_bulk', '/admin/dashboard') } else { @() }
        foreach ($p in $pages + $extra) {
            $r = Get-Page $w $p
            $h = Send-Request $w 'HEAD' $p
            Add-Result 'read only' "$($w.Name) GET/HEAD $p" ($r.Status -in 200, 302 -and $h.Status -in 200, 302 -and (Get-Sum) -eq $before) "status $($r.Status)/$($h.Status)"
        }
    }

    # ------------------------------------------------------------ every rendered POST form carries the token
    foreach ($p in '/buildings', '/buildings/add', '/buildings/edit/1', '/managers', '/managers/add', '/managers/edit/2', '/managers/assign/1',
                   '/apartments/add_bulk', '/apartments/edit/1', '/apartments/basement?building_id=1', '/residents?building_id=1',
                   '/residents/detail/1', '/residents/edit/1', '/residents/add?building_id=1', '/residents/assign/3', '/services?building_id=1',
                   '/users/profile') {
        foreach ($w in $admin, $mgr) {
            $r = Get-Page $w $p
            if ($r.Status -ne 200) { continue }
            $forms = [regex]::Matches($r.Body, '(?is)<form\b[^>]*method\s*=\s*["'']post["''][^>]*>.*?</form>')
            $missing = @($forms | Where-Object { $_.Value -notmatch 'name="csrf_token" value="[0-9a-f]{64}"' })
            Add-Result 'forms' "$($w.Name) $p ($($forms.Count) POST forms)" ($forms.Count -gt 0 -and $missing.Count -eq 0) "$($missing.Count) without token"
            $leak = $r.Body -match '(href|src|action)\s*=\s*["''][^"'']*csrf_token'
            Add-Result 'forms' "$($w.Name) $p token never in a URL" (-not $leak) 'token in a link'
        }
    }

    # ------------------------------------------------------------ basements: explicit, idempotent initialization
    $config = Val 'SELECT CONCAT_WS(0x2C,max_motorbikes,max_cars,fee_motorbike,fee_car) FROM basements WHERE id=1'
    $vehicles = Val 'SELECT GROUP_CONCAT(CONCAT(id,0x3A,basement_id) ORDER BY id) FROM vehicles'
    Add-Result 'basement' 'page offers the initialization button' ((Get-Page $mgr '/apartments/basement?building_id=1').Body -match 'name="sync_basements"') 'no button'
    Test-Action 'basement sync' $mgr $admin '/apartments/basement?building_id=1' @{ sync_basements = '1' } 'SELECT COUNT(*) FROM basements WHERE building_id=1' '3'
    $r = Send-Post $mgr '/apartments/basement?building_id=1' @{ sync_basements = '1' }
    Add-Result 'basement' 'resubmitting creates no duplicate' ($r.Status -eq 302 -and (Val 'SELECT CONCAT(COUNT(*),0x2F,COUNT(DISTINCT name)) FROM basements WHERE building_id=1') -eq '3/3') "status $($r.Status)"
    Add-Result 'basement' 'existing configuration and vehicles untouched' ((Val 'SELECT CONCAT_WS(0x2C,max_motorbikes,max_cars,fee_motorbike,fee_car) FROM basements WHERE id=1') -eq $config -and (Val 'SELECT GROUP_CONCAT(CONCAT(id,0x3A,basement_id) ORDER BY id) FROM vehicles') -eq $vehicles) 'changed'
    Test-Action 'basement config' $mgr $admin '/apartments/basement?building_id=1' @{ update_config = '1'; basement_id = '1'; max_bikes = '61'; max_cars = '12'; fee_bike = '100000'; fee_car = '1000000' } 'SELECT max_motorbikes FROM basements WHERE id=1' '61'

    # ------------------------------------------------------------ buildings, apartments (admin)
    Test-Action 'add building' $admin $mgr '/buildings/add' @{ name = 'CSRF Tower'; address = 'x'; total_floors = '2'; total_basements = '1'; room_prefix = 'CS' } "SELECT COUNT(*) FROM buildings WHERE name='CSRF Tower'" '1'
    Test-Action 'edit building' $admin $mgr '/buildings/edit/2' @{ name = 'CSRF Edited'; prefix = 'B'; address = 'x'; total_floors = '2'; total_basements = '1' } 'SELECT name FROM buildings WHERE id=2' 'CSRF Edited'
    Test-Action 'bulk rooms' $admin $mgr '/apartments/add_bulk' @{ building_id = '2'; start_floor = '1'; end_floor = '1'; rooms_per_floor = '3'; room_type = 'Studio'; area = '30'; 'price_floor[1]' = '1000' } 'SELECT COUNT(*) FROM apartments WHERE building_id=2' '6'
    Test-Action 'edit apartment' $mgr $admin '/apartments/edit/3' @{ status = 'maintenance'; room_type = '2PN'; area = '61'; rent_price = '5100000' } 'SELECT CONCAT(status,0x2F,area) FROM apartments WHERE id=3' 'maintenance/61.00'

    # ------------------------------------------------------------ managers (admin)
    Test-Action 'add manager' $admin $mgr '/managers/add' @{ fullname = 'Csrf Manager'; phone = '0000000081'; email = 'csrf.manager@example.test' } "SELECT COUNT(*) FROM users WHERE phone='0000000081'" '1' -File $null
    $new = Val "SELECT id FROM users WHERE phone='0000000081'"
    Test-Action 'assign manager' $admin $mgr '/managers/assign/1' @{ assign_id = $new } "SELECT COUNT(*) FROM building_managers WHERE building_id=1 AND manager_id=$new" '1'
    Test-Action 'unassign manager' $admin $mgr '/managers/assign/1' @{ remove_id = $new } "SELECT COUNT(*) FROM building_managers WHERE building_id=1 AND manager_id=$new" '0'
    Test-Action 'create and assign' $admin $mgr '/managers/assign/2' @{ create_new = '1'; fullname = 'Csrf Manager Two'; phone = '0000000082'; email = 'csrf.two@example.test' } "SELECT COUNT(*) FROM users WHERE phone='0000000082'" '1'
    Test-Action 'import managers' $admin $mgr '/managers/import' @{} "SELECT COUNT(*) FROM users WHERE phone='0000000083'" '1' -PostOnly -File (New-Csv 'file_csv' 'name,phone,email', 'Csrf Import,0000000083,csrf.imp@example.test')
    Test-Action 'import to building' $admin $mgr '/managers/import/2' @{} "SELECT COUNT(*) FROM users WHERE phone='0000000084'" '1' -PostOnly -File (New-Csv 'file_csv' 'name,phone,email', 'Csrf Import B,0000000084,csrf.impb@example.test')
    Test-Action 'update manager' $admin $mgr "/managers/update/$new" @{ fullname = 'Csrf Renamed'; phone = '0000000081'; email = 'csrf.manager@example.test'; 'buildings[]' = '2' } "SELECT fullname FROM users WHERE id=$new" 'Csrf Renamed' -PostOnly
    Test-Action 'reset password' $admin $mgr '/managers/reset_password/3' @{} 'SELECT must_change_password FROM users WHERE id=3' '1' -PostOnly
    Test-Action 'delete manager' $admin $mgr "/managers/delete/$new" @{} "SELECT COUNT(*) FROM users WHERE id=$new" '0' -PostOnly

    # ------------------------------------------------------------ residents, vehicles, bills
    # The 'edit apartment' case above left room 3 in maintenance, and room 6 is seeded so: neither takes a resident.
    Sql "UPDATE apartments SET status='available' WHERE id IN (3, 6)"
    Test-Action 'assign from list' $mgr $admin '/residents/assign/3' @{ action_type = 'choose_from_list'; resident_id = '1' } 'SELECT IFNULL(resident_id,0) FROM apartments WHERE id=3' '1'
    Test-Action 'assign new' $admin $mgr '/residents/assign_manager/6' ((Resident-Form 'Csrf Assigned' '0000000085' 'CSRF00000085') + @{ action_type = 'manual_create' }) "SELECT COUNT(*) FROM residents WHERE phone='0000000085'" '1'
    Test-Action 'assign direct' $admin $mgr '/residents/assign_direct' @{ apartment_id = '5'; resident_id = '3' } 'SELECT IFNULL(resident_id,0) FROM apartments WHERE id=5' '3' -PostOnly
    Test-Action 'add resident' $mgr $admin '/residents/add?building_id=1' (Resident-Form 'Csrf Added' '0000000086' 'CSRF00000086') "SELECT COUNT(*) FROM residents WHERE phone='0000000086'" '1'
    Test-Action 'link building' $admin $mgr '/residents/link_building' @{ resident_id = '3'; building_id = '1' } 'SELECT COUNT(*) FROM resident_building WHERE resident_id=3 AND building_id=1' '1' -PostOnly
    Test-Action 'reset account' $admin $mgr '/residents/reset_account/1' @{} 'SELECT must_change_password FROM users WHERE id=4' '1' -PostOnly
    Test-Action 'import residents' $admin $mgr '/residents/import' @{ return_building = '1' } "SELECT COUNT(*) FROM residents WHERE phone='0000000087'" '1' -PostOnly -File (New-Csv 'file_excel' 'name,phone,idcard,email,dob,gender', 'Csrf Imported,0000000087,CSRF00000087,,1990-01-01,Nam')
    # Water first (room 2, unpaid): a paid period is locked. The price case sends no reading.
    Test-Action 'water reading' $mgr $admin '/residents/save_utility' @{ room_id = '2'; month = $month; water_new = '30' } 'SELECT water_new FROM utility_readings WHERE id=5' '30' -PostOnly
    Test-Action 'water price' $admin $mgr '/residents/save_utility' @{ room_id = '1'; month = $month; water_new = ''; price_lv1 = '9999'; price_lv2 = '17000'; price_lv3 = '19000' } 'SELECT price_lv1 FROM utility_prices WHERE building_id=1' '9999' -PostOnly
    # Room 2 has a legacy bill for this period in the seed: remove it, then issue and collect.
    Sql "DELETE FROM bills WHERE id=5"
    $shown = [regex]::Match((Get-Page $mgr '/residents/detail/2').Body, 'id="issueModal"[\s\S]*?name="total_money" value="(\d+)"').Groups[1].Value
    Test-Action 'issue bill' $mgr $admin '/residents/issue_bill' @{ room_id = '2'; month = $month; total_money = $shown } "SELECT COUNT(*) FROM bills WHERE room_id=2 AND month='$month' AND status=0" '1' -PostOnly
    Test-Action 'confirm payment' $mgr $admin '/residents/confirm_payment' @{ room_id = '2'; month = $month; total_money = $shown } "SELECT status FROM bills WHERE room_id=2 AND month='$month'" '1' -PostOnly
    Test-Action 'room services' $mgr $admin '/residents/save_services' @{ room_id = '1'; 'services[]' = '2' } 'SELECT GROUP_CONCAT(service_id) FROM apartment_services WHERE apartment_id=1' '2' -PostOnly
    Test-Action 'management fee' $mgr $admin '/residents/save_management' @{ room_id = '1'; management_price = '6500' } 'SELECT management_price FROM apartments WHERE id=1' '6500' -PostOnly
    Test-Action 'edit resident' $mgr $admin '/residents/edit/2' @{ fullname = 'Csrf Edited Resident'; phone = '0000000005'; id_card = 'TEST00000002'; email = 'resident2@example.test'; dob = '1991-02-02'; gender = 'Nam' } 'SELECT fullname FROM residents WHERE id=2' 'Csrf Edited Resident'
    Test-Action 'add vehicle' $mgr $admin '/residents/add_vehicle' @{ resident_id = '1'; building_id = '1'; basement_id = '1'; vehicle_type = 'car'; license_plate = 'CSRF-1'; brand = 'x' } "SELECT COUNT(*) FROM vehicles WHERE license_plate='CSRF-1'" '1' -PostOnly
    Test-Action 'delete vehicle' $mgr $admin '/residents/delete_vehicle/1' @{} 'SELECT COUNT(*) FROM vehicles WHERE id=1' '0' -PostOnly
    Test-Action 'unassign room' $mgr $admin '/residents/unassign/2' @{} 'SELECT IFNULL(resident_id,0) FROM apartments WHERE id=2' '0' -PostOnly
    $gone = Val "SELECT id FROM residents WHERE phone='0000000086'"
    Test-Action 'delete resident' $mgr $admin "/residents/delete/$gone" @{ return_building = '1' } "SELECT COUNT(*) FROM residents WHERE id=$gone" '0' -PostOnly

    # ------------------------------------------------------------ services
    Test-Action 'add service' $mgr $admin '/services/add' @{ building_id = '1'; name = 'Csrf Service'; description = 'x'; price = '1,000'; unit = 'Lan' } "SELECT COUNT(*) FROM services WHERE name='Csrf Service' AND price=1000" '1' -PostOnly
    Test-Action 'update service' $mgr $admin '/services/update' @{ id = '1'; building_id = '1'; name = 'Csrf Gym'; description = 'x'; price = '200000'; unit = 'Lan' } 'SELECT name FROM services WHERE id=1' 'Csrf Gym' -PostOnly
    Test-Action 'delete service' $mgr $admin '/services/delete/2' @{} 'SELECT COUNT(*) FROM services WHERE id=2' '0' -PostOnly

    $b = Val "SELECT id FROM buildings WHERE name='CSRF Tower'"
    Test-Action 'delete building' $admin $mgr "/buildings/delete/$b" @{} "SELECT COUNT(*) FROM buildings WHERE id=$b" '0' -PostOnly

    # ------------------------------------------------------------ aliases, letter case, front controller URL
    $before = Get-Sum
    foreach ($p in '/Residents/Delete_Vehicle/2', '/RESIDENTS/DELETE_VEHICLE/2', '/residents/delete_vehicle/2/', '/index.php?url=residents/delete_vehicle/2',
                   '/index.php?url=Residents/delete_vehicle/2') {
        $r = Get-Page $admin $p
        Add-Result 'bypass' "GET $p -> 405" ($r.Status -eq 405 -and (Get-Sum) -eq $before) "status $($r.Status)"
    }
    foreach ($p in '/residents/assign_manager/3', '/Residents/Assign/3', '/index.php?url=residents/assign/3') {
        $r = Send-Request $admin 'POST' $p @{ action_type = 'choose_from_list'; resident_id = '2' }
        Add-Result 'bypass' "POST $p without token -> 403" ($r.Status -eq 403 -and (Get-Sum) -eq $before) "status $($r.Status)"
    }
    $r = Send-Post $admin '/residents/detail_manager/1' @{}
    Add-Result 'bypass' 'POST to a read alias -> 405' ($r.Status -eq 405) "status $($r.Status)"
    $r = Send-Request $admin 'POST' '/residents/add_vehicle' @{} @{ 'X-Requested-With' = 'XMLHttpRequest' }
    Add-Result 'ajax' 'script request without token -> 403' ($r.Status -eq 403 -and (Get-Sum) -eq $before) "status $($r.Status)"
    $r = Send-Post $admin '/residents/add_vehicle' @{ resident_id = '1'; building_id = '1'; basement_id = '1'; vehicle_type = 'car'; license_plate = 'CSRF-AJAX'; brand = 'x' } @{ 'X-Requested-With' = 'XMLHttpRequest' }
    Add-Result 'ajax' 'script request with token is accepted' ($r.Status -eq 302 -and (Val "SELECT COUNT(*) FROM vehicles WHERE license_plate='CSRF-AJAX'") -eq '1') "status $($r.Status)"
    $r = Get-Page $admin '/residents/get_vehicles_json/1'
    Add-Result 'ajax' 'vehicle list is served as JSON' ($r.Status -eq 200 -and $r.Type -like 'application/json*') "$($r.Status) $($r.Type)"

    # ------------------------------------------------------------ account actions and token life cycle
    $two = New-User 'resident two' 'resident2@example.test'
    Test-Action 'profile' $two $admin '/users/profile' @{ fullname = 'Csrf Profile'; phone = '0000000005' } 'SELECT fullname FROM users WHERE id=5' 'Csrf Profile'

    $guest = New-Guest
    $r = Send-Request $guest 'POST' '/users/login' @{ email = 'resident2@example.test'; password = (Get-DemoPasswordFor 'resident2@example.test') }
    $still = (Get-Page $guest '/dashboard').Status
    Add-Result 'login' 'login without token -> 403, not logged in' ($r.Status -eq 403 -and $still -eq 302) "status $($r.Status)/$still"
    $old = $guest.Token
    $r = Send-Post $guest '/users/login' @{ email = 'resident2@example.test'; password = (Get-DemoPasswordFor 'resident2@example.test') }
    $guest.Token = Read-Token $guest '/users/profile'
    Add-Result 'login' 'login with token works and replaces the token' ($r.Status -eq 302 -and $guest.Token -and $guest.Token -ne $old) "status $($r.Status)"
    $before = Get-Sum
    $r = Send-Request $guest 'POST' '/users/profile' @{ csrf_token = $old; fullname = 'Old Token'; phone = '0000000005' }
    Add-Result 'token' 'token from before login is refused' ($r.Status -eq 403 -and (Get-Sum) -eq $before) "status $($r.Status)"

    $three = New-User 'resident three' 'resident3@example.test'
    $old = $three.Token
    $new = 'Zq9-' + [Guid]::NewGuid().ToString('N')
    Test-Action 'change password' $three $admin '/users/change_password' @{ current_password = (Get-DemoPasswordFor 'resident3@example.test'); new_password = $new; confirm_password = $new } 'SELECT auth_version FROM users WHERE id=6' '2'
    $before = Get-Sum
    $r = Send-Request $three 'POST' '/users/profile' @{ csrf_token = $old; fullname = 'Old Token'; phone = '0000000006' }
    Add-Result 'token' 'token from before a password change is refused' ($r.Status -eq 403 -and (Get-Sum) -eq $before) "status $($r.Status)"

    $three.Token = Read-Token $three '/users/profile'
    $r = Send-Request $three 'POST' '/users/logout' @{}
    Add-Result 'logout' 'logout without token -> 403, still logged in' ($r.Status -eq 403 -and (Get-Page $three '/users/profile').Status -eq 200) "status $($r.Status)"
    $r = Get-Page $three '/users/logout'
    Add-Result 'logout' 'GET logout -> 405, still logged in' ($r.Status -eq 405 -and (Get-Page $three '/users/profile').Status -eq 200) "status $($r.Status)"
    $old = $three.Token
    $r = Send-Post $three '/users/logout'
    Add-Result 'logout' 'logout with token works' ($r.Status -eq 302 -and (Get-Page $three '/users/profile').Status -eq 302) "status $($r.Status)"
    $r = Send-Request $three 'POST' '/users/login' @{ csrf_token = $old; email = 'resident3@example.test'; password = $new }
    Add-Result 'token' 'token from before logout is refused' ($r.Status -eq 403) "status $($r.Status)"

    # A cross-site POST carries no SameSite=Lax cookie: it must not be given a replacement or expiring one.
    foreach ($p in '/users/logout', '/users/login', '/buildings/delete/1') {
        $r = Send-Request ([pscustomobject]@{ Jar = New-Object Net.CookieContainer }) 'POST' $p @{}
        Add-Result 'logout' "POST without a session cookie sets no cookie: $p" (-not $r.Headers['Set-Cookie']) "status $($r.Status), $($r.Headers['Set-Cookie'])"
    }

    # ------------------------------------------------------------ response headers
    foreach ($p in '/users/login', '/dashboard', '/residents/get_vehicles_json/1') {
        $h = (Get-Page $admin $p).Headers
        $ok = $h['X-Content-Type-Options'] -eq 'nosniff' -and $h['X-Frame-Options'] -eq 'DENY' -and $h['Referrer-Policy'] -eq 'same-origin' -and
              $h['Content-Security-Policy'] -match "frame-ancestors 'none'" -and $h['Cache-Control'] -match 'no-store' -and -not $h['X-Powered-By']
        Add-Result 'headers' $p $ok (($h.AllKeys | ForEach-Object { "$_=$($h[$_])" }) -join '; ')
    }
}
finally {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}
exit (Complete-Run 'csrf-results.csv')
