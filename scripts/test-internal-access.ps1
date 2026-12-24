# Checks that internal PHP files cannot be requested over HTTP on the LOCAL test site,
# and that the front controller and public files still work. Read-only.
# Requests are written to a raw socket so the client does not normalize the paths.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Results = New-Object System.Collections.Generic.List[object]

function Send-Raw([string]$Target, [string]$Method = 'GET') {
    $tcp = New-Object Net.Sockets.TcpClient('127.0.0.1', $WebPort)
    try {
        $tcp.ReceiveTimeout = 20000
        $stream = $tcp.GetStream()
        $request = "$Method $Target HTTP/1.1`r`nHost: 127.0.0.1:$WebPort`r`nConnection: close`r`nContent-Length: 0`r`n`r`n"
        $bytes = [Text.Encoding]::ASCII.GetBytes($request)
        $stream.Write($bytes, 0, $bytes.Length)
        $text = (New-Object IO.StreamReader($stream, [Text.Encoding]::UTF8)).ReadToEnd()
    } finally { $tcp.Close() }
    [pscustomobject]@{ Status = [int](($text -split ' ')[1]); Text = $text }
}

# Source code, directory listings or PHP errors must never appear.
$Leak = '<\?php|class \w+(Controllers|Models)|DB_HOST|DB_PASS|Require all denied|Index of /|Fatal error|Warning</b>|SQLSTATE'

function Test-Blocked([string]$Target, [string]$Method = 'GET', [int[]]$Allowed = @(403, 404)) {
    $r = Send-Raw $Target $Method
    $ok = $r.Status -in $Allowed -and $r.Text -notmatch $Leak
    $Results.Add([pscustomobject]@{ Kind = 'blocked'; Request = "$Method $Target"; Http = $r.Status; Result = $(if ($ok) { 'PASS' } else { 'FAIL' }) })
}

function Test-Public([string]$Target, [string]$Must, [string]$MustNot = 'Fatal error') {
    $r = Send-Raw $Target
    $ok = $r.Status -eq 200 -and $r.Text -match $Must -and $r.Text -notmatch $MustNot
    $Results.Add([pscustomobject]@{ Kind = 'public'; Request = "GET $Target"; Http = $r.Status; Result = $(if ($ok) { 'PASS' } else { 'FAIL' }) })
}

$root = Join-Path $Repo 'app'
$internal = Join-Path $root 'vanvo'

# every file and directory under app\vanvo must answer 403
Get-ChildItem $internal -Recurse -Force -File | ForEach-Object {
    Test-Blocked ('/Apartment/' + $_.FullName.Substring($root.Length + 1).Replace('\', '/')) 'GET' @(403)
}
@('/Apartment/vanvo') + @(Get-ChildItem $internal -Recurse -Force -Directory | ForEach-Object { '/Apartment/' + $_.FullName.Substring($root.Length + 1).Replace('\', '/') }) |
    ForEach-Object { Test-Blocked "$_/" 'GET' @(403) }

# the required directories are really covered by the list above
foreach ($d in 'config', 'controllers', 'models', 'helpers', 'views') {
    if (-not (Get-ChildItem (Join-Path $internal $d) -Recurse -File)) { throw "no files found in $d" }
}

# path variants (Windows file names, encodings, traversal) and other methods
foreach ($t in '/Apartment/vanvo', '/Apartment/VANVO/config/config.php', '/Apartment/Vanvo/Models/UserModels.php',
               '/Apartment/vanvo./config/config.php', '/Apartment/vanvo/config/config.php.', '/Apartment/vanvo/config/config.php%20',
               '/Apartment/vanvo/config/config.php::$DATA', '/Apartment/%76anvo/config/config.php', '/Apartment/vanvo%2fconfig%2fconfig.php',
               '/Apartment/vanvo%5cconfig%5cconfig.php', '/Apartment/public/../vanvo/config/config.php', '/Apartment//vanvo/config/config.php',
               '/Apartment/vanvo/config/config.php?url=home', '/Apartment/vanvo/nope.php', '/Apartment/.htaccess', '/Apartment/vanvo/.htaccess') {
    Test-Blocked $t 'GET' @(301, 400, 403, 404)
}
Test-Blocked '/Apartment/vanvo/controllers/BuildingsControllers.php' 'POST' @(403)
Test-Blocked '/Apartment/vanvo/config/config.php' 'HEAD' @(403)

# still working
Test-Public '/Apartment/' 'class="card"' 'KẾT NỐI|apartment_test|port=33|Database|Fatal error'
Test-Public '/Apartment/home' 'class="card"' 'KẾT NỐI|apartment_test|port=33|Database|Fatal error'
Test-Public '/Apartment/index.php' 'class="card"'
Test-Public '/Apartment/users/login' 'name="password"'
Test-Public '/Apartment/public/css/style.css' 'Content-Type: text/css'
Test-Public '/Apartment/public/images/avatars/default_user.png' 'Content-Type: image/png'

$Results | Export-Csv "$Repo\.runtime\logs\internal-access-results.csv" -NoTypeInformation -Encoding UTF8
$failed = @($Results | Where-Object Result -eq 'FAIL')
if ($failed) { $failed | Format-Table Kind, Request, Http -AutoSize | Out-String -Width 200 }
"blocked checks: $(@($Results | Where-Object Kind -eq 'blocked').Count), public checks: $(@($Results | Where-Object Kind -eq 'public').Count)"
"TOTAL PASS=$($Results.Count - $failed.Count) FAIL=$($failed.Count) of $($Results.Count)"
if ($failed) { exit 1 }
