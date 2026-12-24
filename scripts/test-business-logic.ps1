# Apartment management regressions: room dashboard, manager removal, vehicle plates, room status,
# room assignment and resident profile validation. LOCAL test site and TEST database only.
# It reloads the fake demo data before and after the run (all rows in apartment_test are replaced).
. "$PSScriptRoot\http-test-common.ps1"

function Check([string]$Group, [string]$Case, [bool]$Ok, [string]$Detail = '') { Add-Result $Group $Case $Ok $Detail }
# The body of a page; reading it also consumes the pending flash message.
function Body($Who, [string]$Path) { (Get-Page $Who $Path).Body }
function Room($Id) { Val "SELECT CONCAT_WS('|', IFNULL(resident_id, '-'), status) FROM apartments WHERE id=$Id" }
function Count-Of([string]$From) { Val "SELECT COUNT(*) FROM $From" }
function Resident-Form([string]$Name, [string]$Phone, [string]$Card, [hashtable]$Extra) {
    $form = @{ fullname = $Name; phone = $Phone; id_card = $Card; email = ''; dob = '1990-01-01'; gender = 'Nam' }
    if ($Extra) { foreach ($k in $Extra.Keys) { $form[$k] = $Extra[$k] } }
    return $form
}
function Add-Vehicle($Who, [string]$Plate, $Resident = 1, $Basement = 1, $Building = 1) {
    Send-Post $Who '/residents/add_vehicle' @{ basement_id = $Basement; building_id = $Building; resident_id = $Resident; vehicle_type = 'motorbike'; license_plate = $Plate; brand = 'Test' }
}

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'
    $mgrB = New-User 'manager B' 'manager.b@example.test'

    # ------------------------------------------------------------ apartment dashboard (T15)
    foreach ($w in $admin, $mgr) {
        $r = Get-Page $w '/apartments/dashboard/1'
        Check 'dashboard' "$($w.Name): room 1 opens with its real data" ($r.Status -eq 200 -and $r.Body -match 'Demo Tower A-101' -and $r.Body -match 'Demo Resident One' -and
            $r.Body -match 'Demo Gym' -and $r.Body -match '1 xe' -and $r.Body -match '3,320,000') "status $($r.Status)"
        $list = Body $w '/apartments?building_id=1'
        Check 'navigation' "$($w.Name): the apartment list links to every room dashboard" ($list -match '/apartments/dashboard/1"' -and $list -match '/apartments/dashboard/3"')
        Check 'navigation' "$($w.Name): the room page links to the dashboard" ((Body $w '/residents/detail/1') -match '/apartments/dashboard/1"')
    }
    $res = New-User 'resident' 'resident1@example.test'
    $r = Get-Page $res '/apartments/dashboard/1'
    Check 'navigation' 'a resident still has no access to the dashboard' ($r.Status -eq 403) "status $($r.Status)"
    Sql "DELETE FROM bills WHERE id=5"
    $body = Body $admin '/apartments/dashboard/2'
    Check 'dashboard' 'unpaid room shows the same total as the detail page' ($body -match '4,437,900' -and (Body $admin '/residents/detail/2') -match '4,437,900')
    Check 'dashboard' 'no invented service or electricity line' ($body -notmatch 'Internet|Vệ sinh hành lang|kWh')
    $r = Get-Page $admin '/apartments/dashboard/3'
    Check 'dashboard' 'empty room opens' ($r.Status -eq 200 -and $r.Body -match 'Chưa có thông tin chủ hộ') "status $($r.Status)"
    $r = Get-Page $mgrB '/apartments/dashboard/1'
    Check 'dashboard' 'manager of another building -> 403' ($r.Status -eq 403) "status $($r.Status)"

    # ------------------------------------------------------------ remove a manager from a building
    Sql 'INSERT INTO building_managers (id, building_id, manager_id) VALUES (9, 2, 2)'
    $body = Body $admin '/managers/assign/1'
    Check 'manager' 'remove button shown for the assigned manager only' ($body -match 'name="remove_id" value="2"' -and $body -notmatch 'name="remove_id" value="3"')
    $before = Get-Sum
    $r = Send-Post $mgr '/managers/assign/1' @{ remove_id = 2 }
    Check 'manager' 'a manager cannot remove managers' ($r.Status -eq 403 -and (Get-Sum) -eq $before) "status $($r.Status)"
    $r = Send-Post $admin '/managers/assign/1' @{ remove_id = 1 }
    Check 'manager' 'an id that is not a manager -> 404' ($r.Status -eq 404 -and (Get-Sum) -eq $before) "status $($r.Status)"
    $null = Send-Post $admin '/managers/assign/1' @{ remove_id = 2 }
    Check 'manager' 'only the chosen relation is removed' ((Val 'SELECT GROUP_CONCAT(building_id) FROM building_managers WHERE manager_id=2') -eq '2' -and (Count-Of 'building_managers WHERE building_id=1') -eq '0')
    Check 'manager' 'the manager account is kept' ((Count-Of 'users WHERE id=2') -eq '1')

    # ------------------------------------------------------------ vehicle plates
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'
    $list = '/residents?building_id=1'

    $null = Body $mgr $list
    $before = Get-Sum
    foreach ($plate in 'TEST-001', 'test-002', '  TEST-001  ', 'TEST-003') {
        $null = Add-Vehicle $mgr $plate
        $body = Body $mgr $list
        Check 'vehicle' "plate '$plate' already registered -> refused without a success message" ((Get-Sum) -eq $before -and $body -match 'đã được đăng ký' -and $body -notmatch 'Đăng ký xe thành công')
    }
    $form = Resident-Form 'Demo Resident One' '0000000004' 'TEST00000001' @{ email = 'resident1@example.test'; building_id = 1; new_license_plate = 'test-002'; new_vehicle_type = 'car'; new_brand = '' }
    $null = Send-Post $mgr '/residents/edit/1' $form
    $body = Body $mgr $list
    Check 'vehicle' 'duplicate through the profile form -> no vehicle, no plain success' ((Count-Of 'vehicles') -eq '3' -and $body -match 'chưa thêm xe' -and $body -notmatch 'Cập nhật thành công')
    $null = Add-Vehicle $mgr 'new-100'
    Check 'vehicle' 'a new plate is saved in upper case' ((Count-Of "vehicles WHERE BINARY license_plate='NEW-100'") -eq '1')
    Sql 'UPDATE basements SET max_motorbikes=2 WHERE id=1'
    $null = Body $mgr $list
    $before = Get-Sum
    $null = Add-Vehicle $mgr 'NEW-101'
    Check 'vehicle' 'full basement -> refused' ((Get-Sum) -eq $before -and (Body $mgr $list) -match 'Hầm hết chỗ')
    $null = Add-Vehicle $mgr 'NEW-102' 1 2 2
    Check 'vehicle' 'basement of another building -> refused' ((Get-Sum) -eq $before)

    Sql 'UPDATE basements SET max_motorbikes=50 WHERE id=1'
    $other = New-User 'admin 2' 'admin@example.test'
    $bad = 0
    foreach ($round in 1..5) {
        $pending = foreach ($w in $other, $mgr) {
            $req = [Net.HttpWebRequest]::Create("$Base/residents/add_vehicle")
            $req.Method = 'POST'; $req.AllowAutoRedirect = $false; $req.CookieContainer = $w.Jar; $req.Proxy = $null
            $req.ContentType = 'application/x-www-form-urlencoded'
            $bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Query @{ csrf_token = $w.Token; basement_id = 1; building_id = 1; resident_id = 1; vehicle_type = 'motorbike'; license_plate = "RACE-$round"; brand = '' }))
            $req.ContentLength = $bytes.Length
            $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length)
            @{ Request = $req; Stream = $s }
        }
        foreach ($p in $pending) { $p.Stream.Close(); $p.Async = $p.Request.BeginGetResponse($null, $null) }
        foreach ($p in $pending) { $res = $p.Request.EndGetResponse($p.Async); $res.Close() }
        if ((Count-Of "vehicles WHERE license_plate='RACE-$round'") -ne '1') { $bad++ }
    }
    Check 'vehicle' 'the same new plate sent twice at once, 5 rounds -> one record each' ($bad -eq 0) "$bad bad"
    $null = Send-Post $mgr '/residents/delete_vehicle/1' @{}
    Check 'vehicle' 'removing a vehicle works' ((Count-Of 'vehicles WHERE id=1') -eq '0')

    # ------------------------------------------------------------ room status
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'
    $bills = Count-Of 'bills'

    $null = Send-Post $admin '/residents/unassign/1' @{}
    Check 'status' 'unassign -> room available' ((Room 1) -eq '-|available') (Room 1)
    Sql "UPDATE apartments SET status='maintenance' WHERE id=2"
    $null = Send-Post $admin '/residents/unassign/2' @{}
    Check 'status' 'unassign keeps a maintenance room in maintenance' ((Room 2) -eq '-|maintenance') (Room 2)
    $null = Send-Post $admin '/residents/delete/3' @{ return_building = 2 }
    Check 'status' 'a resident who owns bills is not deleted' ((Room 4) -eq '3|rented' -and (Count-Of 'residents WHERE id=3') -eq '1') (Room 4)
    # resident 1 has legacy bills only (no recorded owner)
    Sql "UPDATE apartments SET resident_id=1, status='rented' WHERE id=1"
    $null = Send-Post $admin '/residents/delete/1' @{ return_building = 1 }
    Check 'status' 'delete resident -> room available' ((Room 1) -eq '-|available') (Room 1)
    Check 'status' 'bills and login account are kept' ((Count-Of 'bills') -eq $bills -and (Count-Of 'users WHERE id=4') -eq '1' -and (Count-Of 'residents WHERE id=1') -eq '0')

    # ------------------------------------------------------------ assignment to exactly one room
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'
    Sql "INSERT INTO apartments (id, building_id, floor_number, room_type, room_number_suffix, full_room_name, area, rent_price, status) VALUES (70, 1, 1, 'Studio', '10', 'Demo Tower A-10', 30, 1000000, 'available')"
    $body = Body $admin '/residents/detail/70'
    Check 'assign' 'room A-10 does not show the resident of room A-101' ($body -notmatch 'Demo Resident One' -and $body -match 'Chưa có thông tin chủ hộ')
    Sql 'INSERT INTO residents (id, fullname, phone, id_card, email, gender) VALUES (90, ''Test Waiting'', ''0000000090'', ''TEST00000090'', '''', ''Nam''); INSERT INTO resident_building (resident_id, building_id) VALUES (90, 1)'

    $before = Get-Sum
    $null = Send-Post $mgr '/residents/assign_direct' @{ apartment_id = 1; resident_id = 90 }
    Check 'assign' 'occupied room -> the resident there is not replaced' ((Get-Sum) -eq $before -and (Body $mgr '/residents?building_id=1') -match 'đã có cư dân khác')
    $null = Send-Post $mgr '/residents/assign/1' @{ action_type = 'choose_from_list'; resident_id = 90 }
    Check 'assign' 'occupied room through the list form -> refused' ((Get-Sum) -eq $before)
    $null = Send-Post $mgr '/residents/assign/1' (Resident-Form 'Test New' '0000000091' 'TEST00000091' @{ action_type = 'manual_create' })
    Check 'assign' 'new resident for an occupied room -> nothing created' ((Get-Sum) -eq $before)
    foreach ($w in $admin, $mgr) {
        Check 'assign' "$($w.Name): the assign page opens with its forms" ((Body $w '/residents/assign/3') -match 'name="action_type" value="manual_create"')
    }
    Sql "UPDATE apartments SET status='maintenance' WHERE id=3"
    $before = Get-Sum
    $null = Send-Post $mgr '/residents/assign_direct' @{ apartment_id = 3; resident_id = 90 }
    Check 'assign' 'maintenance room -> refused' ((Get-Sum) -eq $before -and (Room 3) -eq '-|maintenance') (Room 3)
    Sql "UPDATE apartments SET status='available' WHERE id=3"
    $null = Send-Post $mgr '/residents/assign_direct' @{ apartment_id = 70; resident_id = 90 }
    Check 'assign' 'only the chosen room changes' ((Room 70) -eq '90|rented' -and (Room 3) -eq '-|available' -and (Room 1) -eq '1|rented') "$(Room 70) $(Room 1)"

    $head = 'Name,Phone,CCCD,Email,Dob,Gender'
    function Csv-Of([string[]]$Rows) { @{ Field = 'file_csv'; Name = 'list.csv'; Content = (@($head) + $Rows -join "`r`n") + "`r`n" } }
    $one = 'Test Import One,0000000092,000000000092,,1990-01-01,Nam'
    $two = 'Test Import Two,0000000093,000000000093,,1990-01-01,Nam'
    $null = Body $mgr '/residents/assign_manager/3'
    $before = Get-Sum
    $null = Send-Post $mgr '/residents/import' @{ return_room = 3 } $null (Csv-Of @($one, $two))
    Check 'import' 'two profiles for one room -> refused before anything is written' ((Get-Sum) -eq $before -and (Body $mgr '/residents/assign_manager/3') -match 'chỉ được có một hồ sơ')
    $null = Send-Post $mgr '/residents/import' @{ return_room = 1 } $null (Csv-Of @($one))
    Check 'import' 'one profile for an occupied room -> refused, nothing written' ((Get-Sum) -eq $before)
    $null = Send-Post $mgr '/residents/import' @{ return_room = 3 } $null (Csv-Of @($one))
    Check 'import' 'one profile for a free room -> created and assigned' ((Val 'SELECT r.fullname FROM apartments a JOIN residents r ON r.id=a.resident_id WHERE a.id=3') -eq 'Test Import One')
    $null = Send-Post $mgr '/residents/import' @{ return_building = 1 } $null (Csv-Of @($two, 'Test Import Three,0000000096,000000000096,,1990-01-01,Nam', 'Test No Card,0000000094,,,1990-01-01,Nam'))
    Check 'import' 'building import takes several residents' ((Count-Of "residents WHERE phone IN ('0000000093','0000000096')") -eq '2')
    Check 'profile' 'import row without an ID document number is not created' ((Count-Of "residents WHERE phone='0000000094'") -eq '0')
    Check 'profile' 'forms name the field "so giay to tuy than"' ((Body $mgr '/residents/add?building_id=1') -match 'Số giấy tờ tùy thân' -and (Body $mgr '/residents/edit/1') -match 'Số giấy tờ tùy thân')
    # ------------------------------------------------------------ profile validation
    $add = '/residents/add?building_id=1'
    $cases = [ordered]@{
        'short phone' = @{ phone = '12345' }; 'letters in phone' = @{ phone = '09abc00000' }; 'empty name' = @{ fullname = '' }
        'name too long' = @{ fullname = ('a' * 101) }; 'empty ID card' = @{ id_card = '' }; 'ID card with symbols' = @{ id_card = "12' OR 1=1" }
        'ID card too long' = @{ id_card = ('1' * 21) }; 'impossible birth date' = @{ dob = '2001-02-30' }; 'future birth date' = @{ dob = '2099-01-01' }
        'birth year 1800' = @{ dob = '1800-01-01' }; 'unknown gender' = @{ gender = 'Khác' }; 'bad e-mail' = @{ email = 'not-an-email' }
        'duplicate ID card' = @{ id_card = 'TEST00000001' }
    }
    $before = Get-Sum
    foreach ($name in $cases.Keys) {
        $null = Send-Post $mgr $add (Resident-Form 'Test Person' '0000000095' 'TEST00000095' $cases[$name])
        Check 'profile' "create: $name -> nothing created" ((Get-Sum) -eq $before)
    }
    $null = Send-Post $mgr $add (Resident-Form 'Test Person' '0000000095' 'TEST00000095' @{ dob = '' })
    Check 'profile' 'create: valid, without a birth date' ((Count-Of "residents WHERE phone='0000000095' AND dob IS NULL") -eq '1')

    $stored = { Val "SELECT CONCAT_WS('|', fullname, id_card, IFNULL(dob, 'null'), gender) FROM residents WHERE id=1" }
    $old = & $stored
    $mine = @{ email = 'resident1@example.test'; building_id = 1 }
    foreach ($name in 'empty ID card', 'impossible birth date', 'unknown gender', 'duplicate ID card') {
        $extra = $mine.Clone()
        foreach ($k in $cases[$name].Keys) { $extra[$k] = $cases[$name][$k] }
        if ($name -eq 'duplicate ID card') { $extra['id_card'] = 'TEST00000002' }
        $null = Send-Post $mgr '/residents/edit/1' (Resident-Form 'Demo Resident One' '0000000004' 'TEST00000001' $extra)
        Check 'profile' "edit: $name -> profile unchanged" ((& $stored) -eq $old) (& $stored)
    }
    # An old profile with values that would be refused today can still be edited, and keeps them.
    Sql "UPDATE residents SET id_card='x1', dob=NULL WHERE id=1; SET SESSION sql_mode=''; UPDATE residents SET gender='' WHERE id=1"
    $body = Body $mgr '/residents/edit/1'
    Check 'profile' 'edit form does not preselect a gender that is not stored' ($body -match 'chưa xác định')
    $null = Send-Post $mgr '/residents/edit/1' (Resident-Form 'Renamed One' '0000000004' 'x1' @{ email = 'resident1@example.test'; building_id = 1; dob = ''; gender = '' })
    Check 'profile' 'old invalid values are kept, the changed field is saved' ((& $stored) -eq 'Renamed One|x1|null|') (& $stored)
}
finally {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}
exit (Complete-Run 'business-logic-tests.csv')
