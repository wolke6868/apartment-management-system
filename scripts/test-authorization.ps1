# Authorization tests against the LOCAL test site and the TEST database only.
# It reloads the fake demo data before and after the run (all rows in apartment_test are replaced).
# Raw HTTP: no auto-redirect, no sub-resources, no external hosts.
# A denied request passes only if status, response body AND database checksums are all as expected.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Results = New-Object System.Collections.Generic.List[object]
$PhpErr = '(<b>)?(Fatal error|Parse error|Warning|Notice|Deprecated)(</b>)?:\s|Uncaught |SQLSTATE'
# Fake data of each tower; none of it may appear in a response to someone without access.
$MarkA = 'Demo Tower A-|Demo Resident (One|Two)|Demo (Gym|Cleaning)|TEST-00[12]|resident[12]@example'
$MarkB = 'Demo Tower B-|Demo Resident Three|Demo (Pool|Hall)|TEST-003|resident3@example'
$MarkAll = "$MarkA|$MarkB|manager\.[ab]@example|apartment_test|127\.0\.0\.1;port"

function Send-Http($Who, [string]$Path, $Form, [hashtable]$Headers, $File) {
    $req = [Net.HttpWebRequest]::Create("$Base$Path")
    $req.AllowAutoRedirect = $false
    $req.CookieContainer = $Who.Jar
    $req.Proxy = $null
    $req.Timeout = 20000
    if ($Headers) {
        foreach ($k in $Headers.Keys) {
            if ($k -eq 'Referer') { $req.Referer = $Headers[$k] }
            elseif ($k -eq 'Accept') { $req.Accept = $Headers[$k] }
            else { $req.Headers.Add($k, $Headers[$k]) }
        }
    }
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
    $out = [pscustomobject]@{ Status = [int]$res.StatusCode; Location = $res.Headers['Location']; Type = $res.ContentType; Body = $reader.ReadToEnd() }
    $res.Close()
    return $out
}

