# Allowed operations, resident-scope consistency and account linking, on the TEST database only.
# It never reloads or empties the database: it creates its own fixtures (names ZZFX, phones 0999...),
# removes only those, and then checks that every table is back to its starting checksum.
# Every write is verified in the database; HTTP 200/302 alone is not accepted.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Results = New-Object System.Collections.Generic.List[object]
$Month = Get-Date -Format 'yyyy-MM'

function Send-Http($Who, [string]$Path, $Form, [string]$Referer, $File) {
    $req = [Net.HttpWebRequest]::Create("$Base$Path")
    $req.AllowAutoRedirect = $false
    $req.CookieContainer = $Who.Jar
    $req.Proxy = $null
    $req.Timeout = 20000
    if ($Referer) { $req.Referer = "$Base$Referer" }
    if ($null -ne $Form) {
        $fields = @{ csrf_token = $Who.Token }
        foreach ($k in $Form.Keys) { $fields[$k] = $Form[$k] }
        $req.Method = 'POST'
        if ($File) {
            $b = 'authztest' + [Guid]::NewGuid().ToString('N')
            $text = ''
            foreach ($k in $fields.Keys) { $text += "--$b`r`nContent-Disposition: form-data; name=`"$k`"`r`n`r`n$($fields[$k])`r`n" }
            $text += "--$b`r`nContent-Disposition: form-data; name=`"$($File.Field)`"; filename=`"test.csv`"`r`nContent-Type: text/csv`r`n`r`n$($File.Content)`r`n--$b--`r`n"
            $req.ContentType = "multipart/form-data; boundary=$b"
        } else {
            $text = ($fields.GetEnumerator() | ForEach-Object { $_.Key + '=' + [Uri]::EscapeDataString([string]$_.Value) }) -join '&'
            $req.ContentType = 'application/x-www-form-urlencoded'
        }
        $bytes = [Text.Encoding]::UTF8.GetBytes($text)
        $req.ContentLength = $bytes.Length
        $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length); $s.Close()
    }
    try { $res = $req.GetResponse() }
    catch [Net.WebException] { $res = $_.Exception.Response; if (-not $res) { throw } }
    $reader = New-Object IO.StreamReader($res.GetResponseStream(), [Text.Encoding]::UTF8)
    $out = [pscustomobject]@{ Status = [int]$res.StatusCode; Body = $reader.ReadToEnd() }
    $res.Close()
    return $out
}

