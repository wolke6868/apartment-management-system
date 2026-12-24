# Baseline smoke test against the LOCAL test site only.
# Raw HTTP: no auto-redirect, no sub-resources (CSS/JS/images), no external hosts.
# Only the login/logout routes and read-only GET pages are requested.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Results = New-Object System.Collections.Generic.List[object]
$PhpErr = '(<b>)?(Fatal error|Parse error|Warning|Notice|Deprecated)(</b>)?:\s|Uncaught |SQLSTATE'

function Send-Http([Net.CookieContainer]$Jar, [string]$Path, [hashtable]$Form) {
    $req = [Net.HttpWebRequest]::Create("$Base$Path")
    $req.AllowAutoRedirect = $false
    $req.CookieContainer = $Jar
    $req.Proxy = $null
    $req.Timeout = 20000
    if ($Form) {
        $body = ($Form.GetEnumerator() | ForEach-Object { $_.Key + '=' + [Uri]::EscapeDataString($_.Value) }) -join '&'
        $bytes = [Text.Encoding]::UTF8.GetBytes($body)
        $req.Method = 'POST'
        $req.ContentType = 'application/x-www-form-urlencoded'
        $req.ContentLength = $bytes.Length
        $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length); $s.Close()
    }
    try { $res = $req.GetResponse() }
    catch [Net.WebException] { $res = $_.Exception.Response; if (-not $res) { throw } }
    $reader = New-Object IO.StreamReader($res.GetResponseStream(), [Text.Encoding]::UTF8)
    $out = [pscustomobject]@{ Status = [int]$res.StatusCode; Location = $res.Headers['Location']; Body = $reader.ReadToEnd() }
    $res.Close()
    return $out
}

function Add-Result($Id, $Role, $Expected, $Actual, $Status, [bool]$Ok, $Body = '') {
    $err = if ($Body -match $PhpErr) { $Matches[0].Trim() } else { '' }
    $blocked = $Ok -and $err -and $Expected -like '*denied*'
    $Results.Add([pscustomobject]@{ Id = $Id; Role = $Role; Expected = $Expected; Actual = $Actual; Http = $Status
        Result = $(if ($blocked) { 'BLOCKED' } elseif ($Ok) { 'PASS' } else { 'FAIL' }); PhpError = $err })
}

