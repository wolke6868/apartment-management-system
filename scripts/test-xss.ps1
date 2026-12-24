# XSS output tests against the LOCAL test site and the TEST database only.
# It reloads the fake demo data before and after the run, so no marker stays in the database.
# Markers are inert: an unknown element and an unknown attribute, no script that does anything.
# Stored and reflected output is checked in the raw response; DOM rendering is checked by
# test-browser-security.ps1.
. "$PSScriptRoot\http-test-common.ps1"

# Vietnamese text built from code points (this file stays ASCII): "Nguyen Duc O" with diacritics.
$Vi = "Nguy$([char]0x1EC5)n $([char]0x0110)$([char]0x1EE9)c $([char]0x1EDE)"
# Breaks out of HTML text, a double or single quoted attribute, a script block and a template literal.
$M = "<zzx>`" zzattr=`"1' ``" + '${1}</script>'
$Name = "$Vi & $M"
$Short = '<zzx>"''&'          # for columns of 20 characters

function ConvertTo-SqlText([string]$s) { "'" + $s.Replace('\', '\\').Replace("'", "''") + "'" }

# What must never appear in a page: the marker as markup, or out of its attribute / script context.
$Raw = '<zzx|"\s+zzattr="1|`\$\{1\}</script>'

function Test-Output([string]$Group, [string]$Case, $Response, [string]$Must = '', [switch]$Marker) {
    $why = @()
    if ($Response.Status -ne 200) { $why += "status $($Response.Status)" }
    if ($Response.Body -match $Raw) {
        $at = $Response.Body.IndexOf($Matches[0])
        $why += "unescaped: $($Response.Body.Substring([Math]::Max(0, $at - 80), [Math]::Min(160, $Response.Body.Length - [Math]::Max(0, $at - 80))) -replace '\s+', ' ')"
    }
    if ($Response.Body -match '&amp;(lt|quot|#039|amp);') { $why += "double encoded: $($Matches[0])" }
    if ($Marker -and $Response.Body -notmatch '&lt;zzx|\\u003Czzx') { $why += 'marker not shown (fixture not on this page?)' }
    if ($Must -and -not $Response.Body.Contains($Must)) { $why += "missing: $Must" }
    Add-Result $Group $Case ($why.Count -eq 0) ($why -join '; ')
}

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $month = Get-Date -Format 'yyyy-MM'
    $n = ConvertTo-SqlText $Name
    $s = ConvertTo-SqlText $Short
    $mail = ConvertTo-SqlText 'z"<zzx>@example.test'
    $room = ConvertTo-SqlText "$Vi <zzx>`"'"   # unique per building, 50 characters at most
    $brand = ConvertTo-SqlText $M             # 50 characters at most
    $sql = @"