function New-User([string]$Name, [string]$Email, [string]$Password) {
    if (-not $Password) { $Password = Get-DemoPasswordFor $Email }
    $who = [pscustomobject]@{ Name = $Name; Jar = New-Object Net.CookieContainer; Token = '' }
    $page = Send-Http $who '/users/login'
    $who.Token = [regex]::Match($page.Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value
    $r = Send-Http $who '/users/login' @{ email = $Email; password = $Password }
    if ($r.Status -ne 302) { throw "login failed for $Name (HTTP $($r.Status))" }
    # the CSRF token is replaced at login
    $who.Token = [regex]::Match((Send-Http $who '/users/profile').Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value
    return $who
}

$Tables = Get-DataTables
function Get-Sum { (Invoke-TestSql "CHECKSUM TABLE $Tables" 'apartment_test') -join ';' }
function Sql([string]$q) { Invoke-TestSql $q 'apartment_test' }
function Val([string]$q) { [string](Sql $q) }

function Add-Result([string]$Group, [string]$Who, [string]$Case, [bool]$Ok, [string]$Detail) {
    $Results.Add([pscustomobject]@{ Group = $Group; Who = $Who; Case = $Case; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = $Detail })
}

# Allowed write: the database must not already match, and must match after the request.
function Op([string]$Group, $Who, [string]$Case, [string]$Path, $Form, [string]$Query, [string]$Expected, [string]$Referer, $File) {
    $old = Val $Query
    $r = Send-Http $Who $Path $Form $Referer $File
    $new = Val $Query
    $ok = $old -ne $Expected -and $new -eq $Expected -and $r.Status -in 200, 302 -and $r.Body -notmatch 'Fatal error|Uncaught '
    Add-Result $Group $Who.Name $Case $ok $(if ($ok) { '' } else { "status $($r.Status), before='$old' after='$new' expected='$Expected'" })
}

function Read-Ok([string]$Group, $Who, [string]$Path, [string]$Must) {
    $r = Send-Http $Who $Path
    $ok = $r.Status -eq 200 -and $r.Body -match $Must -and $r.Body -notmatch 'Fatal error|Uncaught '
    Add-Result $Group $Who.Name "read $Path" $ok $(if ($ok) { '' } else { "status $($r.Status), expected to contain '$Must'" })
}

function Deny([string]$Group, $Who, [string]$Case, [string]$Path, $Form, [string]$Referer, $File) {
    $before = Get-Sum
    $r = Send-Http $Who $Path $Form $Referer $File
    $same = (Get-Sum) -eq $before
    $ok = $r.Status -eq 403 -and $same -and $r.Body -notmatch 'ZZFX|0999'
    Add-Result $Group $Who.Name $Case $ok $(if ($ok) { '' } else { "status $($r.Status), database unchanged=$same" })
}

function New-Csv([string]$Field, [string[]]$Lines) { @{ Field = $Field; Content = ($Lines -join "`r`n") + "`r`n" } }
function New-ResidentForm([string]$Name, [string]$Phone, [string]$Card) {
    @{ fullname = $Name; phone = $Phone; id_card = $Card; email = "$Phone@fixture.test"; dob = '1990-01-01'; gender = 'Nam' }
}
function Vehicle([string]$Plate) { "SELECT COUNT(*) FROM vehicles WHERE license_plate='$Plate'" }

$MarkerRows = "SELECT (SELECT COUNT(*) FROM users WHERE phone LIKE '0999%' OR email LIKE '%@fixture.test') + (SELECT COUNT(*) FROM buildings WHERE name LIKE 'ZZFX%') + (SELECT COUNT(*) FROM residents WHERE phone LIKE '0999%' OR id_card LIKE 'ZZFX%') + (SELECT COUNT(*) FROM vehicles WHERE license_plate LIKE 'ZZFX%')"

function Remove-Fixtures {
    Sql "DELETE FROM bills WHERE room_id IN (SELECT a.id FROM apartments a JOIN buildings b ON b.id=a.building_id WHERE b.name LIKE 'ZZFX%')"
    Sql "DELETE FROM vehicles WHERE license_plate LIKE 'ZZFX%'"
    Sql "DELETE FROM buildings WHERE name LIKE 'ZZFX%'"
    Sql "DELETE FROM residents WHERE phone LIKE '0999%' OR id_card LIKE 'ZZFX%'"
    Sql "DELETE FROM users WHERE phone LIKE '0999%' OR email LIKE '%@fixture.test'"
}

# ---------------- record the starting state
if ((Val $MarkerRows) -ne '0') { throw 'Rows with the fixture markers already exist. Nothing was changed; check them by hand.' }
New-Item -ItemType Directory -Force "$Repo\.runtime\backup" | Out-Null
& "$MysqlBin\mysqldump.exe" "--defaults-file=$RootCnf" --default-character-set=utf8mb4 --single-transaction "--result-file=$Repo\.runtime\backup\apartment_test-before-positive.sql" apartment_test
if ($LASTEXITCODE -ne 0) { throw 'backup failed; no test was run' }
$Start = Get-Sum

try {
    # ---------------- fixtures
    foreach ($u in @(@('ZZFX Manager One', '0999000001', 'fxm1', 'manager'), @('ZZFX Manager Two', '0999000002', 'fxm2', 'manager'),
                     @('ZZFX Orphan Account', '0999000003', 'orphan', 'resident'), @('ZZFX Mail Account', '0999000004', 'mail', 'resident'))) {
        Sql "INSERT INTO users (fullname,email,phone,password,salt,role,avatar) SELECT '$($u[0])','$($u[2])@fixture.test','$($u[1])',password,salt,'$($u[3])',avatar FROM users WHERE email='manager.a@example.test'"
    }
    $m1 = Val "SELECT id FROM users WHERE phone='0999000001'"
    $m2 = Val "SELECT id FROM users WHERE phone='0999000002'"
    foreach ($n in 1, 2) { Sql "INSERT INTO buildings (name,room_prefix,address,total_floors,total_basements) VALUES ('ZZFX Tower $n','ZZ$n','fixture',3,1)" }
    $b1 = Val "SELECT id FROM buildings WHERE name='ZZFX Tower 1'"
    $b2 = Val "SELECT id FROM buildings WHERE name='ZZFX Tower 2'"
    Sql "INSERT INTO building_managers (building_id,manager_id) VALUES ($b1,$m1),($b2,$m2)"
    foreach ($a in @(@($b1, '101'), @($b1, '102'), @($b1, '103'), @($b2, '101'), @($b2, '102'))) {
        Sql "INSERT INTO apartments (building_id,floor_number,room_number_suffix,full_room_name,area,rent_price,status) VALUES ($($a[0]),1,'$($a[1].Substring(1))','ZZFX$($a[0])-$($a[1])',30,1000000,'available')"
    }
    function Apt($b, $n) { Val "SELECT id FROM apartments WHERE building_id=$b AND full_room_name='ZZFX$b-$n'" }
    $a1 = Apt $b1 '101'; $a2 = Apt $b1 '102'; $a3 = Apt $b1 '103'; $c1 = Apt $b2 '101'; $c2 = Apt $b2 '102'
    foreach ($b in $b1, $b2) { Sql "INSERT INTO basements (building_id,name,max_motorbikes,max_cars) VALUES ($b,'ZZFX B1',10,10)" }
    $p1 = Val "SELECT id FROM basements WHERE building_id=$b1"
    $p2 = Val "SELECT id FROM basements WHERE building_id=$b2"

    # resident relations: name, phone suffix, residents.building_id, linked buildings
    function New-Resident($name, $phone, $own, $links) {
        Sql "INSERT INTO residents (user_id,building_id,fullname,phone,id_card) VALUES (NULL,$own,'$name','$phone','ZZFX$phone')"
        $id = Val "SELECT id FROM residents WHERE phone='$phone'"
        foreach ($l in $links) { Sql "INSERT INTO resident_building (resident_id,building_id) VALUES ($id,$l)" }
        return $id
    }
    $rOne      = New-Resident 'ZZFX One building'   '0999100001' 'NULL' @($b1)
    $rMulti    = New-Resident 'ZZFX Two buildings'  '0999100002' 'NULL' @($b1, $b2)
    $rDup      = New-Resident 'ZZFX Duplicate link' '0999100003' 'NULL' @($b1, $b1)
    $rStale    = New-Resident 'ZZFX Stale column'   '0999100004' $b2    @($b1)
    $rColumn   = New-Resident 'ZZFX Column only'    '0999100005' $b1    @()
    $rConflict = New-Resident 'ZZFX Room conflict'  '0999100006' 'NULL' @($b1)
    $rNoLink   = New-Resident 'ZZFX Room no link'   '0999100007' 'NULL' @()
    Sql "UPDATE apartments SET resident_id=$rConflict, status='rented' WHERE id=$c2"
    Sql "UPDATE apartments SET resident_id=$rNoLink, status='rented' WHERE id=$a3"
    Sql "INSERT INTO vehicles (resident_id,building_id,basement_id,vehicle_type,license_plate,brand) VALUES ($rOne,$b1,$p2,'car','ZZFX-MIXED','x')"
    Sql "INSERT INTO vehicles (resident_id,building_id,basement_id,vehicle_type,license_plate,brand) VALUES ($rColumn,$b1,$p1,'car','ZZFX-NOLINK','x')"
    $mixed = Val "SELECT id FROM vehicles WHERE license_plate='ZZFX-MIXED'"

    @(foreach ($q in "SELECT CONCAT('building ',id,' ',name) FROM buildings WHERE name LIKE 'ZZFX%'",
                      "SELECT CONCAT('user ',id,' ',fullname) FROM users WHERE phone LIKE '0999%'",
                      "SELECT CONCAT('resident ',id,' ',fullname) FROM residents WHERE phone LIKE '0999%'") { Sql $q }) |
        Set-Content "$Repo\.runtime\logs\fixtures-positive.txt" -Encoding UTF8

    $admin = New-User 'admin' 'admin@example.test'
    $mgr   = New-User 'manager 1' 'fxm1@fixture.test' (Get-DemoPassword 'manager_a')
    $mgr2  = New-User 'manager 2' 'fxm2@fixture.test' (Get-DemoPassword 'manager_a')

    # ---------------- resident scope consistency
    $g = 'scope'
    $edit = { param($n, $ph) @{ fullname = $n; phone = $ph; id_card = "ZZFX$ph"; email = ''; dob = '1990-01-01'; gender = 'Nam' } }
    Read-Ok $g $mgr "/residents/get_vehicles_json/$rOne" '^\['
    Deny $g $mgr2 'one building: other manager cannot read' "/residents/get_vehicles_json/$rOne" $null
    Op $g $mgr 'one building, no room: manager edits' "/residents/edit/$rOne" (& $edit 'ZZFX One edited' '0999100001') "SELECT fullname FROM residents WHERE id=$rOne" 'ZZFX One edited'
    Read-Ok $g $mgr "/residents/get_vehicles_json/$rMulti" '^\['
    Read-Ok $g $mgr2 "/residents/get_vehicles_json/$rMulti" '^\['
    foreach ($w in $mgr, $mgr2) {
        Deny $g $w 'two buildings: single-building manager cannot edit' "/residents/edit/$rMulti" (& $edit 'x' '0999100002')
        Deny $g $w 'two buildings: single-building manager cannot delete' "/residents/delete/$rMulti" @{}
    }
    Deny $g $mgr2 'duplicate link rows grant nothing extra' "/residents/get_vehicles_json/$rDup" $null
    Op $g $mgr 'duplicate link rows: owner still manages' "/residents/edit/$rDup" (& $edit 'ZZFX Dup edited' '0999100003') "SELECT fullname FROM residents WHERE id=$rDup" 'ZZFX Dup edited'
    Deny $g $mgr2 'stale residents.building_id grants no read' "/residents/get_vehicles_json/$rStale" $null
    Deny $g $mgr2 'stale residents.building_id grants no edit' "/residents/edit/$rStale" (& $edit 'x' '0999100004')
    Deny $g $mgr 'conflicting residents.building_id blocks edit' "/residents/edit/$rStale" (& $edit 'x' '0999100004')
    Deny $g $mgr 'conflicting residents.building_id blocks delete' "/residents/delete/$rStale" @{}
    Deny $g $mgr 'column only, no link: manager denied' "/residents/get_vehicles_json/$rColumn" $null
    Read-Ok $g $admin "/residents/get_vehicles_json/$rColumn" '^\['
    Deny $g $mgr2 'room without link grants no read' "/residents/get_vehicles_json/$rConflict" $null
    Deny $g $mgr 'conflicting room blocks edit' "/residents/edit/$rConflict" (& $edit 'x' '0999100006')
    Deny $g $mgr 'conflicting room blocks delete' "/residents/delete/$rConflict" @{}
    Deny $g $mgr 'conflicting room blocks unassign' "/residents/unassign/$rConflict" @{}
    Deny $g $mgr2 'unassign needs a link, not only the room' "/residents/unassign/$rConflict" @{}
    Deny $g $mgr 'own room, no link: manager denied' "/residents/get_vehicles_json/$rNoLink" $null
    $r = Send-Http $mgr "/residents/get_vehicles_json/$rOne"
    Add-Result $g 'manager 1' 'vehicle with basement in another building is hidden' ($r.Status -eq 200 -and $r.Body -notmatch 'ZZFX-MIXED') $r.Body
    Deny $g $mgr 'vehicle with basement in another building cannot be deleted' "/residents/delete_vehicle/$mixed" @{} '/residents'

    $r = Send-Http $mgr "/apartments/basement?building_id=$b1"
    Add-Result $g 'manager 1' 'basement: unlinked vehicle owner is masked' ($r.Status -eq 200 -and $r.Body -match 'ZZFX-NOLINK' -and $r.Body -notmatch 'ZZFX Column only|0999100005') "status $($r.Status)"
    $r = Send-Http $admin "/apartments/basement?building_id=$b1"
    Add-Result $g 'admin' 'basement: admin still sees the owner' ($r.Status -eq 200 -and $r.Body -match 'ZZFX Column only') "status $($r.Status)"
    $r = Send-Http $mgr2 "/apartments/basement?building_id=$b2"
    Add-Result $g 'manager 2' 'basement: vehicle of another building is not listed' ($r.Status -eq 200 -and $r.Body -notmatch 'ZZFX-MIXED') "status $($r.Status)"

    # ---------------- account linking by a manager
    $g = 'account link'
    Deny $g $mgr 'phone of an existing account without resident record' "/residents/add?building_id=$b1" (New-ResidentForm 'ZZFX Link' '0999000003' 'ZZFXL1')
    Deny $g $mgr 'phone of the admin account' "/residents/add?building_id=$b1" (New-ResidentForm 'ZZFX Link' '0000000001' 'ZZFXL2')
    Deny $g $mgr 'same, from the room assign form' "/residents/assign/$a1" ((New-ResidentForm 'ZZFX Link' '0999000003' 'ZZFXL3') + @{ action_type = 'manual_create' })
    $before = Get-Sum
    $csv = New-Csv 'file_excel' @('name,phone,idcard,email,dob,gender', 'ZZFX Link,0999000003,999000000031,,1990-01-01,Nam',
                                  'ZZFX Link,0999000099,999000000099,mail@fixture.test,1990-01-01,Nam')
    $r = Send-Http $mgr '/residents/import' @{ return_building = $b1 } $null $csv
    Add-Result $g 'manager 1' 'import skips rows matching an existing account (phone, email)' ($r.Status -eq 302 -and (Get-Sum) -eq $before) "status $($r.Status)"
    # 007: a matching phone is not proof of identity, so not even an admin links silently
    $before = Get-Sum
    $null = Send-Http $admin "/residents/add?building_id=$b1" (New-ResidentForm 'ZZFX Admin link' '0999000003' 'ZZFXL4')
    Add-Result $g 'admin' 'adding with an existing account phone creates and links nothing' ((Get-Sum) -eq $before) ''

    # ---------------- admin: allowed operations
    $g = 'admin'
    $who = "SELECT COUNT(*) FROM residents r JOIN resident_building rb ON rb.resident_id=r.id WHERE r.phone='0999200001' AND rb.building_id=$b1"
    Op $g $admin 'add resident' "/residents/add?building_id=$b1" (New-ResidentForm 'ZZFX Admin resident' '0999200001' 'ZZFXA1') $who '1'
    $ra = Val "SELECT id FROM residents WHERE phone='0999200001'"
    Op $g $admin 'edit resident' "/residents/edit/$ra" (& $edit 'ZZFX Admin edited' '0999200001') "SELECT fullname FROM residents WHERE id=$ra" 'ZZFX Admin edited'
    Op $g $admin 'assign apartment' '/residents/assign_direct' @{ resident_id = $ra; apartment_id = $a1; current_building_id = $b1 } "SELECT CONCAT(resident_id,'|',status) FROM apartments WHERE id=$a1" "$ra|rented"
    Op $g $admin 'add vehicle' '/residents/add_vehicle' @{ resident_id = $ra; building_id = $b1; basement_id = $p1; vehicle_type = 'car'; license_plate = 'ZZFX-ADM'; brand = 'x' } (Vehicle 'ZZFX-ADM') '1' '/residents'
    $v = Val "SELECT id FROM vehicles WHERE license_plate='ZZFX-ADM'"
    Op $g $admin 'delete vehicle' "/residents/delete_vehicle/$v" @{} (Vehicle 'ZZFX-ADM') '0' '/residents'
    Op $g $admin 'unassign apartment' "/residents/unassign/$ra" @{ return_room = $a1 } "SELECT CONCAT(IFNULL(resident_id,'none'),'|',status) FROM apartments WHERE id=$a1" 'none|available'
    # Design decision: a building relation must exist first; the existing add-resident flow creates it.
    Deny $g $admin 'cannot assign a resident to a building without a link' '/residents/assign_direct' @{ resident_id = $ra; apartment_id = $c1 }
    # 007: the add form only offers the existing profile; linking is a separate explicit request
    $before = Get-Sum
    $r = Send-Http $admin "/residents/add?building_id=$b2" (New-ResidentForm 'ZZFX Admin resident' '0999200001' 'ZZFXA1')
    Add-Result $g 'admin' 'add form with a known phone shows confirmation and writes nothing' ((Get-Sum) -eq $before -and $r.Body -match 'residents/link_building') "status $($r.Status)"
    Op $g $admin 'link existing resident to a second building (explicit)' '/residents/link_building' @{ resident_id = $ra; building_id = $b2 } "SELECT COUNT(*) FROM resident_building WHERE resident_id=$ra AND building_id=$b2" '1'
    Add-Result $g 'admin' 'linking does not duplicate the resident record' ((Val "SELECT COUNT(*) FROM residents WHERE phone='0999200001'") -eq '1') ''
    Op $g $admin 'assign after linking' '/residents/assign_direct' @{ resident_id = $ra; apartment_id = $c1 } "SELECT resident_id FROM apartments WHERE id=$c1" $ra
    Op $g $admin 'delete resident' "/residents/delete/$ra" @{ return_building = $b1 } "SELECT COUNT(*) FROM residents WHERE id=$ra" '0'
    Op $g $admin 'edit building' "/buildings/edit/$b2" @{ name = 'ZZFX Tower 2'; prefix = 'ZZ2'; address = 'fixture edited'; total_floors = '4'; total_basements = '1' } "SELECT CONCAT(address,'|',total_floors) FROM buildings WHERE id=$b2" 'fixture edited|4'
    Op $g $admin 'add service' '/services/add' @{ building_id = $b2; name = 'ZZFX Svc'; description = 'x'; price = '1000'; unit = 'x' } "SELECT COUNT(*) FROM services WHERE building_id=$b2 AND name='ZZFX Svc'" '1'
    $s = Val "SELECT id FROM services WHERE building_id=$b2 AND name='ZZFX Svc'"
    Op $g $admin 'edit service' '/services/update' @{ building_id = $b2; id = $s; name = 'ZZFX Svc edited'; description = 'x'; price = '2000'; unit = 'x' } "SELECT CONCAT(name,'|',price) FROM services WHERE id=$s" 'ZZFX Svc edited|2000'
    Op $g $admin 'delete service' "/services/delete/$s" @{ return_building = $b2 } "SELECT COUNT(*) FROM services WHERE id=$s" '0'
    Op $g $admin 'add manager' '/managers/add' @{ fullname = 'ZZFX New manager'; phone = '0999300001'; email = 'new@fixture.test' } "SELECT role FROM users WHERE phone='0999300001'" 'manager'
    $nm = Val "SELECT id FROM users WHERE phone='0999300001'"
    Op $g $admin 'update manager and assignment' "/managers/update/$nm" @{ fullname = 'ZZFX Renamed'; phone = '0999300001'; email = 'new@fixture.test'; 'buildings[]' = $b1 } "SELECT CONCAT(u.fullname,'|',bm.building_id) FROM users u JOIN building_managers bm ON bm.manager_id=u.id WHERE u.id=$nm" "ZZFX Renamed|$b1"
    $csv = New-Csv 'file_csv' @('name,phone,email', 'ZZFX Imported manager,0999300002,imp@fixture.test')
    Op $g $admin 'import manager into a building' "/managers/import/$b2" @{} "SELECT CONCAT(u.role,'|',bm.building_id) FROM users u JOIN building_managers bm ON bm.manager_id=u.id WHERE u.phone='0999300002'" "manager|$b2" $null $csv
    Op $g $admin 'assign existing manager to a building' "/managers/assign/$b2" @{ assign_id = $nm } "SELECT COUNT(*) FROM building_managers WHERE manager_id=$nm AND building_id=$b2" '1'
    Op $g $admin 'remove manager from a building' "/managers/assign/$b2" @{ remove_id = $nm } "SELECT COUNT(*) FROM building_managers WHERE manager_id=$nm AND building_id=$b2" '0'
    Op $g $admin 'delete manager' "/managers/delete/$nm" @{} "SELECT COUNT(*) FROM users WHERE id=$nm" '0'

    # ---------------- manager: allowed operations inside the assigned building
    $g = 'manager'
    Op $g $mgr 'add resident' "/residents/add?building_id=$b1" (New-ResidentForm 'ZZFX Mgr resident' '0999400001' 'ZZFXM1') "SELECT COUNT(*) FROM residents r JOIN resident_building rb ON rb.resident_id=r.id WHERE r.phone='0999400001' AND rb.building_id=$b1" '1'
    $rm = Val "SELECT id FROM residents WHERE phone='0999400001'"
    Read-Ok $g $mgr "/residents?building_id=$b1" 'ZZFX Mgr resident'
    Op $g $mgr 'edit resident' "/residents/edit/$rm" (& $edit 'ZZFX Mgr edited' '0999400001') "SELECT fullname FROM residents WHERE id=$rm" 'ZZFX Mgr edited'
    Op $g $mgr 'assign apartment (list)' "/residents/assign/$a1" @{ action_type = 'choose_from_list'; resident_id = $rm } "SELECT resident_id FROM apartments WHERE id=$a1" $rm
    Read-Ok $g $mgr "/residents/detail/$a1" "ZZFX$b1-101"
    Op $g $mgr 'unassign apartment' "/residents/unassign/$rm" @{ return_room = $a1 } "SELECT IFNULL(resident_id,'none') FROM apartments WHERE id=$a1" 'none'
    Op $g $mgr 'assign apartment (direct)' '/residents/assign_direct' @{ resident_id = $rm; apartment_id = $a2; current_building_id = $b1 } "SELECT resident_id FROM apartments WHERE id=$a2" $rm
    Op $g $mgr 'add vehicle' '/residents/add_vehicle' @{ resident_id = $rm; building_id = $b1; basement_id = $p1; vehicle_type = 'motorbike'; license_plate = 'ZZFX-M1'; brand = 'x' } (Vehicle 'ZZFX-M1') '1' '/residents'
    Read-Ok $g $mgr "/residents/get_vehicles_json/$rm" 'ZZFX-M1'
    $v = Val "SELECT id FROM vehicles WHERE license_plate='ZZFX-M1'"
    Op $g $mgr 'delete vehicle' "/residents/delete_vehicle/$v" @{} (Vehicle 'ZZFX-M1') '0' '/residents'
    Op $g $mgr 'add vehicle from resident edit' "/residents/edit/$rm" ((& $edit 'ZZFX Mgr edited' '0999400001') + @{ building_id = $b1; new_license_plate = 'ZZFX-M2'; new_vehicle_type = 'car'; new_brand = 'x' }) (Vehicle 'ZZFX-M2') '1'
    Op $g $mgr 'add service' '/services/add' @{ building_id = $b1; name = 'ZZFX MSvc'; description = 'x'; price = '1000'; unit = 'x' } "SELECT COUNT(*) FROM services WHERE building_id=$b1 AND name='ZZFX MSvc'" '1'
    $s = Val "SELECT id FROM services WHERE building_id=$b1 AND name='ZZFX MSvc'"
    Op $g $mgr 'edit service' '/services/update' @{ building_id = $b1; id = $s; name = 'ZZFX MSvc edited'; description = 'x'; price = '1500'; unit = 'x' } "SELECT CONCAT(name,'|',price) FROM services WHERE id=$s" 'ZZFX MSvc edited|1500'
    Op $g $mgr 'register service for a room' '/residents/save_services' @{ room_id = $a2; 'services[]' = $s } "SELECT service_id FROM apartment_services WHERE apartment_id=$a2" $s
    Op $g $mgr 'delete service' "/services/delete/$s" @{ return_building = $b1 } "SELECT COUNT(*) FROM services WHERE id=$s" '0'
    $price = (Val 'SELECT CONCAT(price_lv1,'' '',price_lv2,'' '',price_lv3) FROM utility_prices ORDER BY id DESC LIMIT 1') -split ' '
    $prices = 'SELECT GROUP_CONCAT(price_lv1,price_lv2,price_lv3 ORDER BY id) FROM utility_prices'
    $oldPrices = Val $prices
    Op $g $mgr 'enter water reading (form sends current prices)' '/residents/save_utility' @{ room_id = $a2; month = $Month; water_new = '15'; water_old = '10'; price_lv1 = $price[0]; price_lv2 = $price[1]; price_lv3 = $price[2] } "SELECT water_new FROM utility_readings WHERE apartment_id=$a2 AND month='$Month'" '15'
    Add-Result $g 'manager 1' 'global water prices untouched' ((Val $prices) -eq $oldPrices) ''
    Read-Ok $g $mgr "/residents/detail/$a2" 'name="price_lv1"[^>]*readonly'
    Op $g $mgr 'management price' '/residents/save_management' @{ room_id = $a2; management_price = '6500' } "SELECT management_price FROM apartments WHERE id=$a2" '6500'
    $shown = [regex]::Match((Send-Http $mgr "/residents/detail/$a2").Body, 'id="issueModal"[\s\S]*?name="total_money" value="(\d+)"').Groups[1].Value
    Op $g $mgr 'issue bill' '/residents/issue_bill' @{ room_id = $a2; month = $Month; total_money = $shown } "SELECT CONCAT(status,'|',total_money) FROM bills WHERE room_id=$a2 AND month='$Month'" "0|$shown"
    Op $g $mgr 'confirm payment' '/residents/confirm_payment' @{ room_id = $a2; month = $Month; total_money = $shown } "SELECT CONCAT(status,'|',total_money) FROM bills WHERE room_id=$a2 AND month='$Month'" "1|$shown"
    Op $g $mgr 'edit apartment' "/apartments/edit/$a3" @{ status = 'debt'; room_type = 'ZZFX'; area = '31'; rent_price = '1100000' } "SELECT CONCAT(status,'|',rent_price) FROM apartments WHERE id=$a3" 'debt|1100000'
    Op $g $mgr 'basement configuration' "/apartments/basement?building_id=$b1" @{ update_config = '1'; basement_id = $p1; max_bikes = '11'; max_cars = '12'; fee_bike = '100'; fee_car = '200' } "SELECT CONCAT(max_motorbikes,'|',max_cars) FROM basements WHERE id=$p1" '11|12'
    $csv = New-Csv 'file_excel' @('name,phone,idcard,email,dob,gender', 'ZZFX Mgr import,0999400002,999000000402,,1990-01-01,Nam')
    Op $g $mgr 'import resident' '/residents/import' @{ return_building = $b1 } "SELECT COUNT(*) FROM residents r JOIN resident_building rb ON rb.resident_id=r.id WHERE r.phone='0999400002' AND rb.building_id=$b1" '1' $null $csv
    $ri = Val "SELECT id FROM residents WHERE phone='0999400002'"
    Op $g $mgr 'delete resident' "/residents/delete/$ri" @{ return_building = $b1 } "SELECT COUNT(*) FROM residents WHERE id=$ri" '0'
}
finally {
    Remove-Fixtures
}

Add-Result 'cleanup' 'script' 'no fixture row is left' ((Val $MarkerRows) -eq '0') ''
Add-Result 'cleanup' 'script' 'every table is back to its starting checksum' ((Get-Sum) -eq $Start) ''

$Results | Export-Csv "$Repo\.runtime\logs\authz-positive-results.csv" -NoTypeInformation -Encoding UTF8
$Results | Group-Object Group | ForEach-Object {
    '{0,-13} PASS={1} FAIL={2}' -f $_.Name, @($_.Group | Where-Object Result -eq 'PASS').Count, @($_.Group | Where-Object Result -eq 'FAIL').Count
}
$failed = @($Results | Where-Object Result -eq 'FAIL')
if ($failed) { $failed | Format-Table Group, Who, Case, Detail -AutoSize -Wrap | Out-String -Width 200 }
"TOTAL PASS=$($Results.Count - $failed.Count) FAIL=$($failed.Count) of $($Results.Count)"
if ($failed) { exit 1 }