function Test-Login($Id, $Role, $Email) {
    $jar = New-Object Net.CookieContainer
    $page = Send-Http $jar '/users/login'
    $token = [regex]::Match($page.Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value
    $r = Send-Http $jar '/users/login' @{ email = $Email; password = (Get-DemoPasswordFor $Email); csrf_token = $token }
    Add-Result $Id $Role '302 to /dashboard' "Location=$($r.Location)" $r.Status ($r.Status -eq 302 -and $r.Location -eq "$Base/dashboard") $r.Body
    return $jar
}

function Test-Logout($Id, $Role, $Jar) {
    $token = [regex]::Match((Send-Http $Jar '/users/profile').Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value
    $r = Send-Http $Jar '/users/logout' @{ csrf_token = $token }
    $after = Send-Http $Jar '/dashboard'
    $ok = $r.Status -eq 302 -and $r.Location -eq "$Base/users/login" -and $after.Status -eq 302 -and $after.Location -eq "$Base/users/login"
    Add-Result $Id $Role 'logout; dashboard no longer accessible' "logout $($r.Status), dashboard after $($after.Status)" $r.Status $ok
}

function Get-Rooms($Body) { @([regex]::Matches($Body, 'Demo Tower [AB]-\d{3}') | ForEach-Object Value | Sort-Object -Unique) }

Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
$tables = Get-DataTables
$before = (Invoke-TestSql "CHECKSUM TABLE $tables" 'apartment_test') -join ';'

# --- login page
$anon = New-Object Net.CookieContainer
$r = Send-Http $anon '/users/login'
$ok = $r.Status -eq 200 -and $r.Body -match [regex]::Escape("action=`"$Base/users/login`"") -and $r.Body -match 'name="password"' -and $r.Body -match 'name="csrf_token"'
Add-Result 'T01' 'anonymous' 'login form with CSRF field' "form present=$ok" $r.Status $ok $r.Body
$r = Send-Http $anon '/dashboard'
Add-Result 'T02' 'anonymous' 'dashboard redirects to login' "Location=$($r.Location)" $r.Status ($r.Status -eq 302 -and $r.Location -eq "$Base/users/login")

# --- admin
$jar = Test-Login 'T10' 'admin' 'admin@example.test'
$r = Send-Http $jar '/dashboard'
$ok = $r.Status -eq 200 -and $r.Body -match 'Demo Admin' -and $r.Body -match "href=`"$Base/managers`""
Add-Result 'T11' 'admin' 'admin dashboard with admin menu' "name+admin menu=$ok" $r.Status $ok $r.Body
$r = Send-Http $jar '/buildings'
$ok = $r.Status -eq 200 -and $r.Body -match 'Demo Tower A' -and $r.Body -match 'Demo Tower B'
Add-Result 'T12' 'admin' 'building list shows both towers' "both=$ok" $r.Status $ok $r.Body
$r = Send-Http $jar '/apartments'
$ok = $r.Status -eq 200 -and $r.Body -match 'building_id=1"' -and $r.Body -match 'building_id=2"'
Add-Result 'T13' 'admin' 'apartment page offers both towers' "both links=$ok" $r.Status $ok $r.Body
$all = @(); foreach ($bid in 1, 2) { $r = Send-Http $jar "/apartments?building_id=$bid"; $all += Get-Rooms $r.Body }
Add-Result 'T14' 'admin' 'per-tower lists show 6 rooms in total' "rooms=$($all.Count)" $r.Status ($r.Status -eq 200 -and $all.Count -eq 6) $r.Body
$r = Send-Http $jar '/apartments/dashboard/1'
$crash = $r.Body -match 'Fatal error' -or $r.Status -eq 500
Add-Result 'T15' 'admin' 'room dashboard page renders' $(if ($crash) { 'PHP fatal: getResidentsByRoom() undefined' } else { 'rendered' }) $r.Status (-not $crash -and $r.Status -eq 200) $r.Body
Test-Logout 'T19' 'admin' $jar

# --- managers
foreach ($m in @(@{ n = '2'; mail = 'manager.a@example.test'; own = 'A'; other = 'B'; ownId = 1; otherId = 2; otherRoom = 4; name = 'Demo Manager A' },
                 @{ n = '3'; mail = 'manager.b@example.test'; own = 'B'; other = 'A'; ownId = 2; otherId = 1; otherRoom = 1; name = 'Demo Manager B' })) {
    $p = "T$($m.n)"; $role = "manager $($m.own)"
    $jar = Test-Login "${p}0" $role $m.mail
    $r = Send-Http $jar '/dashboard'
    $ok = $r.Status -eq 200 -and $r.Body -match "Demo Tower $($m.own)" -and $r.Body -notmatch "Demo Tower $($m.other)"
    Add-Result "${p}1" $role "only Tower $($m.own) on dashboard" "scoped=$ok" $r.Status $ok $r.Body
    $r = Send-Http $jar '/apartments'
    $rooms = Get-Rooms $r.Body
    $ok = $r.Status -eq 200 -and $rooms.Count -eq 3 -and -not ($rooms -match "Tower $($m.other)-")
    Add-Result "${p}2" $role "3 own rooms only" ($rooms -join ', ') $r.Status $ok $r.Body
    $r = Send-Http $jar "/apartments?building_id=$($m.otherId)"
    $leak = @(Get-Rooms $r.Body) -match "Tower $($m.other)-"
    Add-Result "${p}3" $role "apartment filter for other tower is rejected" "other-tower rooms shown=$(@($leak).Count)" $r.Status ($r.Status -eq 200 -and -not $leak) $r.Body
    # Cross-building reads. Expected: denied (redirect/403) or no data of the other tower.
    foreach ($c in @(@{ i = 4; path = "/apartments/edit/$($m.otherRoom)"; what = 'room edit form' },
                     @{ i = 5; path = "/apartments/dashboard/$($m.otherRoom)"; what = 'room dashboard' },
                     @{ i = 6; path = "/residents?building_id=$($m.otherId)"; what = 'resident list' },
                     @{ i = 7; path = "/services?building_id=$($m.otherId)"; what = 'service list' })) {
        $r = Send-Http $jar $c.path
        $marker = if ($c.i -eq 6) { "Demo Resident $(if ($m.other -eq 'A') {'One'} else {'Three'})" }
                  elseif ($c.i -eq 7) { if ($m.other -eq 'A') { 'Demo Gym' } else { 'Demo Pool' } }
                  else { "Demo Tower $($m.other)-101" }
        $leaked = $r.Status -eq 200 -and $r.Body -match $marker
        Add-Result "${p}$($c.i)" $role "other tower $($c.what) denied" $(if ($leaked) { "DATA EXPOSED ($marker)" } else { 'not exposed' }) $r.Status (-not $leaked) $r.Body
    }
    $r = Send-Http $jar '/buildings'
    $leaked = $r.Body -match "Demo Tower $($m.other)"
    Add-Result "${p}8" $role 'admin-only /buildings returns no data' $(if ($leaked) { 'redirect header BUT full list in body' } else { 'no data' }) $r.Status (-not $leaked) $r.Body
    Test-Logout "${p}9" $role $jar
}

# --- resident (resident2 owns one unpaid issued bill: last month, room 102 = 3,000,000 rent + 108,800 water
#     + 1,000,000 car + 100,000 service + 210,000 management = 4,418,800. This month's 3,350,000 row of the
#     same room is a legacy bill without a recorded owner and must not be shown to anybody as a resident.)
$jar = Test-Login 'T40' 'resident' 'resident2@example.test'
$r = Send-Http $jar '/dashboard'
$ok = $r.Status -eq 200 -and $r.Body -match 'class="bill-card"' -and $r.Body -match 'Demo Resident Two|default_user'
Add-Result 'T41' 'resident' 'resident dashboard renders for the session' "bill card=$ok" $r.Status $ok $r.Body
$shown = [regex]::Match($r.Body, 'id="outstandingTotal">([\d,\.]+)').Groups[1].Value
$ok = $shown -eq '4,418,800' -and $r.Body -notmatch '3,350,000'
Add-Result 'T42' 'resident' 'unpaid total equals own DB bill (4,418,800), ownerless bill hidden' "shown=$shown" $r.Status $ok
$r = Send-Http $jar '/apartments'
$leaked = $r.Body -match 'Demo Tower|Demo Resident|building_id='
Add-Result 'T43' 'resident' '/apartments denied' $(if ($leaked) { 'protected data in body' } else { "HTTP $($r.Status), no data" }) $r.Status ($r.Status -eq 403 -and -not $leaked) $r.Body
$r = Send-Http $jar '/managers'
$leaked = $r.Body -match 'manager\.a@example\.test'
Add-Result 'T44' 'resident' 'admin-only /managers returns no data' $(if ($leaked) { 'manager emails in body' } else { 'no data' }) $r.Status (-not $leaked) $r.Body
Test-Logout 'T49' 'resident' $jar

# --- anonymous access to admin pages
foreach ($c in @(@{ id = 'T50'; path = '/buildings'; marker = 'Demo Tower A' }, @{ id = 'T51'; path = '/managers'; marker = 'manager\.a@example\.test' })) {
    $r = Send-Http (New-Object Net.CookieContainer) $c.path
    $leaked = $r.Body -match $c.marker
    Add-Result $c.id 'anonymous' "$($c.path) returns no data" $(if ($leaked) { 'DATA EXPOSED in redirect body' } else { 'no data' }) $r.Status (-not $leaked) $r.Body
}

# --- bad credentials
foreach ($c in @(@{ id = 'T60'; mail = 'admin@example.test'; what = 'wrong password' }, @{ id = 'T61'; mail = 'nobody@example.test'; what = 'unknown email' })) {
    $jar = New-Object Net.CookieContainer
    $token = [regex]::Match((Send-Http $jar '/users/login').Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value
    $r = Send-Http $jar '/users/login' @{ email = $c.mail; password = 'definitely-wrong'; csrf_token = $token }
    $after = Send-Http $jar '/dashboard'
    $ok = $r.Status -eq 200 -and $r.Body -match 'fa-exclamation-circle' -and $after.Status -eq 302
    Add-Result $c.id 'anonymous' "$($c.what): error shown, no session" "error shown=$($r.Body -match 'fa-exclamation-circle'), dashboard=$($after.Status)" $r.Status $ok $r.Body
}

$afterSum = (Invoke-TestSql "CHECKSUM TABLE $tables" 'apartment_test') -join ';'
Add-Result 'T70' 'all' 'test run changes no database rows' "checksums equal=$($before -eq $afterSum)" '-' ($before -eq $afterSum)

$Results | Export-Csv "$Repo\.runtime\logs\smoke-results.csv" -NoTypeInformation -Encoding UTF8
$Results | Format-Table Id, Role, Http, Result, Expected, Actual, PhpError -AutoSize -Wrap | Out-String -Width 210
"PASS=$(@($Results | Where-Object Result -eq 'PASS').Count) FAIL=$(@($Results | Where-Object Result -eq 'FAIL').Count) BLOCKED=$(@($Results | Where-Object Result -eq 'BLOCKED').Count) of $($Results.Count)"