function New-Guest {
    $who = [pscustomobject]@{ Name = 'guest'; Jar = New-Object Net.CookieContainer; Token = '' }
    $page = Send-Http $who '/users/login'
    $who.Token = [regex]::Match($page.Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value
    return $who
}

function New-User([string]$Name, [string]$Email, [string]$Password) {
    if (-not $Password) { $Password = Get-DemoPasswordFor $Email }
    $who = New-Guest
    $who.Name = $Name
    $r = Send-Http $who '/users/login' @{ email = $Email; password = $Password }
    if ($r.Status -ne 302 -or $r.Location -ne "$Base/dashboard") { throw "login failed for $Name (HTTP $($r.Status))" }
    # the CSRF token is replaced at login
    $who.Token = [regex]::Match((Send-Http $who '/users/profile').Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value
    return $who
}

$Tables = Get-DataTables
function Get-Sum { (Invoke-TestSql "CHECKSUM TABLE $Tables" 'apartment_test') -join ';' }
function Sql([string]$q) { Invoke-TestSql $q 'apartment_test' }

function Add-Result([string]$Group, [string]$Who, [string]$Case, [bool]$Ok, [string]$Detail) {
    $Results.Add([pscustomobject]@{ Group = $Group; Who = $Who; Case = $Case; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = $Detail })
}

# Denied: expected status, no protected data or PHP error in the body, database untouched.
function Test-Deny([string]$Group, $Who, [int]$Status, [string]$Path, $Form, $Marker = $MarkAll, $Headers, $File) {
    $before = Get-Sum
    $r = Send-Http $Who $Path $Form $Headers $File
    $why = @()
    if ($r.Status -ne $Status) { $why += "status $($r.Status), expected $Status" }
    if ($Status -eq 302 -and ($r.Location -ne "$Base/users/login" -or $r.Body.Length -ne 0)) { $why += "location=$($r.Location) body=$($r.Body.Length) bytes" }
    if ($r.Body -match $Marker) { $why += "data in body: $($Matches[0])" }
    if ($r.Body -match $PhpErr) { $why += 'PHP error in body' }
    if ((Get-Sum) -ne $before) { $why += 'DATABASE CHANGED' }
    $method = if ($null -ne $Form) { 'POST' } else { 'GET' }
    Add-Result $Group $Who.Name "deny $method $Path" ($why.Count -eq 0) ($why -join '; ')
    return
}

# Allowed page: 200, contains $Must, not $MustNot, no PHP error.
function Test-Page([string]$Group, $Who, [string]$Path, [string]$Must = '', [string]$MustNot = '') {
    $r = Send-Http $Who $Path
    $why = @()
    if ($r.Status -ne 200) { $why += "status $($r.Status)" }
    if ($Must -and $r.Body -notmatch $Must) { $why += "missing: $Must" }
    if ($MustNot -and $r.Body -match $MustNot) { $why += "unexpected: $($Matches[0])" }
    if ($r.Body -match 'Fatal error|Uncaught ') { $why += 'PHP fatal' }
    Add-Result $Group $Who.Name "allow GET $Path" ($why.Count -eq 0) ($why -join '; ')
}

# Allowed write: request is accepted and $Query returns $Expected afterwards.
function Test-Write([string]$Group, $Who, [string]$Case, [string]$Path, $Form, [string]$Query, [string]$Expected, $Headers, $File) {
    $r = Send-Http $Who $Path $Form $Headers $File
    $actual = [string](Sql $Query)
    $ok = ($r.Status -in 200, 302) -and $actual -eq $Expected -and $r.Body -notmatch 'Fatal error|Uncaught '
    Add-Result $Group $Who.Name $Case $ok $(if ($ok) { '' } else { "status $($r.Status), db='$actual' expected='$Expected'" })
}

function New-Csv([string]$Phone, [string]$IdCard) {
    @{ Field = 'file_excel'; Content = "name,phone,idcard,email,dob,gender`r`nDemo Import,$Phone,$IdCard,,1990-01-01,Nam`r`n" }
}

$resident = @{ fullname = 'Demo Changed'; phone = '0000000999'; id_card = 'TEST00000999'; email = 'changed@example.test'; dob = '1990-01-01'; gender = 'Nam' }
function With([hashtable]$Base_, [hashtable]$Extra) { $h = $Base_.Clone(); foreach ($k in $Extra.Keys) { $h[$k] = $Extra[$k] }; $h }

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    # Fixtures: unassigned manager (90), manager of both towers (91), resident shared by both towers (90).
    Sql "INSERT INTO users (id,fullname,email,phone,password,salt,role,avatar) SELECT 90,'Fixture Manager C','manager.c@example.test','0000000090',password,salt,'manager',avatar FROM users WHERE id=2"
    Sql "INSERT INTO users (id,fullname,email,phone,password,salt,role,avatar) SELECT 91,'Fixture Manager D','manager.d@example.test','0000000091',password,salt,'manager',avatar FROM users WHERE id=2"
    Sql "INSERT INTO building_managers (building_id,manager_id) VALUES (1,91),(2,91)"
    Sql "INSERT INTO residents (id,user_id,fullname,phone,id_card) VALUES (90,NULL,'Fixture Shared','0000000190','TEST00000090')"
    Sql "INSERT INTO resident_building (resident_id,building_id) VALUES (90,1),(90,2)"
    Sql "INSERT INTO vehicles (id,resident_id,building_id,basement_id,vehicle_type,license_plate,brand) VALUES (90,90,1,1,'motorbike','SHARED-A','x'),(91,90,2,2,'motorbike','SHARED-B','x')"

    $guest = New-Guest
    $admin = New-User 'admin' 'admin@example.test'
    $mgrA  = New-User 'manager A' 'manager.a@example.test'
    $mgrB  = New-User 'manager B' 'manager.b@example.test'
    $mgrC  = New-User 'manager none' 'manager.c@example.test' (Get-DemoPassword 'manager_a')
    $mgrD  = New-User 'manager multi' 'manager.d@example.test' (Get-DemoPassword 'manager_a')
    $res   = New-User 'resident' 'resident3@example.test'

    # ---------------- every protected action (GET without form, POST with form)
    $adminOnly = @(
        @('/admin/dashboard', $null), @('/buildings', $null), @('/buildings/add', $null),
        @('/buildings/add', @{ name = 'X'; address = 'x'; total_floors = '1'; total_basements = '1'; room_prefix = 'X' }),
        @('/buildings/edit/1', $null), @('/buildings/edit/1', @{ name = 'X'; prefix = 'X'; address = 'x'; total_floors = '1'; total_basements = '1' }),
        @('/buildings/delete/1', @{}),
        @('/managers', $null), @('/managers/add', $null), @('/managers/add', @{ fullname = 'X'; phone = '0000000888'; email = 'x@example.test' }),
        @('/managers/assign/1', $null), @('/managers/assign/1', @{ assign_id = '3' }), @('/managers/assign/1', @{ remove_id = '2' }),
        @('/managers/import/1', @{}), @('/managers/edit/2', $null),
        @('/managers/update/2', @{ fullname = 'X'; phone = '0000000888'; email = 'x@example.test' }),
        @('/managers/delete/2', @{}),
        @('/managers/reset_password/2', @{}), @('/residents/reset_account/1', @{}),
        @('/apartments/add_bulk', $null),
        @('/apartments/add_bulk', @{ building_id = '1'; start_floor = '1'; end_floor = '1'; rooms_per_floor = '5'; room_type = 'x'; area = '1' })
    )
    $staff = @(
        @('/apartments', $null), @('/apartments/edit/1', $null), @('/apartments/edit/1', @{ status = 'debt'; room_type = 'x'; area = '1'; rent_price = '1' }),
        @('/apartments/basement?building_id=1', $null), @('/apartments/dashboard/1', $null),
        @('/residents?building_id=1', $null), @('/residents/assign/1', $null), @('/residents/assign/3', @{ action_type = 'choose_from_list'; resident_id = '1' }),
        @('/residents/assign_direct', @{ resident_id = '1'; apartment_id = '3'; current_building_id = '1' }),
        @('/residents/add?building_id=1', $null), @('/residents/add?building_id=1', $resident),
        @('/residents/import_view?building_id=1', $null), @('/residents/download_sample', $null), @('/residents/import', @{ return_building = '1' }),
        @('/residents/detail/1', $null), @('/residents/detail_manager/1', $null), @('/residents/assign_manager/1', $null),
        @('/residents/issue_bill', @{ room_id = '2'; month = (Get-Date -Format 'yyyy-MM'); total_money = '1' }),
        @('/residents/confirm_payment', @{ room_id = '2'; month = (Get-Date -Format 'yyyy-MM'); total_money = '1' }),
        @('/residents/save_utility', @{ room_id = '1'; month = (Get-Date -Format 'yyyy-MM'); water_new = '999'; price_lv1 = '1'; price_lv2 = '1'; price_lv3 = '1' }),
        @('/residents/save_services', @{ room_id = '1' }), @('/residents/save_management', @{ room_id = '1'; management_price = '1' }),
        @('/residents/edit/1', $null), @('/residents/edit/1', $resident), @('/residents/delete/1', @{}), @('/residents/unassign/1', @{}),
        @('/residents/add_vehicle', @{ resident_id = '1'; building_id = '1'; basement_id = '1'; vehicle_type = 'car'; license_plate = 'X-1'; brand = 'x' }),
        @('/residents/delete_vehicle/1', @{}),
        @('/residents/link_building', @{ resident_id = '1'; building_id = '1' }),
        @('/services?building_id=1', $null), @('/services/add', @{ building_id = '1'; name = 'X'; description = 'x'; price = '1'; unit = 'x' }),
        @('/services/update', @{ building_id = '1'; id = '1'; name = 'X'; description = 'x'; price = '1'; unit = 'x' }),
        @('/services/delete/1', @{ return_building = '1' })
    )
    $loggedIn = @(@('/dashboard', $null), @('/users/profile', $null), @('/users/profile', @{ fullname = 'X'; phone = '1' }),
                  @('/users/change_password', @{ current_password = 'x'; new_password = 'xxxxxx'; confirm_password = 'xxxxxx' }))

    # ---------------- 1. GUEST
    foreach ($c in $adminOnly + $staff + $loggedIn) { Test-Deny '1 guest' $guest 302 $c[0] $c[1] }
    Test-Deny '1 guest' $guest 401 '/residents/get_vehicles_json/1' $null
    Test-Deny '1 guest' $guest 401 '/services?building_id=1' $null $MarkAll @{ 'X-Requested-With' = 'XMLHttpRequest' }
    $r = Send-Http $guest '/residents/get_vehicles_json/1'
    Add-Result '1 guest' 'guest' 'AJAX denial is JSON' ($r.Type -like 'application/json*' -and $r.Body -match '"error"') $r.Type
    Test-Page '1 guest' $guest '/users/login' 'name="password"'
    Test-Page '1 guest' $guest '/' '' "apartment_test|port=33"
    Test-Page '1 guest' $guest '/home' '' "apartment_test|port=33"

    # ---------------- 6. RESIDENT (before writes, so the data is pristine)
    foreach ($c in $adminOnly + $staff) { Test-Deny '6 resident' $res 403 $c[0] $c[1] }
    Test-Deny '6 resident' $res 403 '/residents/get_vehicles_json/3' $null
    Test-Page '6 resident' $res '/dashboard' 'bill-card'
    Test-Page '6 resident' $res '/users/profile' 'resident3@example' 'resident[12]@example'

    # ---------------- 3 + 4. MANAGER A / B: objects of the other tower, and admin-only actions
    $sides = @(
        @{ who = $mgrA; g = '3 manager A'; mark = $MarkB; ob = 2; oa = 4; or = 3; ov = 3; os = 3; obs = 2; myb = 1; myfree = 3; myroom = 1; myres = 1; mybs = 1; myphone = '0000000006' },
        @{ who = $mgrB; g = '4 manager B'; mark = $MarkA; ob = 1; oa = 1; or = 1; ov = 1; os = 1; obs = 1; myb = 2; myfree = 5; myroom = 4; myres = 3; mybs = 2; myphone = '0000000004' })
    foreach ($s in $sides) {
        $w = $s.who; $g = $s.g; $m = $s.mark
        foreach ($c in $adminOnly) { Test-Deny $g $w 403 $c[0] $c[1] }
        $cases = @(
            @("/apartments/edit/$($s.oa)", $null),
            @("/apartments/edit/$($s.oa)", @{ status = 'debt'; room_type = 'x'; area = '1'; rent_price = '1' }),
            @("/apartments/dashboard/$($s.oa)", $null),
            @("/apartments/basement?building_id=$($s.ob)", $null),
            @("/apartments/basement?building_id=$($s.ob)", @{ update_config = '1'; basement_id = "$($s.obs)"; max_bikes = '1'; max_cars = '1'; fee_bike = '1'; fee_car = '1' }),
            @("/apartments/basement?building_id=$($s.myb)", @{ update_config = '1'; basement_id = "$($s.obs)"; max_bikes = '1'; max_cars = '1'; fee_bike = '1'; fee_car = '1' }),
            @("/residents?building_id=$($s.ob)", $null),
            @("/residents/assign/$($s.oa)", $null),
            @("/residents/assign_manager/$($s.oa)", $null),
            @("/residents/assign/$($s.myfree)", @{ action_type = 'choose_from_list'; resident_id = "$($s.or)" }),
            @('/residents/assign_direct', @{ resident_id = "$($s.or)"; apartment_id = "$($s.myfree)"; current_building_id = "$($s.myb)" }),
            @('/residents/assign_direct', @{ resident_id = "$($s.myres)"; apartment_id = "$($s.oa)"; current_building_id = "$($s.myb)" }),
            @("/residents/add?building_id=$($s.ob)", $null),
            @("/residents/add?building_id=$($s.ob)", $resident),
            @("/residents/add?building_id=$($s.myb)", (With $resident @{ phone = $s.myphone })),
            @("/residents/import_view?building_id=$($s.ob)", $null),
            @("/residents/detail/$($s.oa)", $null),
            @('/residents/issue_bill', @{ room_id = "$($s.oa)"; month = (Get-Date -Format 'yyyy-MM'); total_money = '1' }),
            @('/residents/confirm_payment', @{ room_id = "$($s.oa)"; month = (Get-Date -Format 'yyyy-MM'); total_money = '1' }),
            @('/residents/save_utility', @{ room_id = "$($s.oa)"; month = (Get-Date -Format 'yyyy-MM'); water_new = '999' }),
            @('/residents/save_services', @{ room_id = "$($s.oa)" }),
            @('/residents/save_services', @{ room_id = "$($s.myroom)"; 'services[]' = "$($s.os)" }),
            @('/residents/save_management', @{ room_id = "$($s.oa)"; management_price = '1' }),
            @("/residents/edit/$($s.or)", $null),
            @("/residents/edit/$($s.or)", $resident),
            @("/residents/edit/$($s.myres)", (With $resident @{ building_id = "$($s.ob)"; new_license_plate = 'X-2'; new_vehicle_type = 'car'; new_brand = 'x' })),
            @("/residents/delete/$($s.or)", @{}),
            @("/residents/unassign/$($s.or)", @{}),
            @('/residents/add_vehicle', @{ resident_id = "$($s.or)"; building_id = "$($s.ob)"; basement_id = "$($s.obs)"; vehicle_type = 'car'; license_plate = 'X-3'; brand = 'x' }),
            @('/residents/add_vehicle', @{ resident_id = "$($s.or)"; building_id = "$($s.myb)"; basement_id = "$($s.mybs)"; vehicle_type = 'car'; license_plate = 'X-4'; brand = 'x' }),
            @('/residents/add_vehicle', @{ resident_id = "$($s.myres)"; building_id = "$($s.myb)"; basement_id = "$($s.obs)"; vehicle_type = 'car'; license_plate = 'X-5'; brand = 'x' }),
            @("/residents/delete_vehicle/$($s.ov)", @{}),
            @("/residents/get_vehicles_json/$($s.or)", $null),
            @('/residents/link_building', @{ resident_id = "$($s.or)"; building_id = "$($s.myb)" }),
            @('/residents/link_building', @{ resident_id = "$($s.myres)"; building_id = "$($s.ob)" }),
            @("/services?building_id=$($s.ob)", $null),
            @('/services/add', @{ building_id = "$($s.ob)"; name = 'X'; description = 'x'; price = '1'; unit = 'x' }),
            @('/services/update', @{ building_id = "$($s.ob)"; id = "$($s.os)"; name = 'X'; description = 'x'; price = '1'; unit = 'x' }),
            @('/services/update', @{ building_id = "$($s.myb)"; id = "$($s.os)"; name = 'X'; description = 'x'; price = '1'; unit = 'x' }),
            @("/services/delete/$($s.os)", @{ return_building = "$($s.myb)" }),
            # shared resident: readable, but not changeable by a single-tower manager
            @('/residents/edit/90', $resident), @('/residents/delete/90', @{})
        )
        foreach ($c in $cases) { Test-Deny $g $w 403 $c[0] $c[1] $m }
        Test-Deny $g $w 403 '/residents/import' @{ return_building = "$($s.ob)" } $m $null (New-Csv '0000000555' 'TEST00000555')
        Test-Deny $g $w 403 '/residents/import' @{ return_room = "$($s.oa)" } $m $null (New-Csv '0000000555' 'TEST00000555')
        # a row that belongs to the other tower is skipped, nothing is written
        $before = Get-Sum
        $r = Send-Http $w '/residents/import' @{ return_building = "$($s.myb)" } $null (New-Csv $s.myphone 'TEST00000556')
        Add-Result $g $w.Name 'import skips resident of the other tower' ($r.Status -eq 302 -and (Get-Sum) -eq $before) "status $($r.Status)"
        $r = Send-Http $w "/apartments?building_id=$($s.ob)"
        Add-Result $g $w.Name 'apartment filter does not show the other tower' ($r.Status -eq 200 -and $r.Body -notmatch $m) "status $($r.Status)"
        Test-Page $g $w "/residents?building_id=$($s.myb)" '' $m
        Test-Page $g $w "/services?building_id=$($s.myb)" '' $m
        Test-Page $g $w "/apartments/basement?building_id=$($s.myb)" '' $m
        Test-Page $g $w "/residents/detail/$($s.myroom)" '' $m
        Test-Page $g $w "/residents/assign_manager/$($s.myroom)" '' $m
        Test-Page $g $w "/apartments/edit/$($s.myroom)"
        Test-Page $g $w '/dashboard' '' $m
    }
    $r = Send-Http $mgrA '/residents/get_vehicles_json/90'
    Add-Result '3 manager A' 'manager A' 'shared resident: JSON lists only own-tower vehicle' ($r.Status -eq 200 -and $r.Body -match 'SHARED-A' -and $r.Body -notmatch 'SHARED-B') $r.Body

    # ---------------- 5. EDGE CASES
    $c0 = '5 edge'
    foreach ($p in '/residents?building_id=1', '/residents?building_id=2', '/services?building_id=1', '/apartments/edit/1', '/apartments/basement?building_id=2',
                   '/residents/detail/4', '/residents/get_vehicles_json/1') { Test-Deny $c0 $mgrC 403 $p $null }
    Test-Deny $c0 $mgrC 403 '/residents/import' @{ return_building = '1' } $MarkAll $null (New-Csv '0000000557' 'TEST00000557')
    Test-Page $c0 $mgrC '/apartments' '' $MarkAll.Replace('|apartment_test|127\.0\.0\.1;port', '').Replace('|manager\.[ab]@example', '')
    foreach ($p in '/apartments?building_id=1', '/apartments?building_id=2', '/residents?building_id=1', '/residents?building_id=2',
                   '/services?building_id=1', '/services?building_id=2', '/residents/detail/1', '/residents/detail/4') { Test-Page $c0 $mgrD $p }
    Test-Write $c0 $mgrD 'multi-tower manager edits shared resident' '/residents/edit/90' (With $resident @{ fullname = 'Fixture Shared 2'; phone = '0000000190'; id_card = 'TEST00000090' }) 'SELECT fullname FROM residents WHERE id=90' 'Fixture Shared 2'
    foreach ($w in $admin, $mgrA) {
        foreach ($p in '/residents/detail/999999', '/residents/detail/abc', '/apartments/edit/999999', '/apartments/edit/1abc', '/residents/edit/999999',
                       '/residents?building_id=999999', '/services?building_id=1%27', '/apartments/basement?building_id=999999',
                       '/residents/get_vehicles_json/999999') { Test-Deny $c0 $w 404 $p $null }
        Test-Deny $c0 $w 404 '/residents/delete_vehicle/999999' @{}
    }
    Test-Deny $c0 $admin 404 '/managers/edit/1' $null
    Test-Deny $c0 $admin 404 '/managers/delete/1' @{}
    Test-Deny $c0 $admin 404 '/managers/update/4' @{ fullname = 'X'; phone = '0000000888'; email = 'x@example.test' }
    Test-Deny $c0 $admin 404 '/managers/assign/1' @{ assign_id = '4' }
    Test-Deny $c0 $admin 403 '/residents/assign_direct' @{ resident_id = '3'; apartment_id = '3' }

    # ---------------- 7. ROUTER
    foreach ($w in $guest, $res, $admin) {
        foreach ($p in '/users/createUserSession', '/users/redirectBasedOnRole/admin', '/buildings/model/User', '/buildings/view/users/login',
                       '/apartments/updateManagementPrice/1/1', '/apartments/__construct', '/residents/handleCreateOrLinkUser/1', '/residents/redirectBack',
                       '/residents/scopedBuildingId/1/1', '/managers/requireManagerTarget/2', '/nope', '/nope/index', '/home/nope', '/buildings/nope', '/admin', '/residents/detail') {
            # "/admin" and "/residents/detail" reach no action; a guest is redirected first when the controller itself is protected.
            # A protected controller checks the role before the router checks for a missing parameter.
            if ($p -eq '/residents/detail' -and $w -ne $admin) { Test-Deny '7 router' $w $(if ($w -eq $guest) { 302 } else { 403 }) $p $null }
            else { Test-Deny '7 router' $w 404 $p $null }
        }
    }

    # ---------------- 2. ADMIN: legitimate functions still work
    $g = '2 admin'
    foreach ($p in '/buildings', '/buildings/add', '/buildings/edit/1', '/managers', '/managers/add', '/managers/assign/1', '/managers/edit/2',
                   '/apartments/add_bulk', '/apartments/edit/1', '/apartments/edit/4', '/apartments/basement?building_id=1', '/apartments/basement?building_id=2',
                   '/residents/detail/1', '/residents/detail/4', '/residents/assign/3', '/residents/add?building_id=2', '/residents/edit/3',
                   '/residents/import_view?building_id=1', '/dashboard', '/users/profile') { Test-Page $g $admin $p }
    Test-Page $g $admin '/buildings' 'Demo Tower A[\s\S]*Demo Tower B|Demo Tower B[\s\S]*Demo Tower A'
    Test-Page $g $admin '/residents?building_id=1' 'Demo Resident One'
    Test-Page $g $admin '/residents?building_id=2' 'Demo Resident Three'
    Test-Page $g $admin '/services?building_id=1' 'Demo Gym'
    Test-Page $g $admin '/services?building_id=2' 'Demo Pool'
    $month = Get-Date -Format 'yyyy-MM'
    Test-Write $g $admin 'edit apartment' '/apartments/edit/5' @{ status = 'maintenance'; room_type = 'Studio'; area = '35'; rent_price = '3300000' } 'SELECT status FROM apartments WHERE id=5' 'maintenance'
    Test-Write $g $admin 'management price' '/residents/save_management' @{ room_id = '4'; management_price = '7100' } 'SELECT management_price FROM apartments WHERE id=4' '7100'
    Test-Write $g $admin 'water reading + global price' '/residents/save_utility' @{ room_id = '1'; month = $month; water_new = ''; price_lv1 = '9500'; price_lv2 = '17500'; price_lv3 = '19500' } 'SELECT price_lv1 FROM utility_prices WHERE id=2' '9500'
    Add-Result $g 'admin' 'the price change does not reach the other building' ([string](Sql 'SELECT price_lv1 FROM utility_prices WHERE id=3') -eq '9200') ''
    Test-Write $g $admin 'room services' '/residents/save_services' @{ room_id = '1'; 'services[]' = '2' } 'SELECT service_id FROM apartment_services WHERE apartment_id=1' '2'
    # room 4 has an issued bill in the seed: its stored total is collected, whatever the 7100 price above changes
    Test-Write $g $admin 'confirm payment' '/residents/confirm_payment' @{ room_id = '4'; month = $month; total_money = '6434000' } "SELECT CONCAT(status,0x2F,total_money) FROM bills WHERE room_id=4 AND month='$month'" '1/6434000'
    Sql 'DELETE FROM bills WHERE id=4' | Out-Null
    $shown = [regex]::Match((Send-Http $admin '/residents/detail/1').Body, 'id="issueModal"[\s\S]*?name="total_money" value="(\d+)"').Groups[1].Value
    Test-Write $g $admin 'issue bill' '/residents/issue_bill' @{ room_id = '1'; month = $month; total_money = $shown } "SELECT COUNT(*) FROM bills WHERE room_id=1 AND month='$month' AND status=0" '1'
    Test-Write $g $admin 'add service' '/services/add' @{ building_id = '2'; name = 'Authz Svc'; description = 'x'; price = '1'; unit = 'x' } "SELECT COUNT(*) FROM services WHERE name='Authz Svc'" '1'
    Test-Write $g $admin 'delete service' '/services/delete/4' @{ return_building = '2' } 'SELECT COUNT(*) FROM services WHERE id=4' '0'
    Test-Write $g $admin 'add manager' '/managers/add' @{ fullname = 'Authz Mgr'; phone = '0000000700'; email = 'am@example.test' } "SELECT role FROM users WHERE phone='0000000700'" 'manager'
    Test-Write $g $admin 'assign manager' '/managers/assign/2' @{ assign_id = '90' } 'SELECT COUNT(*) FROM building_managers WHERE manager_id=90' '1'
    Test-Write $g $admin 'remove manager' '/managers/assign/2' @{ remove_id = '90' } 'SELECT COUNT(*) FROM building_managers WHERE manager_id=90' '0'
    Test-Write $g $admin 'delete manager' '/managers/delete/90' @{} 'SELECT COUNT(*) FROM users WHERE id=90' '0'
    Test-Write $g $admin 'add building' '/buildings/add' @{ name = 'Authz Tower'; address = 'x'; total_floors = '1'; total_basements = '1'; room_prefix = 'Z' } "SELECT COUNT(*) FROM buildings WHERE name='Authz Tower'" '1'
    $newId = Sql "SELECT id FROM buildings WHERE name='Authz Tower'"
    Test-Write $g $admin 'delete building' "/buildings/delete/$newId" @{} "SELECT COUNT(*) FROM buildings WHERE id=$newId" '0'

    # Legitimate manager writes inside the own tower
    $g = '3 manager A'
    Test-Write $g $mgrA 'own management price' '/residents/save_management' @{ room_id = '1'; management_price = '6100' } 'SELECT management_price FROM apartments WHERE id=1' '6100'
    Test-Write $g $mgrA 'own water reading' '/residents/save_utility' @{ room_id = '2'; month = $month; water_new = '31'; price_lv1 = '1'; price_lv2 = '1'; price_lv3 = '1' } "SELECT water_new FROM utility_readings WHERE apartment_id=2 AND month='$month'" '31'
    Add-Result $g 'manager A' 'manager cannot change the global water price' ([string](Sql 'SELECT COUNT(*) FROM utility_prices WHERE price_lv1=1') -eq '0') ''
    Test-Write $g $mgrA 'own add service' '/services/add' @{ building_id = '1'; name = 'Authz A'; description = 'x'; price = '1'; unit = 'x' } "SELECT building_id FROM services WHERE name='Authz A'" '1'
    Test-Write $g $mgrA 'own update service' '/services/update' @{ building_id = '1'; id = '1'; name = 'Authz Gym'; description = 'x'; price = '1'; unit = 'x' } 'SELECT name FROM services WHERE id=1' 'Authz Gym'
    Test-Write $g $mgrA 'own delete service' '/services/delete/1' @{ return_building = '1' } 'SELECT COUNT(*) FROM services WHERE id=1' '0'
    Test-Write $g $mgrA 'own assign resident' '/residents/assign_direct' @{ resident_id = '90'; apartment_id = '3' } 'SELECT resident_id FROM apartments WHERE id=3' '90'
    Sql 'DELETE FROM resident_building WHERE resident_id=90 AND building_id=2'
    Test-Write $g $mgrA 'own unassign resident' '/residents/unassign/90' @{ return_room = '3' } 'SELECT COUNT(*) FROM apartments WHERE resident_id=90' '0'
    $ref = @{ Referer = "$Base/residents?building_id=1" }
    Test-Write $g $mgrA 'own add vehicle' '/residents/add_vehicle' @{ resident_id = '1'; building_id = '1'; basement_id = '1'; vehicle_type = 'car'; license_plate = 'AUTHZ-A'; brand = 'x' } "SELECT COUNT(*) FROM vehicles WHERE license_plate='AUTHZ-A'" '1' $ref
    Test-Write $g $mgrA 'own delete vehicle' '/residents/delete_vehicle/1' @{} 'SELECT COUNT(*) FROM vehicles WHERE id=1' '0' $ref
    Test-Write $g $mgrA 'own add resident' '/residents/add?building_id=1' (With $resident @{ phone = '0000000777'; id_card = 'TEST00000777'; email = 'n@example.test' }) "SELECT rb.building_id FROM resident_building rb JOIN residents r ON r.id=rb.resident_id WHERE r.phone='0000000777'" '1'
    Test-Write $g $mgrA 'own import' '/residents/import' @{ return_building = '1' } "SELECT COUNT(*) FROM residents WHERE phone='0000000778'" '1' $null (New-Csv '0000000778' 'TEST00000778')

    # Profile: only the own record, role not changeable
    Test-Write '6 resident' $res 'profile edit ignores id/role from client' '/users/profile' @{ fullname = 'Demo Res Edited'; phone = '0000000006'; id = '1'; user_id = '1'; role = 'admin' } "SELECT CONCAT((SELECT role FROM users WHERE id=6),'|',(SELECT fullname FROM users WHERE id=1))" 'resident|Demo Admin'
    $hash1 = [string](Sql 'SELECT password FROM users WHERE id=1')
    $null = Send-Http $res '/users/change_password' @{ id = '1'; current_password = (Get-DemoPassword 'resident3'); new_password = "$(Get-DemoPassword 'resident3')-2"; confirm_password = "$(Get-DemoPassword 'resident3')-2" }
    Add-Result '6 resident' 'resident' 'password change cannot target another user' ([string](Sql 'SELECT password FROM users WHERE id=1') -eq $hash1) ''

    # Session is re-checked against the database on every request
    Sql 'DELETE FROM building_managers WHERE manager_id=3'
    Test-Deny '5 edge' $mgrB 403 '/residents?building_id=2' $null
    Sql "UPDATE users SET role='resident' WHERE id=3"
    Test-Deny '5 edge' $mgrB 403 '/apartments' $null
    Sql 'DELETE FROM users WHERE id=91'
    Test-Deny '5 edge' $mgrD 302 '/residents?building_id=1' $null
}
finally {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}

$Results | Export-Csv "$Repo\.runtime\logs\authz-results.csv" -NoTypeInformation -Encoding UTF8
$Results | Group-Object Group | Sort-Object Name | ForEach-Object {
    '{0,-12} PASS={1} FAIL={2}' -f $_.Name, @($_.Group | Where-Object Result -eq 'PASS').Count, @($_.Group | Where-Object Result -eq 'FAIL').Count
}
$failed = @($Results | Where-Object Result -eq 'FAIL')
if ($failed) { $failed | Format-Table Group, Who, Case, Detail -AutoSize -Wrap | Out-String -Width 200 }
"TOTAL PASS=$($Results.Count - $failed.Count) FAIL=$($failed.Count) of $($Results.Count)"
if ($failed) { exit 1 }
