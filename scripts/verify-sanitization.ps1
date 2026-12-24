# Checks the sanitized behaviour on the LOCAL test site: no bank/QR data, no password or hash shown,
# new accounts get their own temporary password, and errors do not leak connection details.
# It creates two throwaway accounts in apartment_test and then reloads the demo seed.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$DemoPasswords = 'admin', 'manager_a', 'manager_b', 'resident1', 'resident2', 'resident3' | ForEach-Object { Get-DemoPassword $_ }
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
    return @{ jar = $jar; ok = ($r.Status -eq 302 -and $r.Location -eq "$Base/dashboard"); to = [string]$r.Location }
}
function Test-NoSecret($Name, $Body) {
    $shown = @($DemoPasswords | Where-Object { $Body.Contains($_) }).Count
    Check "$Name : no QR service, no password or hash" (($Body -notmatch 'vietqr|qr_src|qrImage|\$argon2|\$2y\$|temp-password') -and $shown -eq 0)
}

try {
    Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
    $admin = Login 'admin@example.test' (Get-DemoPassword 'admin')
    $mgr = Login 'manager.a@example.test' (Get-DemoPassword 'manager_a')
    $res = Login 'resident2@example.test' (Get-DemoPassword 'resident2')
    Check 'login admin / manager / resident' ($admin.ok -and $mgr.ok -and $res.ok)

    $r = Send-Http $res.jar '/dashboard'
    Test-NoSecret 'resident dashboard' $r.Body
    Check 'resident dashboard : states there is no online payment, offers none' ($r.Body -match '<p class="note">' -and $r.Body -notmatch 'qrModal|btn-pay|vietqr')
    foreach ($u in @(@{ n = 'admin'; j = $admin.jar }, @{ n = 'manager'; j = $mgr.jar })) {
        $r = Send-Http $u.j '/residents/detail/1'
        Test-NoSecret "$($u.n) room detail" $r.Body
        Check "$($u.n) room detail : renders receipt without PHP error" ($r.Status -eq 200 -and $r.Body -match 'receipt-qr' -and $r.Body -notmatch 'Fatal error|Warning</b>|Notice</b>')
    }
    foreach ($p in '/managers/add', '/managers/assign/1') { Test-NoSecret $p (Send-Http $admin.jar $p).Body }
    Test-NoSecret '/residents/add' (Send-Http $mgr.jar '/residents/add?building_id=1').Body
    $r = Send-Http $mgr.jar '/public/images/avatars/default_user.png'
    Check 'placeholder avatar is served' ($r.Status -eq 200)

    # Every new account gets its own temporary password, shown once, to be changed at first login
    function Get-Temp($Body) { [regex]::Match($Body, '<code class="temp-password">([^<]+)</code>').Groups[1].Value }
    $t = Get-Token (Send-Http $admin.jar '/managers/assign/1').Body
    $m = Get-Temp (Send-Http $admin.jar '/managers/add' @{ fullname = 'Temp Manager'; phone = '0000000071'; email = 'temp.manager@example.test'; csrf_token = $t }).Body
    Check 'new manager: temporary password leads to forced change' ($m.Length -eq 20 -and (Login 'temp.manager@example.test' $m).to -eq "$Base/users/change_password")
    $p = Get-Temp (Send-Http $admin.jar '/residents/add?building_id=1' @{ fullname = 'Temp Resident'; phone = '0000000072'; id_card = 'TEST00000072'; email = 'temp.resident@example.test'; dob = '1990-01-01'; gender = 'Nam'; csrf_token = $t }).Body
    Check 'new resident: temporary password leads to forced change' ($p.Length -eq 20 -and (Login 'temp.resident@example.test' $p).to -eq "$Base/users/change_password")
    Check 'the two temporary passwords differ' ($m -ne $p)
    $kinds = Invoke-TestSql "SELECT COUNT(DISTINCT password) FROM users WHERE email LIKE 'temp.%' AND salt = '' AND password LIKE '`$argon2id`$%'" 'apartment_test'
    Check 'new accounts store distinct argon2id hashes' ([int]$kinds -eq 2)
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
    Check 'missing setting : generic 500, no path' ($r.Status -eq 500 -and $r.Body -match 'not configured' -and $r.Body -notmatch ($Repo.Substring(0, 2) + '\\|apt_test_app'))
}
finally { [IO.File]::WriteAllBytes($ini, $orig) }
Check 'configuration restored' ((Send-Http (New-Object Net.CookieContainer) '/users/login').Status -eq 200)

Write-Output "failed checks: $script:fails"
