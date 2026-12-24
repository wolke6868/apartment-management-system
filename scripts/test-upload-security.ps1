# Upload, media and CSV security tests against the LOCAL test site and the TEST database only.
# Reloads the fake demo data before and after the run. Fixtures are harmless fake files generated at run
# time. Only files created by this run are removed from the media storage and the old upload folders.
# This file is ASCII; Vietnamese text is built from code points.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Php = $PhpExe
$Fix = "$Repo\.runtime\upload-fixtures"
$Media = "$Repo\.local\media"
if (Test-Path "$Repo\.local\media.ini") { throw 'this test expects the default media root (no .local\media.ini)' }
$Results = New-Object System.Collections.Generic.List[object]
$Utf8 = New-Object Text.UTF8Encoding $false
$PhpErr = '(<b>)?(Fatal error|Parse error|Warning|Notice|Deprecated)(</b>)?:\s|Uncaught |SQLSTATE|' + [regex]::Escape($Repo) + '|' + [regex]::Escape($Repo.Replace('\', '/')) + '|' + [regex]::Escape($XamppRoot)

$FlashShown = 'msg-flash-modal|var msg = "'
function Add-Result($Group, $Name, [bool]$Ok, $Detail = '') {
    $Results.Add([pscustomobject]@{ Group = $Group; Test = $Name; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = "$Detail" })
}
function Val([string]$Sql) { [string]((Invoke-TestSql $Sql 'apartment_test') -join "`n") }
function Get-Token($Body) { [regex]::Match($Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value }

# $File: @{ Field; Name; Path } or @{ Field; Name; Bytes }
function Send-Http($Who, [string]$Path, $Form, $File, [string]$Method, [switch]$NoToken) {
    $req = [Net.HttpWebRequest]::Create("$Base$Path")
    $req.AllowAutoRedirect = $false; $req.CookieContainer = $Who.Jar; $req.Proxy = $null; $req.Timeout = 120000
    if ($Method) { $req.Method = $Method }
    if ($null -ne $Form) {
        $fields = @{}
        if (-not $NoToken) { $fields.csrf_token = $Who.Token }
        foreach ($k in $Form.Keys) { $fields[$k] = $Form[$k] }
        if (-not $Method) { $req.Method = 'POST' }
        $body = New-Object IO.MemoryStream
        function Add-Text($s) { $b = $Utf8.GetBytes($s); $body.Write($b, 0, $b.Length) }
        if ($File) {
            $mark = 'uploadtest' + [Guid]::NewGuid().ToString('N')
            foreach ($k in $fields.Keys) { Add-Text "--$mark`r`nContent-Disposition: form-data; name=`"$k`"`r`n`r`n$($fields[$k])`r`n" }
            # the client type always claims to be an image: the server must not believe it
            Add-Text "--$mark`r`nContent-Disposition: form-data; name=`"$($File.Field)`"; filename=`"$($File.Name)`"`r`nContent-Type: image/jpeg`r`n`r`n"
            if ($File.Path) { $bytes = [IO.File]::ReadAllBytes($File.Path) } else { $bytes = $File.Bytes }
            if ($bytes.Length) { $body.Write($bytes, 0, $bytes.Length) }
            Add-Text "`r`n--$mark--`r`n"
            $req.ContentType = "multipart/form-data; boundary=$mark"
        } else {
            Add-Text (($fields.GetEnumerator() | ForEach-Object { $_.Key + '=' + [Net.WebUtility]::UrlEncode($_.Value) }) -join '&')
            $req.ContentType = 'application/x-www-form-urlencoded'
        }
        $data = $body.ToArray()
        $req.ContentLength = $data.Length
        $s = $req.GetRequestStream(); $s.Write($data, 0, $data.Length); $s.Close()
    }
    try { $res = $req.GetResponse() }
    catch [Net.WebException] { $res = $_.Exception.Response; if (-not $res) { throw } }
    $mem = New-Object IO.MemoryStream
    $res.GetResponseStream().CopyTo($mem)
    $out = [pscustomobject]@{ Status = [int]$res.StatusCode; Location = [string]$res.Headers['Location']; Headers = $res.Headers
        Type = $res.ContentType; Bytes = $mem.ToArray(); Body = $Utf8.GetString($mem.ToArray()) }
    $res.Close()
    return $out
}

function New-Guest {
    $who = [pscustomobject]@{ Name = 'guest'; Jar = New-Object Net.CookieContainer; Token = '' }
    $who.Token = Get-Token (Send-Http $who '/users/login').Body
    return $who
}
function New-User([string]$Email) {
    $who = New-Guest
    $r = Send-Http $who '/users/login' @{ email = $Email; password = (Get-DemoPasswordFor $Email) }
    if ($r.Status -ne 302) { throw "login failed for $Email (HTTP $($r.Status))" }
    $who.Token = Get-Token (Send-Http $who '/users/profile').Body
    return $who
}

function Get-Stored { @(Get-ChildItem "$Media\avatars", "$Media\buildings" -File -ErrorAction SilentlyContinue | ForEach-Object FullName | Sort-Object) }
function Fixture([string]$Name, [string]$Field, [string]$As) { @{ Field = $Field; Name = $(if ($As) { $As } else { $Name }); Path = "$Fix\$Name" } }
function Csv([string]$Field, [string]$Text, [string]$Name = 'list.csv') { @{ Field = $Field; Name = $Name; Bytes = $Utf8.GetBytes($Text) } }
function Contains-Text($Path, $Text) { [Text.Encoding]::GetEncoding(28591).GetString([IO.File]::ReadAllBytes($Path)).Contains($Text) }
function Image-Size($Path) { (& $Php -r '$s=getimagesize($argv[1]); echo $s[0], ''x'', $s[1], '' '', $s[''mime''];' $Path) -join '' }
function Same-Bytes($A, $B) { [Convert]::ToBase64String($A) -eq [Convert]::ToBase64String($B) }
function Flash-Of($Who, $Response) { (Send-Http $Who ($Response.Location -replace [regex]::Escape($Base), '')).Body }

function Profile-Form($Id) { @{ fullname = (Val "SELECT fullname FROM users WHERE id=$Id"); phone = (Val "SELECT phone FROM users WHERE id=$Id") } }
function Building-Form($Id) { @{ name = "Demo Tower $(@('A','B')[$Id-1])"; prefix = @('A', 'B')[$Id - 1]; address = "Demo address $Id"; total_floors = '2'; total_basements = '1' } }
function Manager-Form { @{ fullname = 'Demo Manager A'; phone = '0000000002'; email = 'manager.a@example.test'; 'buildings[]' = '1' } }
function Avatar([int]$Id) { Val "SELECT IFNULL(avatar,'') FROM users WHERE id=$Id" }
function Building-Image([int]$Id) { Val "SELECT IFNULL(image,'') FROM buildings WHERE id=$Id" }
$Managed = '^[0-9a-f]{32}\.(jpg|png|webp)$'

# files of the old upload folders must be the same before and after
$OldDirs = "$Repo\app\images", "$Repo\app\public\uploads", "$Repo\app\public\images\avatars"
function Get-OldFiles { (Get-ChildItem $OldDirs -Recurse -File -Force | Where-Object Name -notlike 'zzfx*' | Sort-Object FullName |
    ForEach-Object { $_.FullName + '|' + (Get-FileHash $_.FullName).Hash }) -join ';' }
$oldBefore = Get-OldFiles
$storedBefore = Get-Stored
$tmpBefore = @(Get-ChildItem "$Repo\.runtime\tmp" -File).Count
$log = "$Repo\.runtime\logs\php-error.log"
$logBefore = if (Test-Path $log) { @(Get-Content $log).Count } else { 0 }
$triggers = 'zz_fail_building', 'zz_fail_user', 'zz_fail_resident'
$legacy = @()

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
    & $Php "$PSScriptRoot\make-upload-fixtures.php" $Fix | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'fixtures not created' }

    $admin = New-User 'admin@example.test'
    $mgrA = New-User 'manager.a@example.test'
    $mgrB = New-User 'manager.b@example.test'
    $res1 = New-User 'resident1@example.test'
    $res2 = New-User 'resident2@example.test'
    $res3 = New-User 'resident3@example.test'

    # ------------------------------------------------------------------ valid uploads
    $g = 'valid'
    $r = Send-Http $admin '/buildings/edit/1' (Building-Form 1) (Fixture 'ok.jpg' 'image' 'My Holiday Photo.JPG')
    $first = Building-Image 1
    Add-Result $g 'JPEG building image accepted' ($r.Status -eq 302 -and $first -match $Managed -and $first -like '*.jpg') "status $($r.Status) $first"
    $file = "$Media\buildings\$first"
    Add-Result $g 'stored outside the web root under a random name' ((Test-Path $file) -and -not $file.StartsWith("$Repo\app\") -and $first -notmatch 'Holiday')
    Add-Result $g 're-encoded: EXIF text and appended content removed' (-not (Contains-Text $file 'ZZ-PERSONAL-METADATA') -and -not (Contains-Text $file 'ZZ-APPENDED-MARKER') -and -not (Contains-Text $file 'Exif'))
    Add-Result $g 'EXIF orientation applied before it was removed' ((Image-Size $file) -eq '40x60 image/jpeg') (Image-Size $file)

    $r = Send-Http $admin '/buildings/edit/2' (Building-Form 2) (Fixture 'ok.jpg' 'image')
    $other = Building-Image 2
    Add-Result $g 'second building gets its own image' ($other -match $Managed -and $other -ne $first) $other

    $r = Send-Http $admin '/buildings/edit/1' (Building-Form 1) (Fixture 'ok.png' 'image')
    $second = Building-Image 1
    $alpha = (& $Php -r '$i=imagecreatefrompng($argv[1]); echo (imagecolorat($i,2,2)>>24)&127, '','', (imagecolorat($i,25,25)>>24)&127;' "$Media\buildings\$second") -join ''
    Add-Result $g 'PNG replaces the building image and keeps transparency' ($second -match '\.png$' -and $second -ne $first -and $alpha -eq '127,0') "$second alpha $alpha"
    Add-Result $g 'PNG text chunk and appended content removed' (-not (Contains-Text "$Media\buildings\$second" 'ZZ-PERSONAL-METADATA') -and -not (Contains-Text "$Media\buildings\$second" 'ZZ-APPENDED-MARKER'))
    Add-Result $g 'replaced image is removed, the other building keeps its own' (-not (Test-Path $file) -and (Test-Path "$Media\buildings\$other") -and (Building-Image 2) -eq $other)

    $r = Send-Http $admin '/buildings/edit/1' (Building-Form 1)
    Add-Result $g 'saving without a file keeps the current image' ($r.Status -eq 302 -and (Building-Image 1) -eq $second)

    $r = Send-Http $res1 '/users/profile' (Profile-Form 4) (Fixture 'ok.jpg' 'avatar')
    $av4 = Avatar 4
    Add-Result $g 'resident changes the own avatar' ($r.Status -eq 302 -and $av4 -match $Managed -and (Test-Path "$Media\avatars\$av4")) "status $($r.Status)"
    $r = Send-Http $res1 '/users/profile' (Profile-Form 4) (Fixture 'limit.png' 'avatar')
    $av4b = Avatar 4
    Add-Result $g 'image at the pixel limit (8,000,000) accepted, previous avatar removed' ($av4b -match '\.png$' -and -not (Test-Path "$Media\avatars\$av4")) $av4b
    $av4 = $av4b
    $r = Send-Http $res2 '/users/profile' (Profile-Form 5) (Fixture 'exact5mb.jpg' 'avatar')
    Add-Result $g 'an image of exactly 5 MiB passes the PHP and application limits' ((Avatar 5) -match $Managed) "status $($r.Status)"
    Invoke-TestSql "UPDATE users SET avatar='default_user.png' WHERE id=5" 'apartment_test'
    $r = Send-Http $admin '/managers/update/2' (Manager-Form) (Fixture 'ok.png' 'avatar')
    $av2 = Avatar 2
    Add-Result $g 'admin changes a manager avatar' ($r.Status -eq 302 -and $av2 -match $Managed -and (Test-Path "$Media\avatars\$av2")) "status $($r.Status)"

    $r = Send-Http $res1 '/media/avatar/4'
    Add-Result $g 'endpoint returns the stored bytes with the right type' ($r.Status -eq 200 -and $r.Type -eq 'image/png' -and (Same-Bytes $r.Bytes ([IO.File]::ReadAllBytes("$Media\avatars\$av4")))) "$($r.Status) $($r.Type)"
    Add-Result $g 'endpoint headers: nosniff, private no-store, no path' ($r.Headers['X-Content-Type-Options'] -eq 'nosniff' -and $r.Headers['Cache-Control'] -eq 'private, no-store' -and $r.Headers['Content-Disposition'] -eq 'inline' -and ($r.Headers.ToString()) -cnotmatch ('media[\\/]|' + $Repo.Substring(0, 2) + '[\\/]')) $r.Headers['Cache-Control']
    $pages = (Send-Http $res1 '/users/profile').Body -match '/media/avatar/4"' -and (Send-Http $mgrA '/dashboard').Body -match '/media/building/1' -and
             (Send-Http $mgrA '/dashboard').Body -match '/media/avatar/2"' -and (Send-Http $admin '/buildings/edit/1').Body -match '/media/building/1"' -and
             (Send-Http $admin '/managers/edit/2').Body -match '/media/avatar/2"'
    Add-Result $g 'pages link to the endpoint, never to a storage path' $pages

    # ------------------------------------------------------------------ invalid uploads
    $g = 'invalid'
    $stored = (Get-Stored) -join ';'
    $cases = @(
        @('empty.jpg', $null, 'empty file'), @('text.jpg', $null, 'text with an image extension'), @('script.jpg', $null, 'PHP text named .jpg'),
        @('script.php', $null, '.php file'), @('ok.jpg', 'photo.jpg.php', 'image bytes named .php'), @('ok.jpg', 'noextension', 'no extension'),
        @('vector.svg', $null, 'SVG'), @('vector.svg', 'vector.png', 'SVG named .png'), @('page.html', $null, 'HTML'), @('page.html', 'page.jpg', 'HTML named .jpg'),
        @('archive.zip', $null, 'archive'), @('archive.zip', 'archive.jpg', 'archive named .jpg'), @('image.gif', $null, 'GIF'), @('image.gif', 'image.jpg', 'GIF named .jpg'),
        @('wrongext.png', $null, 'JPEG named .png'), @('truncated.jpg', $null, 'truncated JPEG'), @('truncated.png', $null, 'truncated PNG'),
        @('ok.webp', $null, 'valid WebP (not supported any more)'), @('ok.webp', 'photo.jpg', 'valid WebP named .jpg'), @('ok.webp', 'photo.png', 'valid WebP named .png'),
        @('truncated.webp', $null, 'truncated WebP'), @('truncated.webp', 'cut.jpg', 'truncated WebP named .jpg'),
        @('corrupt.webp', $null, 'damaged WebP data'), @('corrupt.webp', 'damaged.jpg', 'damaged WebP data named .jpg'), @('header-only.jpg', $null, 'JPEG header only'), @('toolarge.jpg', $null, 'over 5 MiB'),
        @('toowide.png', $null, 'wider than 4096'), @('toomanypixels.png', $null, 'over 8,000,000 pixels'))
    foreach ($c in $cases) {
        $r = Send-Http $res1 '/users/profile' (Profile-Form 4) (Fixture $c[0] 'avatar' $c[1])
        $page = if ($r.Status -eq 302) { Flash-Of $res1 $r } else { $r.Body }
        Add-Result $g "rejected: $($c[2])" ($r.Status -eq 302 -and $page -match $FlashShown -and (Avatar 4) -eq $av4 -and ((Get-Stored) -join ';') -eq $stored -and $page -notmatch $PhpErr) "status $($r.Status)"
    }
    $r = Send-Http $res1 '/users/profile' @{ fullname = 'Changed Name'; phone = '0000000004' } (Fixture 'text.jpg' 'avatar')
    Add-Result $g 'a rejected file changes no other profile field' ((Val 'SELECT fullname FROM users WHERE id=4') -eq 'Demo Resident One')
    $r = Send-Http $res1 '/users/profile' (Profile-Form 4) @{ Field = 'avatar[]'; Name = 'a.jpg'; Path = "$Fix\ok.jpg" }
    Add-Result $g 'array-shaped upload field rejected' ($r.Status -eq 302 -and (Avatar 4) -eq $av4 -and ((Get-Stored) -join ';') -eq $stored) "status $($r.Status)"
    $r = Send-Http $admin '/buildings/edit/1' @{ name = 'Changed'; prefix = 'A'; address = 'changed'; total_floors = '9'; total_basements = '1' } (Fixture 'script.php' 'image')
    Add-Result $g 'bad building image: building and image unchanged' ((Val "SELECT CONCAT(name,'|',total_floors,'|',image) FROM buildings WHERE id=1") -eq "Demo Tower A|2|$second" -and ((Get-Stored) -join ';') -eq $stored)
    $r = Send-Http $admin '/managers/update/2' (Manager-Form) (Fixture 'vector.svg' 'avatar')
    Add-Result $g 'bad manager avatar: unchanged' ((Avatar 2) -eq $av2 -and ((Get-Stored) -join ';') -eq $stored)

    # ------------------------------------------------------------------ CSRF and HTTP method
    $g = 'csrf/method'
    $csv = Csv 'file_csv' "name,phone,email`r`nZZ Csrf,0000000901,zzcsrf@example.test`r`n"
    $rcsv = Csv 'file_excel' "name,phone,idcard,email,dob,gender`r`nZZ Csrf,0000000902,000000000902,,1990-01-01,Nam`r`n"
    $users = Val 'SELECT COUNT(*) FROM users'
    $targets = @(
        @($res1, '/users/profile', (Profile-Form 4), (Fixture 'ok.jpg' 'avatar'), 'profile avatar'),
        @($admin, '/buildings/edit/1', (Building-Form 1), (Fixture 'ok.jpg' 'image'), 'building image'),
        @($admin, '/managers/update/2', (Manager-Form), (Fixture 'ok.jpg' 'avatar'), 'manager avatar'),
        @($admin, '/managers/import/1', @{}, $csv, 'manager CSV'),
        @($admin, '/residents/import', @{ return_building = '1' }, $rcsv, 'resident CSV'))
    foreach ($t in $targets) {
        $r = Send-Http $t[0] $t[1] $t[2] $t[3] -NoToken
        $wrong = $t[2].Clone(); $wrong.csrf_token = 'f' * 64
        $r2 = Send-Http $t[0] $t[1] $wrong $t[3] -NoToken
        Add-Result $g "$($t[4]): missing or wrong CSRF token gives 403, nothing changes" ($r.Status -eq 403 -and $r2.Status -eq 403 -and (Avatar 4) -eq $av4 -and (Avatar 2) -eq $av2 -and (Building-Image 1) -eq $second -and ((Get-Stored) -join ';') -eq $stored -and (Val 'SELECT COUNT(*) FROM users') -eq $users) "$($r.Status)/$($r2.Status)"
    }
    foreach ($p in '/managers/update/2', '/managers/import/1', '/managers/import', '/residents/import') {
        $r = Send-Http $admin $p
        Add-Result $g "GET $p gives 405" ($r.Status -eq 405) "status $($r.Status)"
    }
    foreach ($t in @(@($res1, '/users/profile', (Profile-Form 4), 'avatar'), @($admin, '/buildings/edit/1', (Building-Form 1), 'image'))) {
        $r = Send-Http $t[0] $t[1] $t[2] (Fixture 'ok.jpg' $t[3]) 'PUT'
        Add-Result $g "PUT upload to $($t[1]) stores nothing" ((Avatar 4) -eq $av4 -and (Building-Image 1) -eq $second -and ((Get-Stored) -join ';') -eq $stored) "status $($r.Status)"
    }
    $r = Send-Http $res1 '/media/avatar/4' @{}
    Add-Result $g 'POST to the media endpoint gives 405' ($r.Status -eq 405) "status $($r.Status)"

    # the real forms carry the token (the requests above add it themselves)
    $forms = @(
        @($res1, '/users/profile', '/users/profile'), @($admin, '/buildings/edit/1', '/buildings/edit/1'), @($admin, '/managers/edit/2', '/managers/update/2'),
        @($admin, '/managers', '/managers/import'), @($admin, '/managers/assign/1', '/managers/import/1'),
        @($mgrA, '/residents/import_view?building_id=1', '/residents/import'),
        @($mgrA, '/residents/assign_manager/1', '/residents/import'))
    foreach ($f in $forms) {
        $page = (Send-Http $f[0] $f[1]).Body
        $form = [regex]::Match($page, '(?s)<form[^>]*action="' + [regex]::Escape("$Base$($f[2])") + '"[^>]*enctype.*?</form>').Value
        Add-Result $g "upload form on $($f[1]) sends the session token" ($form -and (Get-Token $form) -eq $f[0].Token) $f[2]
    }

    # ------------------------------------------------------------------ authorization
    $g = 'authz'
    $guest = New-Guest
    foreach ($t in @(@('/users/profile', (Profile-Form 4), 'avatar'), @('/buildings/edit/1', (Building-Form 1), 'image'), @('/managers/update/2', (Manager-Form), 'avatar'))) {
        $r = Send-Http $guest $t[0] $t[1] (Fixture 'ok.jpg' $t[2])
        Add-Result $g "guest cannot upload to $($t[0])" ($r.Status -eq 302 -and $r.Location -eq "$Base/users/login" -and ((Get-Stored) -join ';') -eq $stored) "status $($r.Status)"
    }
    foreach ($w in @(@($mgrA, 'manager A', '/buildings/edit/1', 'image'), @($mgrA, 'manager A', '/buildings/edit/2', 'image'),
                     @($mgrA, 'manager A', '/managers/update/3', 'avatar'), @($res1, 'resident', '/buildings/edit/1', 'image'),
                     @($res1, 'resident', '/managers/update/2', 'avatar'))) {
        $r = Send-Http $w[0] $w[2] (Building-Form 1) (Fixture 'ok.jpg' $w[3])
        Add-Result $g "$($w[1]) gets 403 on $($w[2])" ($r.Status -eq 403 -and ((Get-Stored) -join ';') -eq $stored -and (Building-Image 1) -eq $second) "status $($r.Status)"
    }
    $form = Profile-Form 4; $form.id = '5'; $form.user_id = '5'
    $r = Send-Http $res1 '/users/profile?id=5' $form (Fixture 'ok.jpg' 'avatar')
    $av4 = Avatar 4
    Add-Result $g 'a user id sent by the client cannot redirect an avatar change' ((Avatar 5) -eq 'default_user.png' -and $av4 -match '\.jpg$') (Avatar 5)

    $guest = New-Guest
    $matrix = @(
        @('/media/avatar/4', $res1, 200, 'owner'), @('/media/avatar/4', $admin, 200, 'admin'), @('/media/avatar/4', $res2, 403, 'another resident'),
        @('/media/avatar/4', $mgrA, 403, 'manager of the same tower'), @('/media/avatar/4', $mgrB, 403, 'other manager'),
        @('/media/avatar/2', $res1, 403, 'resident on a manager avatar'), @('/media/avatar/2', $mgrA, 200, 'own manager avatar'),
        @('/media/building/1', $admin, 200, 'admin'), @('/media/building/1', $mgrA, 200, 'manager of the tower'), @('/media/building/1', $mgrB, 403, 'manager of another tower'),
        @('/media/building/1', $res1, 200, 'resident of the tower'), @('/media/building/1', $res3, 403, 'resident of another tower'),
        @('/media/building/2', $mgrA, 403, 'manager A on tower B'), @('/media/building/2', $res3, 200, 'resident of tower B'), @('/media/building/2', $res1, 403, 'resident of tower A on B'),
        @('/media/avatar/999', $res1, 403, 'unknown account asked by a resident'), @('/media/avatar/999', $admin, 404, 'unknown account'),
        @('/media/building/999', $admin, 404, 'unknown building'), @('/media/avatar/abc', $admin, 404, 'non numeric id'), @('/media/avatar', $admin, 404, 'no id'),
        @('/media/nothing/1', $admin, 404, 'unknown action'), @('/media/send/avatars', $admin, 404, 'private method'))
    foreach ($m in $matrix) {
        $r = Send-Http $m[1] $m[0]
        $ok = $r.Status -eq $m[2] -and ($m[2] -eq 200 -or $r.Type -notlike 'image/*') -and ($m[2] -eq 200 -or $r.Body -notmatch $PhpErr)
        Add-Result $g "$($m[3]): $($m[0]) gives $($m[2])" $ok "status $($r.Status)"
    }
    foreach ($p in '/media/avatar/4', '/media/building/1') {
        $r = Send-Http $guest $p
        Add-Result $g "guest is sent to the login page for $p" ($r.Status -eq 302 -and $r.Location -eq "$Base/users/login" -and $r.Type -notlike 'image/*') "status $($r.Status)"
    }
    Invoke-TestSql 'UPDATE users SET must_change_password=1 WHERE id=5' 'apartment_test'
    $r = Send-Http $res2 '/users/profile' (Profile-Form 5) (Fixture 'ok.jpg' 'avatar')
    $r2 = Send-Http $res2 '/media/building/1'
    Add-Result $g 'pending forced password change: no upload and no media' ($r.Location -eq "$Base/users/change_password" -and $r2.Location -eq "$Base/users/change_password" -and (Avatar 5) -eq 'default_user.png') "$($r.Status)/$($r2.Status)"
    Invoke-TestSql 'UPDATE users SET must_change_password=0 WHERE id=5' 'apartment_test'

    # ------------------------------------------------------------------ storage and old upload folders
    $g = 'storage'
    foreach ($p in "/.local/media/avatars/$av4", "/media/avatars/$av4", "/%2e%2e/.local/media/avatars/$av4", "/public/%2e%2e/%2e%2e/.local/media/avatars/$av4",
                   "/media/avatar/..%2f..%2f.local%2fmedia%2favatars%2f$av4", "/?url=media/avatar/../../.local/media/avatars/$av4") {
        $r = Send-Http $admin $p
        Add-Result $g "no direct or traversal access: $($p -replace $av4, '<name>')" ($r.Type -notlike 'image/*') "status $($r.Status)"
    }
    foreach ($d in $OldDirs) { if (-not (Test-Path "$d\.htaccess")) { throw "missing $d\.htaccess" } }
    foreach ($d in "$Repo\app\images\avatars", "$Repo\app\public\uploads\buildings", "$Repo\app\public\images\avatars") {
        New-Item -ItemType Directory -Force $d | Out-Null   # a fresh clone has no old upload folders
        foreach ($n in 'zzfx_old.jpg', 'zzfx_old.php') {
            Copy-Item "$Fix\$(if ($n -like '*.php') { 'script.php' } else { 'ok.jpg' })" "$d\$n"
            $legacy += "$d\$n"
        }
    }
    foreach ($u in 'images/avatars/zzfx_old.jpg', 'images/avatars/zzfx_old.php', 'IMAGES/AVATARS/zzfx_old.jpg', 'public/uploads/buildings/zzfx_old.jpg',
                   'public/uploads/buildings/zzfx_old.php', 'public/images/avatars/zzfx_old.jpg', 'public/images/avatars/zzfx_old.php', 'public/images/avatars/zzfx_old.php/x',
                   'images/', 'images/avatars/', 'public/uploads/', 'public/uploads/buildings/', 'public/images/avatars/') {
        $r = Send-Http $admin "/$u"
        Add-Result $g "old folder or listing refused: $u" ($r.Status -eq 403 -and $r.Body -notmatch 'ZZ-APPENDED|Index of|JFIF') "status $($r.Status)"
    }
    foreach ($u in 'public/css/', 'public/', 'public/images/') {
        $r = Send-Http $admin "/$u"
        Add-Result $g "no directory listing: $u" ($r.Status -in 403, 404 -and $r.Body -notmatch 'Index of|style\.css|\.png') "status $($r.Status)"
    }
    $real = @(Get-ChildItem $OldDirs -Recurse -File -Force | Where-Object { $_.Name -notmatch '^(\.htaccess|default_user\.png|zzfx.*)$' })
    $blocked = @($real | Where-Object { (Send-Http $admin ('/' + [Uri]::EscapeUriString($_.FullName.Substring("$Repo\app\".Length).Replace('\', '/'))) $null $null 'HEAD').Status -eq 403 }).Count
    Add-Result $g 'every existing old user image is refused (HEAD only)' ($blocked -eq $real.Count) "$blocked of $($real.Count)"
    $r = Send-Http $guest '/public/images/avatars/default_user.png'
    $r2 = Send-Http $guest '/public/images/building_placeholder.png'
    Add-Result $g 'placeholders stay public' ($r.Status -eq 200 -and $r2.Status -eq 200)

    foreach ($name in 'avatar_4_1767000000.jpg', 'zzfx_old.jpg', '../../config.php', 'default_user.png', ('0' * 32 + '.jpg')) {
        Invoke-TestSql "UPDATE users SET avatar='$name' WHERE id=4" 'apartment_test'
        $r = Send-Http $res1 '/media/avatar/4'
        $shown = (Send-Http $res1 '/users/profile').Body
        $ok = $r.Status -eq 404 -and ($name -match '^0{32}' -or ($shown -notmatch '/media/avatar/4"' -and $shown -match 'default_user\.png'))
        Add-Result $g "database value '$name' serves nothing" $ok "status $($r.Status)"
    }
    Invoke-TestSql "UPDATE users SET avatar='$av4' WHERE id=4" 'apartment_test'

    # ------------------------------------------------------------------ consistency
    $g = 'consistency'
    Invoke-TestSql "CREATE TRIGGER zz_fail_building BEFORE UPDATE ON buildings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test failure'" 'apartment_test'
    Invoke-TestSql "CREATE TRIGGER zz_fail_user BEFORE UPDATE ON users FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test failure'" 'apartment_test'
    $stored = (Get-Stored) -join ';'
    $r = Send-Http $admin '/buildings/edit/1' (Building-Form 1) (Fixture 'ok.jpg' 'image')
    Add-Result $g 'building update fails: old image kept, no orphan file' ($r.Status -eq 302 -and (Building-Image 1) -eq $second -and ((Get-Stored) -join ';') -eq $stored) "status $($r.Status)"
    $r = Send-Http $res1 '/users/profile' (Profile-Form 4) (Fixture 'ok.png' 'avatar')
    Add-Result $g 'profile update fails: old avatar kept, no orphan file' ((Avatar 4) -eq $av4 -and ((Get-Stored) -join ';') -eq $stored) "status $($r.Status)"
    $r = Send-Http $admin '/managers/update/2' (Manager-Form) (Fixture 'ok.jpg' 'avatar')
    Add-Result $g 'manager update fails: old avatar kept, no orphan file' ((Avatar 2) -eq $av2 -and ((Get-Stored) -join ';') -eq $stored) "status $($r.Status)"
    Invoke-TestSql 'DROP TRIGGER zz_fail_building; DROP TRIGGER zz_fail_user' 'apartment_test'
    $form = Manager-Form; $form.email = 'manager.b@example.test'
    $r = Send-Http $admin '/managers/update/2' $form (Fixture 'ok.jpg' 'avatar')
    Add-Result $g 'duplicate e-mail with a new avatar: nothing stored' ((Avatar 2) -eq $av2 -and ((Get-Stored) -join ';') -eq $stored)

    Invoke-TestSql "UPDATE users SET avatar='$av2' WHERE id=3" 'apartment_test'
    $r = Send-Http $admin '/managers/update/2' (Manager-Form) (Fixture 'ok.jpg' 'avatar')
    Add-Result $g 'a file still used by another row is not removed' ((Avatar 2) -ne $av2 -and (Test-Path "$Media\avatars\$av2") -and (Avatar 3) -eq $av2)
    Invoke-TestSql "UPDATE users SET avatar='zzfx_old.jpg' WHERE id=3" 'apartment_test'
    $r = Send-Http $admin '/managers/update/3' @{ fullname = 'Demo Manager B'; phone = '0000000003'; email = 'manager.b@example.test'; 'buildings[]' = '2' } (Fixture 'ok.jpg' 'avatar')
    Add-Result $g 'replacing an old-style value never deletes the old file' ((Avatar 3) -match $Managed -and (Test-Path "$Repo\app\images\avatars\zzfx_old.jpg") -and (Test-Path "$Repo\app\public\images\avatars\zzfx_old.jpg"))

    $av3 = Avatar 3
    $r = Send-Http $admin '/managers/delete/3' @{}
    Add-Result $g 'deleting a manager removes the own stored avatar only' ((Val 'SELECT COUNT(*) FROM users WHERE id=3') -eq '0' -and -not (Test-Path "$Media\avatars\$av3") -and (Test-Path "$Media\avatars\$av4"))
    Invoke-TestSql "INSERT INTO buildings (id,name,address,total_floors) VALUES (900,'ZZ Temp','x',1)" 'apartment_test'
    $r = Send-Http $admin '/buildings/edit/900' @{ name = 'ZZ Temp'; prefix = 'Z'; address = 'x'; total_floors = '1'; total_basements = '0' } (Fixture 'ok.jpg' 'image')
    $temp = Building-Image 900
    $r = Send-Http $admin '/buildings/delete/900' @{}
    Add-Result $g 'deleting a building removes its stored image' ($temp -match $Managed -and -not (Test-Path "$Media\buildings\$temp") -and (Test-Path "$Media\buildings\$second")) $temp

    # ------------------------------------------------------------------ CSV
    $g = 'csv'
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
    $admin = New-User 'admin@example.test'; $mgrA = New-User 'manager.a@example.test'; $res1 = New-User 'resident1@example.test'
    $ten = 'H' + [char]0x1ECD + ' v' + [char]0x00E0 + ' T' + [char]0x00EA + 'n'
    $dt = 'S' + [char]0x1ED1 + ' ' + [char]0x0111 + 'i' + [char]0x1EC7 + 'n tho' + [char]0x1EA1 + 'i'
    $r = Send-Http $admin '/managers/import/1' @{} (Csv 'file_csv' "$([char]0xFEFF)$ten;$dt;Email`r`nZZ Mgr One;912000911;zz.m1@example.test`r`n")
    Add-Result $g 'manager import: BOM, Vietnamese header, semicolon, restored leading zero' ($r.Status -eq 200 -and (Val "SELECT CONCAT(u.role,'|',bm.building_id) FROM users u JOIN building_managers bm ON bm.manager_id=u.id WHERE u.phone='0912000911'") -eq 'manager|1') "status $($r.Status)"
    $r = Send-Http $mgrA '/residents/import' @{ return_building = '1' } (Csv 'file_excel' "name,phone,idcard,email,dob,gender`r`nZZ Res One,0000000912,000000000912,,1990-05-05,Nam`r`n")
    Add-Result $g 'resident import by the manager of the tower' ((Val "SELECT COUNT(*) FROM residents r JOIN resident_building rb ON rb.resident_id=r.id WHERE r.phone='0000000912' AND rb.building_id=1") -eq '1') "status $($r.Status)"
    $sample = Send-Http $admin '/residents/download_sample'
    $r = Send-Http $admin '/residents/import' @{ return_building = '1' } @{ Field = 'file_excel'; Name = 'sample.csv'; Bytes = $sample.Bytes }
    Add-Result $g 'the downloadable sample file imports' ((Val "SELECT COUNT(*) FROM residents WHERE phone='0000000099'") -eq '1')
    $strict = New-Object Text.UTF8Encoding $false, $true
    Add-Result $g 'the sample file is UTF-8 with BOM' ($sample.Bytes[0] -eq 0xEF -and $sample.Bytes[1] -eq 0xBB -and $sample.Bytes[2] -eq 0xBF -and $strict.GetString($sample.Bytes).Length -gt 0)
    # the column names the manager import page tells the user to use
    $short = 'T' + [char]0x00EA + 'n,S' + [char]0x0110 + 'T,Email'
    $r = Send-Http $admin '/managers/import/1' @{} (Csv 'file_csv' "$short`r`nZZ Mgr Short,0912000922,zz.m2@example.test`r`n")
    Add-Result $g 'manager import with the header shown on the page' ((Val "SELECT COUNT(*) FROM users WHERE phone='0912000922'") -eq '1') "status $($r.Status)"

    $count = Val "SELECT CONCAT((SELECT COUNT(*) FROM users),'|',(SELECT COUNT(*) FROM residents))"
    $good = "ZZ Bad,0000000913,000000000913,,1990-01-01,Nam"
    $header = 'name,phone,idcard,email,dob,gender'
    $big = "$header`r`n$good`r`n" + ((('x' * 1000) + "`r`n") * 1100)
    $manyRows = "$header`r`n" + ((0..200 | ForEach-Object { "ZZ Many,$('00001{0:d5}' -f $_),,,,Nam" }) -join "`r`n")
    $badFiles = @(
        @((Csv 'file_excel' "a,b,c,d`r`n$good`r`n"), 'wrong header'),
        @((Csv 'file_excel' "$good`r`n"), 'no header'),
        @((Csv 'file_excel' "$header`r`n"), 'no data row'),
        @((Csv 'file_excel' ''), 'empty file'),
        @((Csv 'file_excel' "$header`r`n$good`r`n" 'list.txt'), 'not .csv'),
        @((Csv 'file_excel' '<!DOCTYPE html><html><body>x</body></html>'), 'HTML named .csv'),
        @(@{ Field = 'file_excel'; Name = 'p.csv'; Path = "$Fix\ok.png" }, 'image named .csv'),
        @(@{ Field = 'file_excel'; Name = 'l.csv'; Bytes = [Text.Encoding]::GetEncoding(28591).GetBytes("$header`r`nZZ Bad$([char]0xE9),0000000913,000000000913,,1990-01-01,Nam`r`n") }, 'not UTF-8'),
        @((Csv 'file_excel' $big), 'over 1 MiB'),
        @((Csv 'file_excel' $manyRows), 'over 200 rows'))
    foreach ($b in $badFiles) {
        $r = Send-Http $admin '/residents/import' @{ return_building = '1' } $b[0]
        $page = if ($r.Status -eq 302) { Flash-Of $admin $r } else { $r.Body }
        Add-Result $g "whole file refused: $($b[1])" ($r.Status -eq 302 -and (Val "SELECT CONCAT((SELECT COUNT(*) FROM users),'|',(SELECT COUNT(*) FROM residents))") -eq $count -and $page -match $FlashShown -and $page -notmatch $PhpErr) "status $($r.Status)"
    }
    $r = Send-Http $admin '/managers/import/1' @{} (Csv 'file_csv' "phone,name,email`r`n0000000914,ZZ,zz914@example.test`r`n")
    Add-Result $g 'manager import with a wrong header creates nothing' ($r.Status -eq 302 -and (Val "SELECT COUNT(*) FROM users WHERE phone='0000000914'") -eq '0')

    $rows = "$header`r`n=SUM(A1),0000000915,,,1990-01-01,Nam`r`n<b>ZZ</b>,0000000916,,,1990-01-01,Nam`r`nZZ Phone,09abc00917,,,1990-01-01,Nam`r`nZZ Short,123,,,1990-01-01,Nam`r`nZZ Date,0000000918,,,31/12/1990,Nam`r`nZZ Gender,0000000919,,,1990-01-01,xyz`r`nZZ Extra,0000000920,,,1990-01-01,Nam,more`r`nZZ Good,0000000921,000000000921,,1990-01-01,Nam`r`n"
    $r = Send-Http $admin '/residents/import' @{ return_building = '1' } (Csv 'file_excel' $rows)
    Add-Result $g 'invalid rows are skipped one by one, the valid row is created' ((Val "SELECT GROUP_CONCAT(phone ORDER BY phone) FROM residents WHERE phone BETWEEN '0000000915' AND '0000000922'") -eq '0000000921') (Val "SELECT GROUP_CONCAT(phone) FROM residents WHERE phone BETWEEN '0000000915' AND '0000000922'")

    $rows = "$header`r`nA,0000000931,000000000931,dup@example.test,1990-01-01,Nam`r`nB,0000000932,000000000932,DUP@example.test,1990-01-01,Nam`r`nC,0000000931,000000000933,c931@example.test,1990-01-01,Nam`r`nD,0000000001,000000000934,d931@example.test,1990-01-01,Nam`r`n"
    $r = Send-Http $admin '/residents/import' @{ return_building = '1' } (Csv 'file_excel' $rows)
    Add-Result $g 'duplicate e-mail (any case) and phone create one account only' ((Val "SELECT GROUP_CONCAT(phone) FROM users WHERE email IN ('dup@example.test','c931@example.test','d931@example.test')") -eq '0000000931')

    Invoke-TestSql "CREATE TRIGGER zz_fail_resident BEFORE INSERT ON residents FOR EACH ROW SET NEW.id_card = IF(NEW.phone = '0000000941', (SELECT 1 UNION SELECT 2), NEW.id_card)" 'apartment_test'
    $rows = "$header`r`nZZ Fail,0000000941,000000000941,f941@example.test,1990-01-01,Nam`r`nZZ Next,0000000942,000000000942,f942@example.test,1990-01-01,Nam`r`n"
    $r = Send-Http $admin '/residents/import' @{ return_building = '1' } (Csv 'file_excel' $rows)
    Add-Result $g 'a failing row is rolled back completely, the next one is created' ((Val "SELECT COUNT(*) FROM users WHERE phone='0000000941'") -eq '0' -and (Val "SELECT COUNT(*) FROM users u JOIN residents r ON r.user_id=u.id WHERE u.phone='0000000942'") -eq '1')
    Invoke-TestSql 'DROP TRIGGER zz_fail_resident' 'apartment_test'

    $csv = Csv 'file_excel' "$header`r`nZZ Deny,0000000951,000000000951,,1990-01-01,Nam`r`n"
    $mcsv = Csv 'file_csv' "name,phone,email`r`nZZ Deny,0000000952,zz952@example.test`r`n"
    $count = Val 'SELECT COUNT(*) FROM users'
    $guest = New-Guest
    foreach ($t in @(@($guest, '/residents/import', @{ return_building = '1' }, $csv, 302, 'guest'), @($res1, '/residents/import', @{ return_building = '1' }, $csv, 403, 'resident'),
                     @($mgrA, '/residents/import', @{ return_building = '2' }, $csv, 403, 'manager into another tower'), @($mgrA, '/managers/import/1', @{}, $mcsv, 403, 'manager on staff import'),
                     @($res1, '/managers/import', @{}, $mcsv, 403, 'resident on staff import'), @($guest, '/managers/import', @{}, $mcsv, 302, 'guest on staff import'))) {
        $r = Send-Http $t[0] $t[1] $t[2] $t[3]
        Add-Result $g "import denied: $($t[5])" ($r.Status -eq $t[4] -and (Val 'SELECT COUNT(*) FROM users') -eq $count) "status $($r.Status)"
    }
    Add-Result $g 'no CSV file is kept in the web root or the media storage' (@(Get-ChildItem "$Repo\app", $Media -Recurse -File -Filter *.csv).Count -eq 0)

    # ------------------------------------------------------------------ PHP settings and request limits
    $g = 'limits'
    $probe = "$Repo\app\public\zz_probe_$([Guid]::NewGuid().ToString('N')).php"
    try {
        Set-Content $probe '<?php foreach (["display_errors","display_startup_errors","log_errors","upload_max_filesize","post_max_size","zend.exception_ignore_args"] as $k) echo "$k=", ini_get($k), ";";' -Encoding Ascii
        $ini = (Send-Http (New-Guest) "/public/$(Split-Path -Leaf $probe)").Body
    } finally { Remove-Item $probe -Force }
    Add-Result $g 'effective settings under Apache' ($ini -eq 'display_errors=0;display_startup_errors=0;log_errors=1;upload_max_filesize=5M;post_max_size=8M;zend.exception_ignore_args=1;') $ini

    $stored = (Get-Stored) -join ';'
    $av4 = Avatar 4
    foreach ($size in 9, 17) {
        $big = @{ Field = 'avatar'; Name = 'big.jpg'; Bytes = (New-Object byte[] ($size * 1MB)) }
        $status = 0; $body = ''
        try { $r = Send-Http $res1 '/users/profile' (Profile-Form 4) $big; $status = $r.Status; $body = $r.Body }
        catch { $body = $_.Exception.Message }
        Add-Result $g "$size MiB request gives 413, not a CSRF or application error" ($status -eq 413 -and $body -notmatch 'CSRF' -and $body -notmatch $PhpErr -and (Avatar 4) -eq $av4 -and ((Get-Stored) -join ';') -eq $stored) "status $status"
    }
    $r = Send-Http $guest '/users/login' @{ email = ('x' * (9MB)); password = 'x' }
    Add-Result $g 'oversized form without a file also gives 413' ($r.Status -eq 413) "status $($r.Status)"
    $req = [Net.HttpWebRequest]::Create("$Base/users/profile"); $req.Proxy = $null; $req.AllowAutoRedirect = $false; $req.CookieContainer = $res1.Jar
    $req.Method = 'POST'; $req.SendChunked = $true; $req.ContentType = 'application/x-www-form-urlencoded'
    $s = $req.GetRequestStream(); $b = $Utf8.GetBytes('a=1'); $s.Write($b, 0, $b.Length); $s.Close()
    try { $res = $req.GetResponse() } catch [Net.WebException] { $res = $_.Exception.Response }
    Add-Result $g 'a chunked POST without a length gives 411' ([int]$res.StatusCode -eq 411) "status $([int]$res.StatusCode)"
    $res.Close()

    # ------------------------------------------------------------------ file names
    $g = 'names'
    foreach ($c in @(@("a$([char]1).jpg", $false, 'control character'), @("a$([char]9)b.jpg", $false, 'tab'), @("a$([char]127).jpg", $false, 'DEL character'),
                     @('photo.jpg.', $false, 'trailing dot'), @('CON.jpg', $true, 'reserved device name'), @('a<b>|c?.jpg', $true, 'characters Windows forbids'),
                     @('a.jpg::$DATA', $false, 'NTFS stream suffix'), @('..\..\..\zz_escape.jpg', $true, 'backslash path'), @('../../zz_escape.jpg', $true, 'slash path'),
                     @((('n' * 300) + '.jpg'), $true, 'very long name'))) {
        $before = Avatar 4
        $r = Send-Http $res1 '/users/profile' (Profile-Form 4) @{ Field = 'avatar'; Name = $c[0]; Path = "$Fix\ok.jpg" }
        $after = Avatar 4
        if ($c[1]) { $ok = $after -match $Managed -and $after -ne $before -and (Test-Path "$Media\avatars\$after") }
        else { $ok = $after -eq $before }
        Add-Result $g "$(if ($c[1]) { 'stored under a random name' } else { 'rejected' }): $($c[2])" ($ok -and $r.Status -eq 302) "status $($r.Status)"
    }
    Add-Result $g 'no file name from the client reached the disk' (@(Get-ChildItem "$Repo\app", "$Repo\.local" -Recurse -File -Force | Where-Object Name -match 'zz_escape|^CON\.|nnnnnnnn').Count -eq 0)
    $av4 = Avatar 4

    # ------------------------------------------------------------------ pages with forms stay reachable
    $g = 'forms'
    foreach ($p in @(@($res1, '/users/profile'), @($admin, '/buildings/add'), @($admin, '/buildings/edit/1'), @($admin, '/managers'), @($admin, '/managers/add'),
                     @($admin, '/managers/edit/2'), @($admin, '/managers/assign/1'), @($admin, '/residents/import_view?building_id=1'),
                     @($mgrA, '/residents/import_view?building_id=1'), @($mgrA, '/residents/assign_manager/1'), @($mgrA, '/residents/add?building_id=1'))) {
        $r = Send-Http $p[0] $p[1]
        Add-Result $g "GET $($p[1]) still shows the page" ($r.Status -eq 200 -and $r.Body -notmatch $PhpErr) "status $($r.Status)"
    }
    $inputs = @((Send-Http $res1 '/users/profile').Body, (Send-Http $admin '/buildings/edit/1').Body, (Send-Http $admin '/managers/edit/2').Body) -join ''
    Add-Result $g 'image inputs offer JPEG and PNG only' (([regex]::Matches($inputs, 'accept="\.jpg,\.jpeg,\.png"')).Count -eq 3 -and $inputs -notmatch 'webp|WebP')

    # ------------------------------------------------------------------ storage failures through HTTP
    $g = 'failures'
    $ini = "$Repo\.local\media.ini"
    $alt = "$Repo\.runtime\media-alt"
    if (Test-Path $alt) { Remove-Item $alt -Recurse -Force }
    New-Item -ItemType Directory -Force "$alt\denied" | Out-Null
    Set-Content "$alt\a-file" 'not a directory' -Encoding Ascii
    function Use-Root($Path) { [IO.File]::WriteAllText($ini, "root=`"$($Path.Replace('\', '/'))`"`r`n") }
    try {
        $db = Val 'SELECT CONCAT(avatar,''|'',fullname) FROM users WHERE id=4'
        Use-Root "$alt\a-file"
        $r = Send-Http $res1 '/users/profile' @{ fullname = 'Changed'; phone = '0000000004' } (Fixture 'ok.jpg' 'avatar')
        Add-Result $g 'storage path unusable: message, database unchanged' ($r.Status -eq 302 -and (Val 'SELECT CONCAT(avatar,''|'',fullname) FROM users WHERE id=4') -eq $db -and (Flash-Of $res1 $r) -notmatch $PhpErr) "status $($r.Status)"
        $r = Send-Http $res1 '/media/avatar/4'
        Add-Result $g 'storage path unusable: the endpoint answers 404 without details' ($r.Status -eq 404 -and $r.Body -notmatch $PhpErr) "status $($r.Status)"

        # deny writing on a throwaway directory of this test only
        $me = [Security.Principal.WindowsIdentity]::GetCurrent().Name
        New-Item -ItemType Directory -Force "$alt\denied\avatars" | Out-Null
        icacls "$alt\denied\avatars" /deny "${me}:(WD,AD)" | Out-Null
        try {
            Use-Root "$alt\denied"
            $r = Send-Http $res1 '/users/profile' @{ fullname = 'Changed'; phone = '0000000004' } (Fixture 'ok.jpg' 'avatar')
            Add-Result $g 'storage not writable: message, database unchanged, no file' ($r.Status -eq 302 -and (Val 'SELECT CONCAT(avatar,''|'',fullname) FROM users WHERE id=4') -eq $db -and @(Get-ChildItem "$alt\denied\avatars" -File).Count -eq 0 -and (Flash-Of $res1 $r) -notmatch $PhpErr) "status $($r.Status)"
        } finally { icacls "$alt\denied\avatars" /remove:d $me | Out-Null }

        Use-Root "$alt\new\media"
        Invoke-TestSql "UPDATE users SET avatar='$('0' * 32).jpg' WHERE id=4" 'apartment_test'
        $r = Send-Http $res1 '/users/profile' (Profile-Form 4) (Fixture 'ok.jpg' 'avatar')
        $new = Avatar 4
        Add-Result $g 'missing storage path is created; replacing a missing file works' ($r.Status -eq 302 -and $new -match $Managed -and (Test-Path "$alt\new\media\avatars\$new")) "status $($r.Status)"

        # -------------------------------------------------------------- consistency check script
        $g = 'orphan check'
        $root = "$alt\check"
        Use-Root $root
        & "$PSScriptRoot\seed-db.ps1" | Out-Null
        Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
        $admin = New-User 'admin@example.test'; $res1 = New-User 'resident1@example.test'
        $null = Send-Http $res1 '/users/profile' (Profile-Form 4) (Fixture 'ok.png' 'avatar')
        $null = Send-Http $admin '/buildings/edit/1' (Building-Form 1) (Fixture 'ok.jpg' 'image')
        $av = Avatar 4; $img = Building-Image 1
        function Run-Check { $out = & $Php "$PSScriptRoot\check-media-storage.php"; [pscustomobject]@{ Code = $LASTEXITCODE; Text = ($out -join "`n") } }
        function Get-State { ((Get-ChildItem $root -Recurse -File | Sort-Object FullName | ForEach-Object { $_.FullName + (Get-FileHash $_.FullName).Hash }) -join ';') + (Invoke-TestSql 'CHECKSUM TABLE users, buildings' 'apartment_test') }
        $c = Run-Check
        Add-Result $g 'consistent storage: exit 0, no findings' ($c.Code -eq 0 -and $c.Text -match 'findings: 0') $c.Text

        # -------------------------------------------------------------- backup and restore
        $g = 'backup'
        $backup = "$alt\backup"; $restored = "$alt\restored"
        New-Item -ItemType Directory -Force $backup | Out-Null
        & "$MysqlBin\mysqldump.exe" "--defaults-file=$RootCnf" --default-character-set=utf8mb4 --single-transaction "--result-file=$backup\db.sql" apartment_test
        $dumped = $LASTEXITCODE
        Copy-Item $root "$backup\media" -Recurse
        $served = (Send-Http $res1 '/media/avatar/4').Bytes
        Add-Result $g 'database dump and media copy taken together' ($dumped -eq 0 -and (Test-Path "$backup\media\avatars\$av") -and (Test-Path "$backup\media\buildings\$img"))
        & "$PSScriptRoot\seed-db.ps1" | Out-Null
        Invoke-TestSqlFile "$backup\db.sql" 'apartment_test' | Out-Null
        Copy-Item "$backup\media" $restored -Recurse # into a new directory, nothing is overwritten
        Use-Root $restored
        $admin = New-User 'admin@example.test'; $res1 = New-User 'resident1@example.test'
        $r = Send-Http $res1 '/media/avatar/4'
        $c = Run-Check
        Add-Result $g 'restored database and media: references intact, identical bytes served' ((Avatar 4) -eq $av -and (Building-Image 1) -eq $img -and $r.Status -eq 200 -and (Same-Bytes $r.Bytes $served) -and $c.Code -eq 0) $c.Text

        # -------------------------------------------------------------- findings are reported, never repaired
        $g = 'orphan check'
        Use-Root $root
        $stray = '1' * 32 + '.jpg'
        Copy-Item "$Fix\ok.jpg" "$root\avatars\$stray"
        Set-Content "$root\buildings\notes.txt" 'foreign' -Encoding Ascii
        Remove-Item "$root\buildings\$img"
        Invoke-TestSql "UPDATE users SET avatar='avatar_2_1.jpg' WHERE id=2" 'apartment_test'
        $state = Get-State
        $c = Run-Check
        Add-Result $g 'unreferenced file reported' ($c.Code -eq 1 -and $c.Text -match "UNREFERENCED FILE avatars/$stray") $c.Text
        Add-Result $g 'missing referenced file reported' ($c.Text -match "MISSING FILE\s+buildings id=1 -> buildings/$img")
        Add-Result $g 'foreign entry counted without its name, old reference listed' ($c.Text -match 'UNEXPECTED\s+1 entries in buildings/' -and $c.Text -notmatch 'notes\.txt' -and $c.Text -match 'OLD REFERENCES\s+1: users id=2')
        Add-Result $g 'the check changes neither files nor database' ((Get-State) -eq $state)
    } finally {
        if (Test-Path $ini) { Remove-Item $ini -Force }
        if (Test-Path $alt) { Remove-Item $alt -Recurse -Force }
    }
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    # ------------------------------------------------------------------ CLI: containment and parser
    $g = 'helpers'
    $work = "$Repo\.runtime\media-test"
    if (Test-Path "$work\root\avatars") { cmd /c rmdir "$work\root\avatars" 2>$null | Out-Null }
    if (Test-Path $work) { Remove-Item $work -Recurse -Force }
    New-Item -ItemType Directory -Force "$work\root", "$work\elsewhere" | Out-Null
    $lines = @()
    foreach ($case in 'storage', 'webroot', 'relative') { $lines += & $Php "$PSScriptRoot\test-media-storage.php" $work $case }
    Remove-Item "$work\root\avatars" -Recurse -Force
    Set-Content "$work\elsewhere\$('a' * 32).jpg" 'outside' -NoNewline -Encoding Ascii
    cmd /c mklink /J "$work\root\avatars" "$work\elsewhere" | Out-Null
    $lines += & $Php "$PSScriptRoot\test-media-storage.php" $work 'junction'
    cmd /c rmdir "$work\root\avatars" | Out-Null
    $lines += & $Php "$PSScriptRoot\test-media-storage.php" $work 'failures'
    Remove-Item $work -Recurse -Force
    foreach ($l in $lines) {
        $p = $l -split '\|', 2
        if ($p[0] -eq 'BLOCKED') { $Results.Add([pscustomobject]@{ Group = $g; Test = $p[1]; Result = 'BLOCKED'; Detail = '' }) }
        else { Add-Result $g $p[1] ($p[0] -eq 'PASS') $l }
    }
    Add-Result $g 'CLI harness ran all checks' ($lines.Count -ge 30) "$($lines.Count) lines"
}
finally {
    foreach ($t in $triggers) { Invoke-TestSql "DROP TRIGGER IF EXISTS $t" 'apartment_test' }
    foreach ($f in $legacy) { if (Test-Path $f) { Remove-Item $f -Force } }
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Get-Stored | Where-Object { $storedBefore -notcontains $_ } | ForEach-Object { Remove-Item $_ -Force }
    if (Test-Path $Fix) { Remove-Item $Fix -Recurse -Force }
}

$g = 'environment'
Add-Result $g 'old user images are byte for byte unchanged' ((Get-OldFiles) -eq $oldBefore)
Add-Result $g 'no upload temporary file left behind' (@(Get-ChildItem "$Repo\.runtime\tmp" -File).Count -le $tmpBefore)
$new = if (Test-Path $log) { @(Get-Content $log | Select-Object -Skip $logBefore) } else { @() }
$noise = @($new | Where-Object { $_ -match 'PHP (Fatal|Parse|Warning|Notice|Deprecated)' -and $_ -notmatch 'POST Content-Length of \d+ bytes exceeds' })
Add-Result $g 'the WebP fixtures never reached a decoder' (@($new | Where-Object { $_ -match 'gd-webp|imagecreatefromwebp' }).Count -eq 0)
Add-Result $g 'no PHP error or warning logged' ($noise.Count -eq 0) ($noise | Select-Object -First 3)

$Results | Export-Csv "$Repo\.runtime\logs\upload-security-results.csv" -NoTypeInformation -Encoding UTF8
$failed = @($Results | Where-Object Result -eq 'FAIL')
if ($failed) { $failed | Format-Table Group, Test, Detail -Wrap | Out-String -Width 220 }
$Results | Group-Object Group | ForEach-Object { "{0,-14} PASS={1} FAIL={2}" -f $_.Name, @($_.Group | Where-Object Result -eq 'PASS').Count, @($_.Group | Where-Object Result -eq 'FAIL').Count }
$blocked = @($Results | Where-Object Result -eq 'BLOCKED')
$blocked | ForEach-Object { "BLOCKED: $($_.Test)" }
"TOTAL PASS=$($Results.Count - $failed.Count - $blocked.Count) FAIL=$($failed.Count) BLOCKED=$($blocked.Count) of $($Results.Count)"
if ($failed) { exit 1 }