SET NAMES utf8mb4;
UPDATE users SET fullname=$n WHERE id IN (1,2);
UPDATE buildings SET name=$n, address=$n, room_prefix=$s WHERE id=1;
UPDATE apartments SET full_room_name=CONCAT($room,id), room_type=$n WHERE id IN (1,3);
UPDATE residents SET fullname=$n, id_card=CONCAT($s,id), email=$mail WHERE id IN (1,2);
UPDATE services SET name=$n, description=$n, unit=$s WHERE id IN (1,2);
UPDATE basements SET name=$room WHERE id=1;
UPDATE vehicles SET license_plate=$s, brand=$brand WHERE id=1;
INSERT INTO residents (id,user_id,fullname,phone,id_card,email) VALUES (90,NULL,$n,'0000000190',$s,$mail);
INSERT INTO resident_building (resident_id,building_id) VALUES (90,1);
"@
    $file = "$Repo\.runtime\xss-fixtures.sql"
    [IO.File]::WriteAllText($file, $sql, (New-Object Text.UTF8Encoding $false))
    Invoke-TestSqlFile $file 'apartment_test' | Out-Null
    Remove-Item $file

    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'

    # ------------------------------------------------------------ stored values: HTML, attributes, script data
    $shared = '/dashboard', '/apartments', '/apartments?building_id=1', '/apartments/edit/1', '/apartments/basement?building_id=1',
              '/residents?building_id=1', '/residents/detail/1', '/residents/edit/1', '/residents/assign/3', '/services?building_id=1', '/users/profile'
    $adminOnly = '/buildings', '/buildings/edit/1', '/managers', '/managers/edit/2', '/managers/assign/1', '/apartments/add_bulk', '/admin/dashboard'
    # Pages that show none of the fixtures to that role.
    $noMarker = @('admin:/dashboard', 'admin:/admin/dashboard', 'admin:/apartments/edit/1', 'manager A:/apartments/edit/1')
    foreach ($w in $admin, $mgr) {
        $list = if ($w -eq $admin) { $shared + $adminOnly } else { $shared }
        foreach ($p in $list) {
            $marker = "$($w.Name):$p" -notin $noMarker
            Test-Output 'stored' "$($w.Name) $p" (Get-Page $w $p) -Marker:$marker
        }
    }
    foreach ($p in '/buildings', '/managers', '/residents?building_id=1', '/services?building_id=1') {
        Test-Output 'vietnamese' "admin $p shows the text unchanged" (Get-Page $admin $p) $Vi
    }

    # ------------------------------------------------------------ JSON endpoint: data, typed as data
    $r = Get-Page $admin '/residents/get_vehicles_json/1'
    $data = $r.Body | ConvertFrom-Json
    Add-Result 'json' 'application/json with nosniff' ($r.Type -like 'application/json*' -and $r.Headers['X-Content-Type-Options'] -eq 'nosniff') $r.Type
    Add-Result 'json' 'values unchanged (no HTML encoding in JSON)' (@($data)[0].brand -eq $M -and @($data)[0].license_plate -eq $Short) "$(@($data)[0].brand)"

    # ------------------------------------------------------------ stored data is not altered by output escaping
    Add-Result 'storage' 'database keeps the raw text' ((Val 'SELECT HEX(name) FROM services WHERE id=1') -eq (($([Text.Encoding]::UTF8.GetBytes($Name)) | ForEach-Object { $_.ToString('X2') }) -join '')) 'changed'

    # ------------------------------------------------------------ reflected values
    $q = [Uri]::EscapeDataString('1"><zzx>')
    foreach ($p in "/users/profile?building_id=$q", "/apartments?building_id=$q", "/apartments/add_bulk?building_id=$q") {
        Test-Output 'reflected' "admin $p" (Get-Page $admin $p)
    }
    foreach ($p in "/residents/add?building_id=$q", "/residents/edit/1?building_id=$q", "/residents/import_view?building_id=$q", "/apartments/basement?building_id=$q",
                   "/services?building_id=$q", "/residents?building_id=$q") {
        $r = Get-Page $admin $p
        Add-Result 'reflected' "admin $p" ($r.Body -notmatch $Raw -and $r.Status -in 302, 404) "status $($r.Status)"
    }
    $guest = New-Guest
    Test-Output 'reflected' 'login form returns the typed e-mail as text' (Send-Post $guest '/users/login' @{ email = $Name; password = 'x' }) -Marker
    Test-Output 'reflected' 'add building returns the typed fields as text' (Send-Post $admin '/buildings/add' @{ name = ''; address = $Name; total_floors = $Name; total_basements = '1'; room_prefix = $Name }) -Marker

    # ------------------------------------------------------------ flash messages (they quote the building name)
    $r = Send-Post $admin '/apartments/add_bulk' @{ building_id = '1'; start_floor = '1'; end_floor = '9'; rooms_per_floor = '1'; room_type = 'Studio'; area = '30' }
    Test-Output 'flash' 'message with a stored name' $r -Marker
    $r = Send-Post $admin '/residents/assign_direct' @{ apartment_id = '3'; resident_id = '90' }
    $page = Get-Page $admin '/residents?building_id=1'
    Test-Output 'flash' 'message after a redirect is a script string, shown with textContent' $page 'msgDiv.textContent = msg'

    # ------------------------------------------------------------ source rules (see docs/HTTP_SECURITY.md)
    $views = Get-ChildItem "$Repo\app\vanvo\views" -Recurse -Filter *.php
    $unescaped = @(); $sinks = @(); $handlers = @()
    foreach ($v in $views) {
        $text = [IO.File]::ReadAllText($v.FullName)
        $rel = $v.FullName.Substring($Repo.Length + 1)
        foreach ($m in [regex]::Matches($text, '(?s)<\?(php\s+echo|=)\s+(.*?)\?>')) {
            $x = $m.Groups[2].Value.Trim().TrimEnd(';')
            if ($x -notmatch '\$') { continue }
            if ($x -match '^(e\(|js\(|number_format\(|\(int\)|htmlspecialchars\()') { continue }
            if ($x -match '\?\s*(''[^'']*''|"[^"]*")\s*:\s*(''[^'']*''|"[^"]*")$') { continue }
            $unescaped += "$rel : $x"
        }
        if ($text -match '(?i)insertAdjacentHTML|document\.write|\beval\(|outerHTML|innerHTML\s*\+=|\.html\(') { $sinks += "$rel : $($Matches[0])" }
        # innerHTML may only be assigned one complete constant string.
        foreach ($m in [regex]::Matches($text, 'innerHTML\s*=(?!=)(?!\s*''[^''\r\n]*''\s*;)[^\r\n]*')) { $sinks += "$rel : $($m.Value)" }
        foreach ($m in [regex]::Matches($text, '(?i)\son[a-z]+\s*=\s*("(?:<\?.*?\?>|[^"])*"|''(?:<\?.*?\?>|[^''])*'')')) {
            foreach ($p in [regex]::Matches($m.Value, '<\?php\s+echo\s+(.*?)\?>')) {
                if ($p.Groups[1].Value -notmatch '^(\(int\)|URLROOT)') { $handlers += "$rel : $($p.Groups[1].Value)" }
            }
        }
    }
    Add-Result 'source' 'every echo of a variable in a view is escaped for its context' ($unescaped.Count -eq 0) ($unescaped -join ' | ')
    Add-Result 'source' 'no HTML-parsing DOM sink receives data' ($sinks.Count -eq 0) ($sinks -join ' | ')
    Add-Result 'source' 'event handler attributes contain integers or URLROOT only' ($handlers.Count -eq 0) ($handlers -join ' | ')
}
finally {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}
exit (Complete-Run 'xss-results.csv')
