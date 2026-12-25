# Authentication and session security tests against the LOCAL test site and the TEST database only.
# It reloads the fake demo data before and after the run (all rows in apartment_test are replaced),
# and creates and drops one scratch database (apartment_authtest_scratch) to test the migration.
# No password, hash or session id is printed.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Results = New-Object System.Collections.Generic.List[object]
$SessionDir = "$Repo\.runtime\sessions"
[Net.ServicePointManager]::DefaultConnectionLimit = 50
[Net.ServicePointManager]::Expect100Continue = $false

function Add-Result([string]$Group, [string]$Case, [bool]$Ok, [string]$Detail = '') {
    $Results.Add([pscustomobject]@{ Group = $Group; Case = $Case; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = $(if ($Ok) { '' } else { $Detail }) })
}
function Sql([string]$q) { Invoke-TestSql $q 'apartment_test' }
function Val([string]$q) { [string](Sql $q) }
function Clear-Throttle { Sql 'DELETE FROM login_throttle' }

function New-Request($Who, [string]$Path, $Form, [hashtable]$Headers, $File) {
    $req = [Net.HttpWebRequest]::Create("$Base$Path")
    $req.AllowAutoRedirect = $false
    $req.CookieContainer = $Who.Jar
    $req.Proxy = $null
    $req.Timeout = 30000
    if ($Headers) { foreach ($k in $Headers.Keys) { if ($k -eq 'Accept') { $req.Accept = $Headers[$k] } else { $req.Headers.Add($k, $Headers[$k]) } } }
    if ($null -ne $Form) {
        $fields = @{ csrf_token = $Who.Token }
        foreach ($k in $Form.Keys) { $fields[$k] = $Form[$k] }
        if ($fields.csrf_token -eq '<none>') { $fields.Remove('csrf_token') }
        $req.Method = 'POST'
        if ($File) {
            $b = 'authtest' + [Guid]::NewGuid().ToString('N')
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
    return $req
}

function Send-Http($Who, [string]$Path, $Form, [hashtable]$Headers, $File) {
    $req = New-Request $Who $Path $Form $Headers $File
    try { $res = $req.GetResponse() }
    catch [Net.WebException] { $res = $_.Exception.Response; if (-not $res) { throw } }
    $reader = New-Object IO.StreamReader($res.GetResponseStream(), [Text.Encoding]::UTF8)
    $out = [pscustomobject]@{ Status = [int]$res.StatusCode; Location = [string]$res.Headers['Location']
        Cookie = [string]$res.Headers['Set-Cookie']; Cache = [string]$res.Headers['Cache-Control']; Body = $reader.ReadToEnd() }
    $res.Close()
    return $out
}

function Get-Token([string]$Body) { [regex]::Match($Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value }
function New-Guest {
    $who = [pscustomobject]@{ Jar = New-Object Net.CookieContainer; Token = '' }
    $who.Token = Get-Token (Send-Http $who '/users/login').Body
    return $who
}
function Get-SessionId($Who) { [string]$Who.Jar.GetCookies([Uri]"$Base/")['PHPSESSID'].Value }
function New-Visitor([string]$SessionId) {
    $who = [pscustomobject]@{ Jar = New-Object Net.CookieContainer; Token = '' }
    $who.Jar.Add((New-Object Net.Cookie('PHPSESSID', $SessionId, '/Apartment', '127.0.0.1')))
    return $who
}
# Returns the session (with the token issued after login) and the login response.
function Login([string]$Email, [string]$Password) {
    $who = New-Guest
    $r = Send-Http $who '/users/login' @{ email = $Email; password = $Password }
    $ok = $r.Status -eq 302
    if ($ok) {
        $page = Send-Http $who '/users/change_password'
        if ($page.Status -ne 200) { $page = Send-Http $who '/users/profile' }
        $who.Token = Get-Token $page.Body
    }
    return [pscustomobject]@{ Ok = $ok; Who = $who; Response = $r; To = $r.Location.Replace($Base, '') }
}
function Test-LoggedIn($Who) { (Send-Http $Who '/users/profile').Status -eq 200 }
function Get-LoginError([string]$Body) { [regex]::Match($Body, 'fa-exclamation-circle"></i>\s*([^<]*?)\s*</div>').Groups[1].Value }
# Temporary passwords shown on the one-time page, keyed by login e-mail.
function Get-Issued([string]$Body) {
    $map = @{}
    foreach ($m in [regex]::Matches($Body, '<td>([^<]*@[^<]*)</td>\s*<td><code class="temp-password">([^<]+)</code>')) { $map[$m.Groups[1].Value] = $m.Groups[2].Value }
    return $map
}
function Get-Account([string]$Email) {
    Val "SELECT CONCAT(IF(password LIKE '`$argon2id`$%','argon',IF(password='!unset','unset','other')),'|',must_change_password,'|',reset_required,'|',IF(temp_password_expires_at IS NULL,'-',TIMESTAMPDIFF(HOUR,NOW(),temp_password_expires_at) BETWEEN 70 AND 72),'|',auth_version) FROM users WHERE email='$Email'"
}
function Set-SessionTime($Who, [string]$Key, [int]$SecondsAgo) {
    $file = Join-Path $SessionDir ('sess_' + (Get-SessionId $Who))
    $then = [DateTimeOffset]::UtcNow.ToUnixTimeSeconds() - $SecondsAgo
    $data = [IO.File]::ReadAllText($file)
    if ($data -notmatch "$Key\|i:\d+;") { throw "session file has no $Key" }
    [IO.File]::WriteAllText($file, ($data -replace "$Key\|i:\d+;", "$Key|i:$then;"))
}

$NewPass = 'violet harbour keeps quiet time'
$NewPass2 = 'seven amber lanterns over water'
$scratch = 'apartment_authtest_scratch'
$madeScratch = $false

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null

    # ------------------------------------------------------------ password helper (unit, CLI)
    $unit = & php "$PSScriptRoot\test-password-helper.php"
    if ($LASTEXITCODE -ne 0) { throw 'password helper checks did not run' }
    foreach ($line in $unit) { $c = $line -split "`t"; Add-Result $c[1] $c[2] ($c[0] -eq 'PASS') 'see test-password-helper.php' }

    # ------------------------------------------------------------ migration of the baseline schema
    $g = 'migration'
    if (Invoke-TestSql "SHOW DATABASES LIKE '$scratch'") { throw "$scratch already exists; nothing was changed" }
    Invoke-TestSql "CREATE DATABASE $scratch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
    $madeScratch = $true
    $baseline = "$Repo\.runtime\tmp\baseline-schema.sql"
    $text = (& git -C $Repo show '3b964d66d35715d5093fbbb17878860e90b45666:database/schema.sql') -join "`n"
    if ($LASTEXITCODE -ne 0) { throw 'cannot read the baseline schema from the Git history (a full clone is needed)' }
    [IO.File]::WriteAllText($baseline, $text)
    Invoke-TestSqlFile $baseline $scratch | Out-Null
    Invoke-TestSql @"
INSERT INTO users (id,fullname,email,phone,password,salt,role) VALUES
 (1,'a','a@x.test','1',MD5('x'),'s','admin'), (2,'m','m@x.test','2',MD5('x'),'s','manager'), (3,'r','r@x.test','3',MD5('x'),'s','resident'),
 (4,'t','t@x.test','4',LEFT(CONCAT('`$2y`$10`$',REPEAT('a',53)),32),'s','admin'), (5,'b','b@x.test','5','plain','', 'admin')
"@ $scratch
    $before = Invoke-TestSql "SELECT GROUP_CONCAT(id,password,salt,role ORDER BY id) FROM users" $scratch
    $migrations = Get-ChildItem "$Repo\database\migrations\*.sql" | Sort-Object Name
    foreach ($m in $migrations) { Invoke-TestSqlFile $m.FullName $scratch | Out-Null }
    $flags = Invoke-TestSql "SELECT GROUP_CONCAT(id,':',reset_required ORDER BY id) FROM users" $scratch
    Add-Result $g 'no legacy or broken credential stays usable, admin included' ($flags -eq '1:1,2:1,3:1,4:1,5:1') $flags
    Add-Result $g 'hashes, salts and roles unchanged' ((Invoke-TestSql "SELECT GROUP_CONCAT(id,password,salt,role ORDER BY id) FROM users" $scratch) -eq $before)
    function Get-Shape($db) { Invoke-TestSql "SELECT table_name,column_name,ordinal_position,column_type,is_nullable,IFNULL(column_default,'-'),extra,column_key FROM information_schema.columns WHERE table_schema='$db' ORDER BY table_name,ordinal_position" }
    $diff = @(Compare-Object (Get-Shape $scratch) (Get-Shape 'apartment_test'))
    Add-Result $g 'migrated baseline has the same columns as the current schema' ($diff.Count -eq 0) "$($diff.Count) differences"
    function Get-Keys($db) { Invoke-TestSql "SELECT table_name,index_name,seq_in_index,column_name,non_unique FROM information_schema.statistics WHERE table_schema='$db' ORDER BY 1,2,3" }
    Add-Result $g 'and the same indexes' (@(Compare-Object (Get-Keys $scratch) (Get-Keys 'apartment_test')).Count -eq 0)
    # 003 must stop before changing anything when addresses collide
    foreach ($c in @(@{ n = 'same address'; a = 'd@x.test'; b = 'd@x.test' }, @{ n = 'letter case'; a = 'd@x.test'; b = 'D@X.test' },
                     @{ n = 'accent equivalence'; a = 'd@x.test'; b = "$([char]0x00E1)@x.test" }, @{ n = 'trailing blank'; a = 'd@x.test'; b = 'e@x.test ' })) {
        Invoke-TestSql "DROP DATABASE $scratch; CREATE DATABASE $scratch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
        Invoke-TestSqlFile $baseline $scratch | Out-Null
        $probe = "$Repo\.runtime\tmp\probe.sql"
        [IO.File]::WriteAllText($probe, "SET NAMES utf8mb4; INSERT INTO users (id,fullname,email,phone,password,salt) VALUES (1,'a','$($c.a)','1','x',''),(2,'b','$($c.b)','2','x','');")
        Invoke-TestSqlFile $probe $scratch | Out-Null
        Remove-Item -LiteralPath $probe
        Invoke-TestSqlFile "$Repo\database\migrations\001_authentication.sql" $scratch | Out-Null
        $before = Invoke-TestSql "SELECT GROUP_CONCAT(id,HEX(email) ORDER BY id) FROM users" $scratch
        $stopped = $false
        try { Invoke-TestSqlFile "$Repo\database\migrations\003_unique_user_email.sql" $scratch 2>$null | Out-Null } catch { $stopped = $true }
        $untouched = (Invoke-TestSql "SELECT GROUP_CONCAT(id,HEX(email) ORDER BY id) FROM users" $scratch) -eq $before -and
            (Invoke-TestSql "SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema='$scratch' AND table_name='users' AND column_name='email'") -eq '0'
        Add-Result $g "unique migration stops on conflict without changing data: $($c.n)" ($stopped -and $untouched)
    }

    # ------------------------------------------------------------ CSRF and uniform failures
    $g = 'csrf'
    $adminPass = Get-DemoPassword 'admin'
    $w = New-Guest; $good = $w.Token
    $w.Token = '<none>'
    $r = Send-Http $w '/users/login' @{ email = 'admin@example.test'; password = $adminPass }
    Add-Result $g 'login without token rejected' ($r.Status -eq 403 -and -not (Test-LoggedIn $w)) "status $($r.Status)"
    $w.Token = 'f' * 64
    $r = Send-Http $w '/users/login' @{ email = 'admin@example.test'; password = $adminPass }
    Add-Result $g 'login with wrong token rejected' ($r.Status -eq 403 -and -not (Test-LoggedIn $w)) "status $($r.Status)"
    $w.Token = $good
    $r = Send-Http $w '/users/login' @{ email = 'admin@example.test'; password = $adminPass }
    Add-Result $g 'login with valid token works' ($r.Status -eq 302) "status $($r.Status)"
    $s = Login 'admin@example.test' $adminPass
    $r = Send-Http $s.Who '/users/logout'
    Add-Result $g 'GET logout refused (405), still logged in' ($r.Status -eq 405 -and (Test-LoggedIn $s.Who)) "status $($r.Status)"
    $good = $s.Who.Token
    foreach ($bad in '<none>', ('e' * 64)) {
        $s.Who.Token = $bad
        $r = Send-Http $s.Who '/users/logout' @{}
        Add-Result $g "POST logout with $(if ($bad -eq '<none>') { 'no' } else { 'wrong' }) token rejected" ($r.Status -eq 403 -and (Test-LoggedIn $s.Who)) "status $($r.Status)"
        $hash = Val 'SELECT password FROM users WHERE id=1'
        $r = Send-Http $s.Who '/users/change_password' @{ current_password = $adminPass; new_password = $NewPass; confirm_password = $NewPass }
        Add-Result $g "password change with $(if ($bad -eq '<none>') { 'no' } else { 'wrong' }) token rejected" ($r.Status -eq 403 -and (Val 'SELECT password FROM users WHERE id=1') -eq $hash) "status $($r.Status)"
    }
    foreach ($p in '/users/profile', '/dashboard', '/buildings') {
        $body = (Send-Http $s.Who $p).Body
        Add-Result $g "$p offers logout only as a POST form" ($body -notmatch 'href="[^"]*users/logout') 'GET link found'
    }
    $s.Who.Token = $good
    $sid = Get-SessionId $s.Who
    $r = Send-Http $s.Who '/users/logout' @{}
    Add-Result $g 'POST logout with valid token works' ($r.Status -eq 302 -and -not (Test-LoggedIn $s.Who)) "status $($r.Status)"
    $g = 'session'
    Add-Result $g 'logout removes the cookie' ($r.Cookie -match 'PHPSESSID=deleted|PHPSESSID=;') 'no expiring Set-Cookie'
    Add-Result $g 'the old session id is useless after logout' (-not (Test-LoggedIn (New-Visitor $sid)))

    # ------------------------------------------------------------ session
    $w = New-Guest
    $pre = Get-SessionId $w
    $r = Send-Http $w '/users/login' @{ email = 'manager.a@example.test'; password = (Get-DemoPassword 'manager_a') }
    Add-Result $g 'session id changes at login' ($r.Status -eq 302 -and (Get-SessionId $w) -ne $pre)
    Add-Result $g 'the pre-login id does not become authenticated (fixation)' (-not (Test-LoggedIn (New-Visitor $pre)))
    $planted = 'plantedsessionid0000000000'
    $r = Send-Http (New-Visitor $planted) '/users/login'
    Add-Result $g 'an id invented by the client is not adopted (strict mode)' ($r.Cookie -match 'PHPSESSID=' -and $r.Cookie -notmatch $planted)
    Add-Result $g 'cookie: HttpOnly, SameSite=Lax, path /Apartment, not Secure on HTTP' ($r.Cookie -match '(?i)HttpOnly' -and $r.Cookie -match '(?i)SameSite=Lax' -and $r.Cookie -match '(?i)path=/Apartment' -and $r.Cookie -notmatch '(?i);\s*secure')
    Add-Result $g 'guest is sent to the login page' ((Send-Http (New-Guest) '/dashboard').Location -eq "$Base/users/login")

    $s = Login 'manager.a@example.test' (Get-DemoPassword 'manager_a')
    Set-SessionTime $s.Who 'last_seen' 1700
    Add-Result $g 'still valid after 28 idle minutes' (Test-LoggedIn $s.Who)
    Set-SessionTime $s.Who 'last_seen' 1801
    Add-Result $g 'expired after 30 idle minutes' (-not (Test-LoggedIn $s.Who))
    $s = Login 'manager.a@example.test' (Get-DemoPassword 'manager_a')
    Set-SessionTime $s.Who 'login_at' 43201
    Add-Result $g 'expired 12 hours after login even when active' (-not (Test-LoggedIn $s.Who))
    $s = Login 'manager.a@example.test' (Get-DemoPassword 'manager_a')
    Sql 'UPDATE users SET auth_version=auth_version+1 WHERE id=2'
    Add-Result $g 'raising auth_version ends the session' (-not (Test-LoggedIn $s.Who))
    $s = Login 'manager.a@example.test' (Get-DemoPassword 'manager_a')
    Sql 'UPDATE users SET reset_required=1 WHERE id=2'
    Add-Result $g 'account put into reset: session rejected' (-not (Test-LoggedIn $s.Who))
    Sql 'UPDATE users SET reset_required=0 WHERE id=2'

    $s = Login 'manager.a@example.test' (Get-DemoPassword 'manager_a')
    Set-SessionTime $s.Who 'last_seen' 1801
    $r = Send-Http $s.Who '/users/logout' @{}
    Add-Result $g 'logout after expiry goes to the login page, not an error' ($r.Status -eq 302 -and $r.Location -eq "$Base/users/login") "status $($r.Status)"

    # ------------------------------------------------------------ legacy and broken credentials
    $g = 'legacy'
    Clear-Throttle
    $old = 'old admin phrase'
    Sql "UPDATE users SET password=MD5(CONCAT('$old','s1')), salt='s1' WHERE id=1"
    Add-Result $g 'legacy md5: wrong password rejected, hash untouched' (-not (Login 'admin@example.test' 'wrong').Ok -and (Val 'SELECT salt FROM users WHERE id=1') -eq 's1')
    $s = Login 'admin@example.test' $old
    Add-Result $g 'operator-verified legacy credential (no reset flag) logs in once and must change it' ($s.Ok -and $s.To -eq '/users/change_password') $s.To
    Add-Result $g 'hash upgraded to argon2id, legacy salt removed' ((Val "SELECT CONCAT(password LIKE '`$argon2id`$%','|',salt,'|',must_change_password) FROM users WHERE id=1") -eq '1||1')
    Sql "UPDATE users SET password=MD5(CONCAT('$old','s2')), salt='s2', reset_required=1 WHERE id=2"
    Add-Result $g 'migrated legacy manager (reset required) cannot log in' (-not (Login 'manager.a@example.test' $old).Ok)
    $stored = Val 'SELECT password FROM users WHERE id=3'
    Sql 'UPDATE users SET password=LEFT(password,32) WHERE id=3'
    $cut = Val 'SELECT password FROM users WHERE id=3'
    Add-Result $g 'truncated hash: the right password does not get in' (-not (Login 'manager.b@example.test' (Get-DemoPassword 'manager_b')).Ok)
    Add-Result $g 'truncated hash: the stored text does not get in' (-not (Login 'manager.b@example.test' $cut).Ok)
    Sql "UPDATE users SET password='plain-garbage', salt='x' WHERE id=3"
    Add-Result $g 'malformed value: no fallback comparison' (-not (Login 'manager.b@example.test' 'plain-garbage').Ok)
    $rehash = (& php -r "echo password_hash('rehash me please now', PASSWORD_BCRYPT, ['cost'=>4]);")
    Sql "UPDATE users SET password='$rehash', salt='' WHERE id=4"
    Add-Result $g 'older modern hash is rehashed at login' ((Login 'resident1@example.test' 'rehash me please now').Ok -and (Val "SELECT password LIKE '`$argon2id`$%' FROM users WHERE id=4") -eq '1')

    & "$PSScriptRoot\seed-db.ps1" | Out-Null

    # ------------------------------------------------------------ account creation
    $g = 'account'
    $admin = (Login 'admin@example.test' $adminPass).Who
    $r = Send-Http $admin '/managers/add' @{ fullname = 'T Manager'; phone = '0000000801'; email = 'tm@example.test' }
    $t1 = (Get-Issued $r.Body)['tm@example.test']
    Add-Result $g 'new manager: temporary password shown once' ($r.Status -eq 200 -and $t1.Length -eq 20) "status $($r.Status)"
    Add-Result $g 'the one-time page is not cacheable' ($r.Cache -match 'no-store') $r.Cache
    Add-Result $g 'new manager: argon2id, must change, expires in 72 h' ((Get-Account 'tm@example.test') -eq 'argon|1|0|1|1') (Get-Account 'tm@example.test')
    Add-Result $g 'password is not shown in the account lists' ((Send-Http $admin '/managers').Body -notmatch [regex]::Escape($t1) -and (Send-Http $admin '/managers/assign/1').Body -notmatch [regex]::Escape($t1))
    $r = Send-Http $admin '/residents/add?building_id=1' @{ fullname = 'T Resident'; phone = '0000000802'; id_card = 'TEST00000802'; email = 'tr@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    $t2 = (Get-Issued $r.Body)['tr@example.test']
    Add-Result $g 'resident created by admin gets a temporary password' ($t2.Length -eq 20 -and (Get-Account 'tr@example.test') -eq 'argon|1|0|1|1')
    $csv = @{ Field = 'file_excel'; Content = "name,phone,idcard,email,dob,gender`r`nT Imp One,0000000803,000000000803,i1@example.test,1990-01-01,Nam`r`nT Imp Two,0000000804,000000000804,i2@example.test,1990-01-01,Nam`r`n" }
    $r = Send-Http $admin '/residents/import' @{ return_building = '1' } $null $csv
    $issued = Get-Issued $r.Body
    Add-Result $g 'CSV import: one password per account, all different' ($issued.Count -eq 2 -and $issued['i1@example.test'] -ne $issued['i2@example.test'] -and @($t1, $t2) -notcontains $issued['i1@example.test']) "count $($issued.Count)"
    $csv = @{ Field = 'file_csv'; Content = "name,phone,email`r`nT Mgr Imp,0000000805,mi@example.test`r`n" }
    $r = Send-Http $admin '/managers/import/1' @{} $null $csv
    Add-Result $g 'manager CSV import issues a temporary password' ((Get-Issued $r.Body)['mi@example.test'].Length -eq 20)
    $mgr = (Login 'manager.a@example.test' (Get-DemoPassword 'manager_a')).Who
    $r = Send-Http $mgr '/residents/add?building_id=1' @{ fullname = 'T By Manager'; phone = '0000000806'; id_card = 'TEST00000806'; email = 'bm@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    Add-Result $g 'resident created by a manager has no usable credential, none is shown' ($r.Status -eq 302 -and $r.Body -notmatch 'temp-password' -and (Get-Account 'bm@example.test') -eq 'unset|1|1|-|1') (Get-Account 'bm@example.test')
    $rid = Val "SELECT id FROM residents WHERE phone='0000000806'"
    $r = Send-Http $mgr "/residents/reset_account/$rid" @{}
    Add-Result $g 'a manager cannot activate or reset an account' ($r.Status -eq 403)
    $r = Send-Http $admin "/residents/reset_account/$rid"
    Add-Result $g 'reset by GET is refused' ($r.Status -eq 405)
    $r = Send-Http $admin "/residents/reset_account/$rid" @{}
    $t3 = (Get-Issued $r.Body)['bm@example.test']
    Add-Result $g 'admin activates that account' ($t3.Length -eq 20 -and (Login 'bm@example.test' $t3).To -eq '/users/change_password')
    Sql "UPDATE users SET temp_password_expires_at = NOW() - INTERVAL 1 MINUTE WHERE email='i1@example.test'"
    Add-Result $g 'expired temporary password is refused' (-not (Login 'i1@example.test' $issued['i1@example.test']).Ok)
    $users = Val 'SELECT COUNT(*) FROM users'
    $r = Send-Http $admin '/residents/add?building_id=1' @{ fullname = 'T Dup Card'; phone = '0000000807'; id_card = 'TEST00000802'; email = 'dc@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    Add-Result $g 'failed resident insert rolls the account back (no orphan)' ($r.Status -eq 302 -and (Val 'SELECT COUNT(*) FROM users') -eq $users -and (Val "SELECT COUNT(*) FROM users WHERE phone='0000000807'") -eq '0')
    $log = Get-Content "$Repo\.runtime\logs\php-error.log", "$Repo\.runtime\logs\apache-access.log", "$Repo\.runtime\logs\apache-error.log" -Raw -ErrorAction SilentlyContinue
    Add-Result $g 'no temporary password in the server logs' (-not (@($t1, $t2, $t3) | Where-Object { ($log -join '').Contains($_) }))

    # ------------------------------------------------------------ forced change and password change
    $g = 'password change'
    Clear-Throttle
    $s = Login 'tm@example.test' $t1
    $other = Login 'tm@example.test' $t1
    Add-Result $g 'first login goes to the change page' ($s.Ok -and $s.To -eq '/users/change_password') $s.To
    foreach ($p in '/dashboard', '/apartments', '/users/profile', '/residents?building_id=1', '/services?building_id=1', '/', '/users/login') {
        $r = Send-Http $s.Who $p
        Add-Result $g "pending change blocks $p" ($r.Status -eq 302 -and $r.Location -eq "$Base/users/change_password") "status $($r.Status)"
    }
    $r = Send-Http $s.Who '/residents/get_vehicles_json/1' $null @{ 'X-Requested-With' = 'XMLHttpRequest' }
    Add-Result $g 'pending change blocks AJAX with 403' ($r.Status -eq 403 -and $r.Body -match '"error"') "status $($r.Status)"
    $count = Val 'SELECT COUNT(*) FROM services'
    $null = Send-Http $s.Who '/services/add' @{ building_id = '1'; name = 'X'; description = 'x'; price = '1'; unit = 'x' }
    Add-Result $g 'pending change blocks business POSTs' ((Val 'SELECT COUNT(*) FROM services') -eq $count)
    $hash = Val "SELECT password FROM users WHERE email='tm@example.test'"
    foreach ($c in @(@{ n = 'wrong current password'; cur = 'not the password at all'; new = $NewPass; conf = $NewPass },
                     @{ n = 'confirmation differs'; cur = $t1; new = $NewPass; conf = $NewPass2 },
                     @{ n = 'too short'; cur = $t1; new = 'short-pass'; conf = 'short-pass' },
                     @{ n = 'common password'; cur = $t1; new = 'passwordpassword'; conf = 'passwordpassword' },
                     @{ n = 'temporary password reused'; cur = $t1; new = $t1; conf = $t1 })) {
        Clear-Throttle
        $null = Send-Http $s.Who '/users/change_password' @{ current_password = $c.cur; new_password = $c.new; confirm_password = $c.conf }
        Add-Result $g "rejected: $($c.n)" ((Val "SELECT password FROM users WHERE email='tm@example.test'") -eq $hash)
    }
    Clear-Throttle
    $adminHash = Val 'SELECT password FROM users WHERE id=1'
    $sid = Get-SessionId $s.Who
    $r = Send-Http $s.Who '/users/change_password' @{ id = '1'; user_id = '1'; current_password = $t1; new_password = $NewPass; confirm_password = $NewPass }
    Add-Result $g 'change succeeds' ($r.Status -eq 302 -and $r.Location -eq "$Base/dashboard") "status $($r.Status)"
    Add-Result $g 'a user id sent by the client is ignored' ((Val 'SELECT password FROM users WHERE id=1') -eq $adminHash)
    Add-Result $g 'flags cleared, password_changed_at set, version raised' ((Val "SELECT CONCAT(must_change_password,reset_required,temp_password_expires_at IS NULL,password_changed_at IS NOT NULL,auth_version) FROM users WHERE email='tm@example.test'") -eq '00112')
    Add-Result $g 'the changing session continues under a new id' ((Get-SessionId $s.Who) -ne $sid -and (Test-LoggedIn $s.Who))
    Add-Result $g 'the other session and the previous id are rejected' (-not (Test-LoggedIn $other.Who) -and -not (Test-LoggedIn (New-Visitor $sid)))
    Add-Result $g 'the temporary password no longer works' (-not (Login 'tm@example.test' $t1).Ok)
    $s2 = Login 'tm@example.test' $NewPass
    Add-Result $g 'the new password works' ($s2.Ok -and $s2.To -eq '/dashboard') $s2.To
    $rs = Login 'tr@example.test' $t2
    $null = Send-Http $rs.Who '/users/change_password' @{ current_password = $t2; new_password = $NewPass2; confirm_password = $NewPass2 }
    Add-Result $g 'resident completes first login and reaches the dashboard' ((Send-Http $rs.Who '/dashboard').Status -eq 200)

    $mid = Val "SELECT id FROM users WHERE email='tm@example.test'"
    $admin = (Login 'admin@example.test' $adminPass).Who
    $r = Send-Http $admin "/managers/reset_password/$mid" @{}
    $t4 = (Get-Issued $r.Body)['tm@example.test']
    Add-Result $g 'admin reset ends the open session and the old password' ($t4.Length -eq 20 -and -not (Test-LoggedIn $s2.Who) -and -not (Login 'tm@example.test' $NewPass).Ok)
    Add-Result $g 'reset target must be a manager' ((Send-Http $admin '/managers/reset_password/1' @{}).Status -eq 404)
    Sql "DELETE FROM users WHERE email='tm@example.test'"
    # a fixture account without any bill: accounts that own bills cannot be deleted
    Sql "INSERT INTO users (id, fullname, email, phone, password, role, password_changed_at) SELECT 71, 'Deleted Fixture', 'deleted.fixture@example.test', '0000000071', password, 'resident', NOW() FROM users WHERE id=4"
    $s3 = Login 'deleted.fixture@example.test' (Get-DemoPassword 'resident1')
    Add-Result $g 'session is valid before the account is deleted' (Test-LoggedIn $s3.Who)
    Sql 'DELETE FROM users WHERE id=71'
    Add-Result $g 'session of a deleted account is rejected' (-not (Test-LoggedIn $s3.Who))

    # command line recovery for admin accounts
    $out = & php "$PSScriptRoot\reset-password.php" 'admin@example.test'
    $cli = if ($LASTEXITCODE -eq 0) { $out[-1] } else { '' }
    Add-Result $g 'CLI recovery issues a usable temporary admin password' ($cli.Length -eq 20 -and (Login 'admin@example.test' $cli).To -eq '/users/change_password')
    $ErrorActionPreference = 'Continue'
    $null = & php "$PSScriptRoot\reset-password.php" 'manager.a@example.test' 2>&1
    $code = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    Add-Result $g 'CLI recovery refuses non-admin accounts' ($code -ne 0)

    & "$PSScriptRoot\seed-db.ps1" | Out-Null

    # ------------------------------------------------------------ throttling
    $g = 'throttle'
    $mp = Get-DemoPassword 'manager_a'
    $bodies = @{}
    foreach ($c in @(@{ n = 'wrong password'; e = 'manager.a@example.test'; p = 'definitely wrong' },
                     @{ n = 'unknown e-mail'; e = 'nobody@example.test'; p = 'definitely wrong' })) {
        $w = New-Guest
        $bodies[$c.n] = Send-Http $w '/users/login' @{ email = $c.e; password = $c.p }
    }
    Sql 'UPDATE users SET reset_required=1 WHERE id=3'
    $bodies['reset required'] = Send-Http (New-Guest) '/users/login' @{ email = 'manager.b@example.test'; password = (Get-DemoPassword 'manager_b') }
    Sql 'UPDATE users SET reset_required=0 WHERE id=3'
    $messages = @($bodies.Values | ForEach-Object { "$($_.Status)|$(Get-LoginError $_.Body)" } | Sort-Object -Unique)
    Add-Result $g 'same status and message: unknown, wrong password, unusable account' ($messages.Count -eq 1 -and $messages[0] -match '^200\|.+') "$($messages.Count) variants"
    $r = Send-Http (New-Guest) '/users/login' @{ email = '"><script>x</script>'; password = 'echo-canary-value-123' }
    Add-Result $g 'password not echoed, e-mail escaped' ($r.Body -notmatch 'echo-canary-value-123' -and $r.Body -notmatch '<script>x</script>')

    Clear-Throttle
    $w = New-Guest
    $codes = @(1..5 | ForEach-Object { (Send-Http $w '/users/login' @{ email = 'manager.a@example.test'; password = 'bad guess' }).Status })
    Add-Result $g 'first five attempts are processed' (@($codes | Where-Object { $_ -eq 200 }).Count -eq 5) ($codes -join ',')
    $r = Send-Http $w '/users/login' @{ email = 'manager.a@example.test'; password = $mp }
    Add-Result $g 'sixth attempt blocked, even with the right password' ($r.Status -eq 429) "status $($r.Status)"
    $blockedText = Get-LoginError $r.Body
    Add-Result $g 'a new session does not reset the block' (-not (Login 'manager.a@example.test' $mp).Ok)
    $r = Send-Http (New-Guest) '/users/login' @{ email = 'MANAGER.A@example.test'; password = $mp } @{ 'X-Forwarded-For' = '203.0.113.9' }
    Add-Result $g 'X-Forwarded-For and letter case do not evade it' ($r.Status -eq 429) "status $($r.Status)"
    $variant = "manager.$([char]0x00E1)@example.test"
    $r = Login $variant $mp
    Add-Result $g 'an accented spelling of the address does not reach the account' (-not $r.Ok) "status $($r.Response.Status)"
    Add-Result $g 'other accounts are not locked' (Login 'manager.b@example.test' (Get-DemoPassword 'manager_b')).Ok
    Add-Result $g 'block is temporary (at most 15 minutes)' ([int](Val 'SELECT MAX(TIMESTAMPDIFF(SECOND,NOW(),blocked_until)) FROM login_throttle') -le 900)
    Sql 'UPDATE login_throttle SET blocked_until = NOW() - INTERVAL 1 SECOND WHERE blocked_until IS NOT NULL'
    Add-Result $g 'after the block expires the right password works' (Login 'manager.a@example.test' $mp).Ok

    Clear-Throttle
    $codes = @(1..7 | ForEach-Object { $x = Send-Http (New-Guest) '/users/login' @{ email = 'ghost@example.test'; password = 'bad guess' }; "$($x.Status)|$(Get-LoginError $x.Body)" })
    Add-Result $g 'unknown e-mail is throttled exactly like a real one' ($codes[4] -like '200|*' -and $codes[5] -eq "429|$blockedText")

    Clear-Throttle
    $reqs = @(1..15 | ForEach-Object { $x = New-Guest; New-Request $x '/users/login' @{ email = 'manager.a@example.test'; password = 'parallel guess' } })
    $tasks = @($reqs | ForEach-Object { $_.GetResponseAsync() })
    $codes = foreach ($t in $tasks) {
        try { $res = $t.GetAwaiter().GetResult(); [int]$res.StatusCode; $res.Close() }
        catch { $e = $_.Exception; while ($e -and -not $e.Response) { $e = $e.InnerException }; if ($e) { [int]$e.Response.StatusCode; $e.Response.Close() } else { 0 } }
    }
    $passed = @($codes | Where-Object { $_ -eq 200 }).Count
    Add-Result $g '15 parallel guesses: no more than 5 get through' ($passed -le 5 -and $passed -ge 1 -and @($codes | Where-Object { $_ -eq 429 }).Count -eq 15 - $passed) ($codes -join ',')

    Clear-Throttle
    $codes = @(1..31 | ForEach-Object { (Send-Http (New-Guest) '/users/login' @{ email = "spray$_@example.test"; password = 'bad guess' }).Status })
    Add-Result $g 'one source spraying many accounts is blocked after 30' ($codes[29] -eq 200 -and $codes[30] -eq 429) ($codes[28..30] -join ',')
    Clear-Throttle
    Sql "INSERT INTO login_throttle VALUES (REPEAT('0',64),3,NOW()-INTERVAL 2 DAY,NULL)"
    $null = Login 'manager.a@example.test' $mp
    Add-Result $g 'expired counters are cleaned up' ((Val "SELECT COUNT(*) FROM login_throttle WHERE throttle_key=REPEAT('0',64)") -eq '0')

    Clear-Throttle
    $s = Login 'manager.a@example.test' $mp
    $codes = @(1..6 | ForEach-Object { (Send-Http $s.Who '/users/change_password' @{ current_password = 'bad'; new_password = $NewPass; confirm_password = $NewPass }).Status })
    Add-Result $g 'current-password guessing inside a session is limited' ($codes[5] -eq 429) ($codes -join ',')

    # ------------------------------------------------------------ identity integrity
    $g = 'identity'
    Clear-Throttle
    $admin = (Login 'admin@example.test' $adminPass).Who
    $state = "SELECT CONCAT((SELECT COUNT(*) FROM users),'|',(SELECT COUNT(*) FROM residents),'|',(SELECT COUNT(*) FROM resident_building))"
    $before = Val $state
    foreach ($c in @(@{ n = 'phone of the admin account'; phone = '0000000001'; email = 'new1@example.test' },
                     @{ n = 'e-mail of a manager account'; phone = '0000000811'; email = 'manager.a@example.test' },
                     @{ n = 'e-mail of another resident'; phone = '0000000812'; email = 'resident1@example.test' })) {
        $r = Send-Http $admin '/residents/add?building_id=2' @{ fullname = 'T Conflict'; phone = $c.phone; id_card = 'TEST00000811'; email = $c.email; dob = '1990-01-01'; gender = 'Nam' }
        Add-Result $g "admin add with $($c.n): nothing created or linked" ((Val $state) -eq $before -and $r.Body -notmatch 'temp-password')
    }
    $csv = @{ Field = 'file_excel'; Content = "name,phone,idcard,email,dob,gender`r`nA,0000000002,000000000813,z@example.test,1990-01-01,Nam`r`nB,0000000814,000000000814,admin@example.test,1990-01-01,Nam`r`nC,0000000004,000000000815,y@example.test,1990-01-01,Nam`r`n" }
    $null = Send-Http $admin '/residents/import' @{ return_building = '2' } $null $csv
    Add-Result $g 'import never attaches rows to existing accounts or profiles' ((Val $state) -eq $before) "$before -> $(Val $state)"
    Add-Result $g 'no resident profile points at an admin or manager' ((Val "SELECT COUNT(*) FROM residents r JOIN users u ON u.id=r.user_id WHERE u.role<>'resident'") -eq '0')
    $r = Send-Http $admin '/managers/add' @{ fullname = 'T Dup'; phone = '0000000816'; email = 'resident1@example.test' }
    Add-Result $g 'manager with an e-mail already in use is refused' ((Val $state) -eq $before)
    $roles = Val 'SELECT GROUP_CONCAT(id,role ORDER BY id) FROM users'
    $null = Send-Http $admin '/managers/assign/2' @{ create_new = '1'; fullname = 'T'; phone = '0000000004'; email = 'q@example.test' }
    Add-Result $g 'existing phone: no role change, no automatic assignment' ((Val 'SELECT GROUP_CONCAT(id,role ORDER BY id) FROM users') -eq $roles -and (Val 'SELECT COUNT(*) FROM building_managers') -eq '2')
    $mail = Val 'SELECT email FROM residents WHERE id=1'
    $null = Send-Http $admin '/residents/edit/1' @{ fullname = 'Demo Resident One'; phone = '0000000004'; id_card = 'TEST00000001'; email = 'manager.b@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    Add-Result $g 'resident edit cannot take another account e-mail' ((Val 'SELECT email FROM residents WHERE id=1') -eq $mail)
    $null = Send-Http $admin '/managers/update/2' @{ fullname = 'Demo Manager A'; phone = '0000000002'; email = 'manager.b@example.test' }
    Add-Result $g 'manager edit cannot take another account e-mail' ((Val 'SELECT email FROM users WHERE id=2') -eq 'manager.a@example.test')
    $r = Send-Http $admin '/residents/add?building_id=2' @{ fullname = 'ignored'; phone = '0000000004'; id_card = 'x'; email = 'ignored@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    Add-Result $g 'known phone: confirmation page, nothing written' ($r.Body -match 'residents/link_building' -and (Val $state) -eq $before)
    $r = Send-Http $admin '/residents/link_building' @{ resident_id = '1'; building_id = '2' }
    Add-Result $g 'admin links the chosen profile explicitly' ((Val 'SELECT COUNT(*) FROM resident_building WHERE resident_id=1 AND building_id=2') -eq '1' -and (Val 'SELECT user_id FROM residents WHERE id=1') -eq '4')

    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Clear-Throttle

    # ------------------------------------------------------------ connection, transactions, e-mail index (CLI)
    $unit = & php "$PSScriptRoot\test-database.php"
    if ($LASTEXITCODE -ne 0) { throw 'database checks did not run' }
    foreach ($line in $unit) { $c = $line -split "`t"; Add-Result $c[1] $c[2] ($c[0] -eq 'PASS') 'see test-database.php' }

    # ------------------------------------------------------------ 007B: legacy admin accounts and CLI recovery
    $g = 'legacy admin'
    $adminPass = Get-DemoPassword 'admin'
    $old = 'old admin phrase'
    $open = Login 'admin@example.test' $adminPass
    Sql "UPDATE users SET password=MD5(CONCAT('$old','s1')), salt='s1', reset_required=1 WHERE id=1"
    Add-Result $g 'legacy admin that needs a reset cannot log in' (-not (Login 'admin@example.test' $old).Ok)
    Add-Result $g 'and its hash is not upgraded' ((Val 'SELECT salt FROM users WHERE id=1') -eq 's1')
    Add-Result $g 'and its open session is rejected' (-not (Test-LoggedIn $open.Who))
    Sql 'UPDATE users SET reset_required=0 WHERE id=1'
    $open = Login 'admin@example.test' $old
    Sql 'UPDATE users SET reset_required=1 WHERE id=1'
    $version = [int](Val 'SELECT auth_version FROM users WHERE id=1')
    $out = & php "$PSScriptRoot\reset-password.php" 'ADMIN@example.test'
    $cli = if ($LASTEXITCODE -eq 0) { $out[-1] } else { '' }
    Add-Result $g 'CLI recovery clears the reset state and raises auth_version' ($cli.Length -eq 20 -and (Val 'SELECT CONCAT(reset_required,must_change_password,auth_version) FROM users WHERE id=1') -eq "01$($version + 1)")
    Add-Result $g 'sessions opened before the CLI reset are invalid' (-not (Test-LoggedIn $open.Who))
    Add-Result $g 'the CLI password leads to the forced change' ((Login 'admin@example.test' $cli).To -eq '/users/change_password')
    foreach ($p in '/Apartment/scripts/reset-password.php', '/Apartment/../scripts/reset-password.php', '/scripts/reset-password.php',
                   '/Apartment/%2e%2e/scripts/reset-password.php', '/Apartment/scripts/check-orphan-accounts.php') {
        $req = [Net.HttpWebRequest]::Create("http://127.0.0.1:$WebPort$p"); $req.Proxy = $null; $req.AllowAutoRedirect = $false
        try { $res = $req.GetResponse() } catch [Net.WebException] { $res = $_.Exception.Response }
        $body = (New-Object IO.StreamReader($res.GetResponseStream())).ReadToEnd(); $code = [int]$res.StatusCode; $res.Close()
        Add-Result $g "CLI script not reachable over HTTP: $p" ($code -in 400, 403, 404 -and $body -notmatch 'Temporary password|Resident accounts') "status $code"
    }

    # ------------------------------------------------------------ 007B: unique e-mail through the application
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Clear-Throttle
    $g = 'email'
    $admin = (Login 'admin@example.test' $adminPass).Who
    Add-Result $g 'login ignores letter case and surrounding blanks' (Login '  ADMIN@Example.Test ' $adminPass).Ok
    $count = Val 'SELECT COUNT(*) FROM users'
    foreach ($v in @('manager.a@example.test', 'Manager.A@EXAMPLE.test', ' manager.a@example.test ', "manager.$([char]0x00E1)@example.test")) {
        $r = Send-Http $admin '/managers/add' @{ fullname = 'T'; phone = '0000000851'; email = $v }
        Add-Result $g "new account refused for equivalent address [$($v.Replace([string][char]0x00E1, '<a-acute>'))]" ((Val 'SELECT COUNT(*) FROM users') -eq $count -and $r.Body -notmatch 'temp-password') "status $($r.Status)"
    }
    $null = Send-Http $admin '/managers/update/2' @{ fullname = 'Demo Manager A'; phone = '0000000002'; email = 'MANAGER.B@example.test' }
    Add-Result $g 'manager edit cannot take another address in other letter case' ((Val 'SELECT email FROM users WHERE id=2') -eq 'manager.a@example.test')
    $res1 = (Login 'resident1@example.test' (Get-DemoPassword 'resident1')).Who
    $null = Send-Http $res1 '/users/profile' @{ fullname = 'Demo Resident One'; phone = '0000000004'; email = 'admin@example.test' }
    Add-Result $g 'profile cannot change the e-mail' ((Val 'SELECT email FROM users WHERE id=4') -eq 'resident1@example.test')
    $r = Send-Http $res1 '/users/profile' @{ fullname = 'Demo Resident One'; phone = '0000000001' }
    Add-Result $g 'profile cannot take another phone' ($r.Status -eq 302 -and (Val 'SELECT phone FROM users WHERE id=4') -eq '0000000004')

    $csv = @{ Field = 'file_excel'; Content = "name,phone,idcard,email,dob,gender`r`nA,0000000861,000000000861,same@example.test,1990-01-01,Nam`r`nB,0000000862,000000000862,SAME@example.test,1990-01-01,Nam`r`nC,0000000863,000000000863,not-an-address,1990-01-01,Nam`r`nD,0000000864,000000000864,,1990-01-01,Nam`r`nE,0000000865,000000000865,,1990-01-01,Nam`r`n" }
    $r = Send-Http $admin '/residents/import' @{ return_building = '1' } $null $csv
    Add-Result $g 'resident CSV: repeated and invalid addresses skipped' ((Val "SELECT COUNT(*) FROM users WHERE phone IN ('0000000861','0000000862','0000000863')") -eq '1' -and (Get-Issued $r.Body).Count -eq 1)
    Add-Result $g 'resident CSV: rows without address stored as NULL' ((Val "SELECT COUNT(*) FROM users WHERE phone IN ('0000000864','0000000865') AND email IS NULL") -eq '2')
    Add-Result $g 'resident CSV: no account without a profile' ((Val "SELECT COUNT(*) FROM users u LEFT JOIN residents r ON r.user_id=u.id WHERE u.phone LIKE '00000008%' AND r.id IS NULL") -eq '0')
    $csv = @{ Field = 'file_csv'; Content = "name,phone,email`r`nA,0000000871,mcsv@example.test`r`nB,0000000872,MCSV@example.test`r`n" }
    $null = Send-Http $admin '/managers/import/1' @{} $null $csv
    Add-Result $g 'manager CSV: repeated address creates one account' ((Val "SELECT COUNT(*) FROM users WHERE phone IN ('0000000871','0000000872')") -eq '1')

    # another transaction holds the address: the application passes its own check, then hits the index
    foreach ($case in @(@{ n = 'manager'; path = '/managers/add'; form = @{ fullname = 'T'; phone = '0000000882'; email = 'race1@example.test' }; mail = 'race1@example.test'; holder = '0000000881' },
                        @{ n = 'resident'; path = '/residents/add?building_id=1'; form = @{ fullname = 'T'; phone = '0000000884'; id_card = 'TEST00000884'; email = 'race2@example.test'; dob = '1990-01-01'; gender = 'Nam' }; mail = 'race2@example.test'; holder = '0000000883' })) {
        $sql = "$Repo\.runtime\tmp\hold.sql"
        [IO.File]::WriteAllText($sql, "BEGIN; INSERT INTO users (fullname,email,phone,password,role) VALUES ('Holder','$($case.mail)','$($case.holder)','!unset','resident'); SELECT SLEEP(5); COMMIT;")
        $p = Start-Process cmd -ArgumentList "/c `"`"$MysqlBin\mysql.exe`" `"--defaults-file=$RootCnf`" apartment_test < `"$sql`" > NUL`"" -WindowStyle Hidden -PassThru
        $held = $false
        foreach ($i in 1..50) { if ((Val "SELECT COUNT(*) FROM information_schema.processlist WHERE state='User sleep'") -ne '0') { $held = $true; break }; Start-Sleep -Milliseconds 100 }
        $r = Send-Http $admin $case.path $case.form
        $p.WaitForExit()
        Remove-Item -LiteralPath $sql
        Add-Result $g "concurrent $($case.n) creation: handled, one account, nothing partial" ($held -and $r.Status -in 200, 302 -and $r.Body -notmatch 'Fatal error|SQLSTATE|temp-password' -and (Val "SELECT COUNT(*) FROM users WHERE email='$($case.mail)'") -eq '1' -and (Val "SELECT COUNT(*) FROM users WHERE phone='$($case.form.phone)'") -eq '0' -and (Val "SELECT COUNT(*) FROM residents WHERE phone='$($case.form.phone)'") -eq '0') "held=$held status $($r.Status)"
    }
    $pair = @((Login 'admin@example.test' $adminPass).Who, (Login 'admin@example.test' $adminPass).Who)
    $ok = $true
    foreach ($i in 1..5) {
        $reqs = @(0, 1 | ForEach-Object { New-Request $pair[$_] '/managers/add' @{ fullname = 'T'; phone = "00000007$i$_"; email = "twin$i@example.test" } })
        $tasks = @($reqs | ForEach-Object { $_.GetResponseAsync() })
        foreach ($t in $tasks) { try { $res = $t.GetAwaiter().GetResult(); if ([int]$res.StatusCode -ne 200) { $ok = $false }; $res.Close() } catch { $ok = $false } }
        if ((Val "SELECT COUNT(*) FROM users WHERE email='twin$i@example.test'") -ne '1') { $ok = $false }
    }
    Add-Result $g 'two simultaneous requests for one address (5 rounds): one account each, no error' $ok

    # ------------------------------------------------------------ 007B: orphan accounts
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Clear-Throttle
    $g = 'orphan'
    Sql "INSERT INTO users (id,fullname,email,phone,password,role) SELECT 70,'Orphan Person','orphan@example.test','0000000070',password,'resident' FROM users WHERE id=4"
    $s = Login 'orphan@example.test' (Get-DemoPassword 'resident1')
    $r = Send-Http $s.Who '/dashboard'
    Add-Result $g 'orphan account sees the notice, no bill and no resident data' ($r.Status -eq 200 -and $r.Body -notmatch 'bill-card|displayTotal|Demo Resident' -and $r.Body -match 'users/profile') "status $($r.Status)"
    Add-Result $g 'orphan account cannot reach resident records' ((Send-Http $s.Who '/residents/get_vehicles_json/1').Status -eq 403 -and (Send-Http $s.Who '/residents/detail/1').Status -eq 403)
    Add-Result $g 'a resident with a profile still gets the dashboard' ((Send-Http (Login 'resident2@example.test' (Get-DemoPassword 'resident2')).Who '/dashboard').Body -match 'bill-card')
    $admin = (Login 'admin@example.test' $adminPass).Who
    $before = Val "SELECT CONCAT((SELECT COUNT(*) FROM users),'|',(SELECT COUNT(*) FROM residents))"
    $null = Send-Http $admin '/residents/add?building_id=1' @{ fullname = 'T'; phone = '0000000070'; id_card = 'TEST00000070'; email = 'other@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    Add-Result $g 'no profile is attached to the orphan automatically' ((Val "SELECT CONCAT((SELECT COUNT(*) FROM users),'|',(SELECT COUNT(*) FROM residents))") -eq $before -and (Val 'SELECT role FROM users WHERE id=70') -eq 'resident')
    $r = Send-Http $admin '/residents/add?building_id=1' @{ fullname = 'T New'; phone = '0000000073'; id_card = 'TEST00000073'; email = 'newperson@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    Add-Result $g 'creating other accounts still works' ((Get-Issued $r.Body).Count -eq 1)
    $out = (& php "$PSScriptRoot\check-orphan-accounts.php") -join "`n"
    Add-Result $g 'CLI report lists the orphan by id only' ($LASTEXITCODE -eq 0 -and $out -match 'without a resident profile: 1' -and $out -match 'user 70:' -and $out -notmatch 'Orphan Person|orphan@|0000000070|argon')
    $sum = (Invoke-TestSql "CHECKSUM TABLE $(Get-DataTables)" 'apartment_test') -join ';'
    $null = & php "$PSScriptRoot\check-orphan-accounts.php"
    Add-Result $g 'CLI report is read only' (((Invoke-TestSql "CHECKSUM TABLE $(Get-DataTables)" 'apartment_test') -join ';') -eq $sum)

    # ------------------------------------------------------------ 007B: onboarding from end to end
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Clear-Throttle
    $g = 'onboarding'
    $mgr = (Login 'manager.a@example.test' (Get-DemoPassword 'manager_a')).Who
    $r = Send-Http $mgr '/residents/add?building_id=1' @{ fullname = 'Onboard Person'; phone = '0000000891'; id_card = 'TEST00000891'; email = 'onboard@example.test'; dob = '1990-01-01'; gender = 'Nam' }
    Add-Result $g '1. manager creates a resident in the assigned building' ($r.Status -eq 302 -and (Val "SELECT COUNT(*) FROM residents r JOIN resident_building b ON b.resident_id=r.id WHERE r.phone='0000000891' AND b.building_id=1") -eq '1')
    Add-Result $g '2. the account waits for credentials' ((Get-Account 'onboard@example.test') -eq 'unset|1|1|-|1' -and -not (Login 'onboard@example.test' 'anything at all').Ok)
    $rid = Val "SELECT id FROM residents WHERE phone='0000000891'"
    $hash = Val "SELECT password FROM users WHERE email='onboard@example.test'"
    Add-Result $g 'a manager cannot issue the password' ((Send-Http $mgr "/residents/reset_account/$rid" @{}).Status -eq 403 -and (Val "SELECT password FROM users WHERE email='onboard@example.test'") -eq $hash)
    $admin = (Login 'admin@example.test' $adminPass).Who
    $first = Send-Http $admin "/residents/reset_account/$rid" @{}
    $t1 = (Get-Issued $first.Body)['onboard@example.test']
    Add-Result $g '3. admin issues a temporary password (no-store, no redirect)' ($t1.Length -eq 20 -and $first.Cache -match 'no-store' -and -not $first.Location)
    $t2 = (Get-Issued (Send-Http $admin "/residents/reset_account/$rid" @{}).Body)['onboard@example.test']
    Add-Result $g 'issuing again invalidates the earlier temporary password' ($t2.Length -eq 20 -and $t2 -ne $t1 -and -not (Login 'onboard@example.test' $t1).Ok)
    Clear-Throttle
    $s = Login 'onboard@example.test' $t2
    Add-Result $g '4 + 5. resident logs in and must change the password' ($s.To -eq '/users/change_password' -and (Send-Http $s.Who '/dashboard').Location -eq "$Base/users/change_password")
    $null = Send-Http $s.Who '/users/change_password' @{ current_password = $t2; new_password = $NewPass; confirm_password = $NewPass }
    $dash = Send-Http $s.Who '/dashboard'
    # not yet in an apartment: own details and an empty state, no bill card
    Add-Result $g '6. resident uses the dashboard and the own profile' ($dash.Status -eq 200 -and $dash.Body -match 'id="resident-info"' -and $dash.Body -notmatch 'class="bill-card"' -and (Send-Http $s.Who '/users/profile').Body -match 'onboard@example.test')
    Add-Result $g 'the used temporary password no longer works' (-not (Login 'onboard@example.test' $t2).Ok)
    $s.Who.Token = Get-Token (Send-Http $s.Who '/users/profile').Body
    $out = Send-Http $s.Who '/users/logout' @{}
    Add-Result $g '7. resident logs out' ($out.Status -eq 302 -and -not (Test-LoggedIn $s.Who))
    $pages = foreach ($p in '/residents?building_id=1', "/residents/edit/$rid", '/residents/detail/1', '/residents/assign/3') { (Send-Http $admin $p).Body; (Send-Http $mgr $p).Body }
    Add-Result $g 'no credential in ordinary lists and forms' (-not ($pages -match "temp-password|\`$argon2|$([regex]::Escape($t1))|$([regex]::Escape($t2))"))
    $logs = (Get-Content "$Repo\.runtime\logs\php-error.log", "$Repo\.runtime\logs\apache-access.log", "$Repo\.runtime\logs\apache-error.log" -Raw -ErrorAction SilentlyContinue) -join ''
    Add-Result $g 'no temporary or chosen password in URLs or logs' (-not (@($t1, $t2, $NewPass) | Where-Object { $logs.Contains($_.Substring(0, 15)) }))
    $mid = Val 'SELECT id FROM users WHERE id=3'
    $null = Send-Http $admin '/managers/assign/1' @{ assign_id = $mid }
    Add-Result $g 'admin assigns an existing manager explicitly' ((Val "SELECT COUNT(*) FROM building_managers WHERE manager_id=$mid AND building_id=1") -eq '1')

    # ------------------------------------------------------------ 007B: CSRF rejection (403) in other modules
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Clear-Throttle
    $g = 'csrf modules'
    $admin = (Login 'admin@example.test' $adminPass).Who
    $good = $admin.Token
    $admin.Token = 'd' * 64
    foreach ($c in @(@('/managers/add', @{ fullname = 'X'; phone = '0000000899'; email = 'x@example.test' }), @('/managers/assign/1', @{ remove_id = '2' }),
                     @('/managers/update/2', @{ fullname = 'X'; phone = '0000000002'; email = 'manager.a@example.test' }), @('/managers/reset_password/2', @{}),
                     @('/residents/reset_account/1', @{}), @('/residents/link_building', @{ resident_id = '1'; building_id = '2' }),
                     @('/buildings/add', @{ name = 'X'; address = 'x'; total_floors = '1'; total_basements = '1'; room_prefix = 'X' }),
                     @('/buildings/edit/1', @{ name = 'X'; prefix = 'X'; address = 'x'; total_floors = '1'; total_basements = '1' }),
                     @('/apartments/edit/1', @{ status = 'debt'; room_type = 'x'; area = '1'; rent_price = '1' }),
                     @('/apartments/add_bulk', @{ building_id = '1'; start_floor = '1'; end_floor = '1'; rooms_per_floor = '2'; room_type = 'x'; area = '1' }))) {
        $sum = (Invoke-TestSql "CHECKSUM TABLE $(Get-DataTables)" 'apartment_test') -join ';'
        $r = Send-Http $admin $c[0] $c[1]
        Add-Result $g "wrong token: 403 and nothing written, $($c[0])" ($r.Status -eq 403 -and ((Invoke-TestSql "CHECKSUM TABLE $(Get-DataTables)" 'apartment_test') -join ';') -eq $sum) "status $($r.Status)"
    }
    $admin.Token = $good

    # ------------------------------------------------------------ 007B: the seed guard really stops
    $g = 'migration'
    $sum = (Invoke-TestSql "CHECKSUM TABLE $(Get-DataTables)" 'apartment_test') -join ';'
    $stopped = $false
    try { Invoke-TestSqlFile "$Repo\database\seed_demo.sql" 'apartment_test' 2>$null | Out-Null } catch { $stopped = $true }
    Add-Result $g 'seed without hashes stops at its guard and deletes nothing' ($stopped -and ((Invoke-TestSql "CHECKSUM TABLE $(Get-DataTables)" 'apartment_test') -join ';') -eq $sum)
}
finally {
    if ($madeScratch) { Invoke-TestSql "DROP DATABASE $scratch" }
    Remove-Item -LiteralPath "$Repo\.runtime\tmp\baseline-schema.sql" -ErrorAction SilentlyContinue
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}

$Results | Export-Csv "$Repo\.runtime\logs\authentication-results.csv" -NoTypeInformation -Encoding UTF8
$Results | Group-Object Group | ForEach-Object {
    '{0,-16} PASS={1} FAIL={2}' -f $_.Name, @($_.Group | Where-Object Result -eq 'PASS').Count, @($_.Group | Where-Object Result -eq 'FAIL').Count
}
$failed = @($Results | Where-Object Result -eq 'FAIL')
if ($failed) { $failed | Format-Table Group, Case, Detail -AutoSize -Wrap | Out-String -Width 200 }
"TOTAL PASS=$($Results.Count - $failed.Count) FAIL=$($failed.Count) of $($Results.Count)"
if ($failed) { exit 1 }
