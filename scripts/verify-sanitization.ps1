# Checks the sanitized behaviour on the LOCAL test site: no bank/QR data, no password shown,
# configured initial passwords work, and errors do not leak connection details.
# It creates two throwaway accounts in apartment_test and then reloads the demo seed.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Demo = (Get-Content "$Repo\.local\demo-accounts.ini" | ConvertFrom-StringData).password.Trim('"')
$def = Get-Content "$Repo\.local\app-defaults.ini" | ConvertFrom-StringData
$MgrPass = $def.manager_password.Trim('"')
$ResPass = $def.resident_password.Trim('"')
$script:fails = 0

function Send-Http([Net.CookieContainer]$Jar, [string]$Path, [hashtable]$Form) {
    $req = [Net.HttpWebRequest]::Create("$Base$Path")
    $req.AllowAutoRedirect = $false; $req.CookieContainer = $Jar; $req.Proxy = $null; $req.Timeout = 20000
    if ($Form) {
        $body = ($Form.GetEnumerator() | ForEach-Object { $_.Key + '=' + [Uri]::EscapeDataString($_.Value) }) -join '&'
        $bytes = [Text.Encoding]::UTF8.GetBytes($body)
        $req.Method = 'POST'; $req.ContentType = 'application/x-www-form-urlencoded'; $req.ContentLength = $bytes.Length
        $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length); $s.Close()
    }
    try { $res = $req.GetResponse() }
    catch [Net.WebException] { $res = $_.Exception.Response; if (-not $res) { throw } }
    $reader = New-Object IO.StreamReader($res.GetResponseStream(), [Text.Encoding]::UTF8)
    $out = [pscustomobject]@{ Status = [int]$res.StatusCode; Location = $res.Headers['Location']; Body = $reader.ReadToEnd() }
    $res.Close()
    return $out
}
function Check($Name, [bool]$Ok) {
    if (-not $Ok) { $script:fails++ }
    Write-Output ("{0}  {1}" -f $(if ($Ok) { 'PASS' } else { 'FAIL' }), $Name)
}
function Get-Token($Body) { [regex]::Match($Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value }
function Login($Email, $Password) {
    $jar = New-Object Net.CookieContainer
    $t = Get-Token (Send-Http $jar '/users/login').Body
    $r = Send-Http $jar '/users/login' @{ email = $Email; password = $Password; csrf_token = $t }
    return @{ jar = $jar; ok = ($r.Status -eq 302 -and $r.Location -eq "$Base/dashboard") }
}
function Test-NoSecret($Name, $Body) {
    Check "$Name : no QR service, no initial password" (($Body -notmatch 'vietqr|qr_src|qrImage') -and -not $Body.Contains($MgrPass) -and -not $Body.Contains($ResPass))
}

try {
    $admin = Login 'admin@example.test' $Demo
    $mgr = Login 'manager.a@example.test' $Demo
    $res = Login 'resident2@example.test' $Demo
    Check 'login admin / manager / resident' ($admin.ok -and $mgr.ok -and $res.ok)

    $r = Send-Http $res.jar '/dashboard'
    Test-NoSecret 'resident dashboard' $r.Body
    Check 'resident dashboard : shows "payment not configured"' ($r.Body -match 'qrModal' -and $r.Body -match '<p style="color: #666; margin: 15px 0;">')
    foreach ($u in @(@{ n = 'admin'; j = $admin.jar }, @{ n = 'manager'; j = $mgr.jar })) {
        $r = Send-Http $u.j '/residents/detail/1'
        Test-NoSecret "$($u.n) room detail" $r.Body
        Check "$($u.n) room detail : renders receipt without PHP error" ($r.Status -eq 200 -and $r.Body -match 'receipt-qr' -and $r.Body -notmatch 'Fatal error|Warning</b>|Notice</b>')
    }
    foreach ($p in '/managers/add', '/managers/assign/1') { Test-NoSecret $p (Send-Http $admin.jar $p).Body }
    Test-NoSecret '/residents/add' (Send-Http $mgr.jar '/residents/add?building_id=1').Body
    $r = Send-Http $mgr.jar '/public/images/avatars/default_user.png'
    Check 'placeholder avatar is served' ($r.Status -eq 200)

    # New accounts get the configured initial password
    $t = Get-Token (Send-Http $admin.jar '/users/login').Body
    $t = Get-Token (Send-Http $admin.jar '/managers/assign/1').Body
    $null = Send-Http $admin.jar '/managers/add' @{ fullname = 'Temp Manager'; phone = '0000000071'; email = 'temp.manager@example.test'; csrf_token = $t }
    Check 'new manager can log in with configured password' (Login 'temp.manager@example.test' $MgrPass).ok
    $r = Send-Http $mgr.jar '/residents/add?building_id=1' @{ fullname = 'Temp Resident'; phone = '0000000072'; id_card = 'TEST00000072'; email = 'temp.resident@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    Check 'resident created (302)' ($r.Status -eq 302)
    Check 'new resident can log in with configured password' (Login 'temp.resident@example.test' $ResPass).ok
    $salts = Invoke-TestSql "SELECT COUNT(DISTINCT salt) FROM users WHERE email LIKE 'temp.%' AND salt <> ''" 'apartment_test'
    Check 'new accounts have per-account salts' ([int]$salts -eq 2)
}
finally {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}

# Configuration error: wrong database password must not reveal user or host
$ini = "$Repo\.local\app-db.ini"
$orig = [IO.File]::ReadAllBytes($ini)
try {
    [IO.File]::WriteAllText($ini, "user=apt_test_app`r`npassword=`"wrong0password`"`r`n")
    $r = Send-Http (New-Object Net.CookieContainer) '/users/login'
    Check 'wrong DB password : generic 500, no user/host/SQLSTATE' ($r.Status -eq 500 -and $r.Body -notmatch 'apt_test_app|127\.0\.0\.1|SQLSTATE|Access denied|wrong0password')
    [IO.File]::WriteAllText($ini, "user=apt_test_app`r`n")
    $r = Send-Http (New-Object Net.CookieContainer) '/users/login'
    Check 'missing setting : generic 500, no path' ($r.Status -eq 500 -and $r.Body -match 'not configured' -and $r.Body -notmatch 'E:\\|apt_test_app')
}
finally { [IO.File]::WriteAllBytes($ini, $orig) }
Check 'configuration restored' ((Send-Http (New-Object Net.CookieContainer) '/users/login').Status -eq 200)

Write-Output "failed checks: $script:fails"
