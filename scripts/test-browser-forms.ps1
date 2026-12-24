# Submits the avatar, building image and CSV forms in a real browser (the installed Edge, headless),
# driven through its local debugging port. No host other than 127.0.0.1 can be resolved by the browser,
# so no external resource is loaded. Reloads the fake demo data; removes the files it creates.
# This file is ASCII.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Edge = 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'
if (-not (Test-Path $Edge)) { 'BLOCKED: Microsoft Edge is not installed'; exit 2 }
$Base = "http://127.0.0.1:$WebPort/Apartment"
$Php = 'E:\xampp\php\php.exe'
$DebugPort = 9333
if (Get-PortOwner $DebugPort) { throw "port $DebugPort is in use" }
$Work = "$Repo\.runtime\browser-test"
$Fix = "$Work\fixtures"
$Media = "$Repo\.local\media"
$Results = New-Object System.Collections.Generic.List[object]
function Add-Result($Name, [bool]$Ok, $Detail = '') { $Results.Add([pscustomobject]@{ Test = $Name; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = "$Detail" }) }
function Val([string]$Sql) { [string]((Invoke-TestSql $Sql 'apartment_test') -join "`n") }
function Get-Stored { @(Get-ChildItem "$Media\avatars", "$Media\buildings" -File -ErrorAction SilentlyContinue | ForEach-Object FullName) }

$script:socket = $null
$script:next = 0
$script:requests = @{}       # requestId -> url
$script:answered = New-Object System.Collections.Generic.List[string]
$script:blocked = 0

function Receive-Message {
    $buffer = New-Object byte[] 65536
    $all = New-Object IO.MemoryStream
    do {
        $task = $script:socket.ReceiveAsync((New-Object 'ArraySegment[byte]' -ArgumentList @(, $buffer)), [Threading.CancellationToken]::None)
        if (-not $task.Wait(30000)) { throw 'the browser did not answer in time' }
        $all.Write($buffer, 0, $task.Result.Count)
    } until ($task.Result.EndOfMessage)
    $message = [Text.Encoding]::UTF8.GetString($all.ToArray()) | ConvertFrom-Json
    switch ($message.method) {
        'Network.requestWillBeSent' { $script:requests[$message.params.requestId] = $message.params.request.url }
        'Network.responseReceived' { $script:answered.Add($message.params.response.url) }
        'Network.loadingFailed' { if ($script:requests[$message.params.requestId] -notlike "http://127.0.0.1*") { $script:blocked++ } }
    }
    return $message
}

function Invoke-Cdp([string]$Method, $Params = @{}) {
    $script:next++
    $id = $script:next
    $bytes = [Text.Encoding]::UTF8.GetBytes((@{ id = $id; method = $Method; params = $Params } | ConvertTo-Json -Depth 6 -Compress))
    $script:socket.SendAsync((New-Object 'ArraySegment[byte]' -ArgumentList @(, $bytes)), 'Text', $true, [Threading.CancellationToken]::None).Wait()
    while ($true) {
        $m = Receive-Message
        if ($m.id -eq $id) {
            if ($m.error) { throw "$Method : $($m.error.message)" }
            return $m.result
        }
    }
}
function Eval-Js([string]$Expression) {
    (Invoke-Cdp 'Runtime.evaluate' @{ expression = $Expression; returnByValue = $true; awaitPromise = $true }).result.value
}
function Wait-Loaded {
    foreach ($i in 1..100) {
        Start-Sleep -Milliseconds 200
        try { if ((Eval-Js 'document.readyState === "complete" && !window.zzOld') -eq $true) { return } } catch {}
    }
    throw 'page did not finish loading'
}
function Open-Page([string]$Path) {
    try { $null = Eval-Js 'window.zzOld = true' } catch {}
    $null = Invoke-Cdp 'Page.navigate' @{ url = "$Base$Path" }
    Wait-Loaded
}
function Submit-AndWait([string]$Script) {
    $null = Eval-Js "window.zzOld = true; setTimeout(function () { $Script }, 50); true"
    Wait-Loaded
}
function Set-File([string]$Selector, [string]$Path) {
    $root = (Invoke-Cdp 'DOM.getDocument').root.nodeId
    $node = (Invoke-Cdp 'DOM.querySelector' @{ nodeId = $root; selector = $Selector }).nodeId
    if (-not $node) { throw "no element $Selector" }
    $null = Invoke-Cdp 'DOM.setFileInputFiles' @{ files = @($Path); nodeId = $node }
}
function Login($Email) {
    $null = Invoke-Cdp 'Network.clearBrowserCookies'
    Open-Page '/users/login'
    $password = (Get-DemoPasswordFor $Email) | ConvertTo-Json
    $null = Eval-Js "document.querySelector('[name=email]').value = '$Email'; document.querySelector('[name=password]').value = $password; true"
    Submit-AndWait "document.querySelector('[name=password]').form.requestSubmit()"
    if ((Eval-Js 'location.pathname') -notmatch 'dashboard') { throw "login failed for $Email" }
}
# The image must have been fetched through the endpoint and decoded by the browser.
function Test-ImageShown([string]$Part) {
    Eval-Js "(async function () { var i = document.querySelector('img[src*=""$Part""]'); if (!i) return false; try { await i.decode(); } catch (e) { return false; } return i.naturalWidth > 0; })()"
}

$process = $null
$storedBefore = Get-Stored
try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
    if (Test-Path $Work) { Remove-Item $Work -Recurse -Force }
    New-Item -ItemType Directory -Force $Fix | Out-Null
    & $Php "$PSScriptRoot\make-upload-fixtures.php" $Fix | Out-Null
    [IO.File]::WriteAllText("$Fix\managers.csv", "name,phone,email`r`nZZ Browser Mgr,0912000933,zz.browser.m@example.test`r`n")
    [IO.File]::WriteAllText("$Fix\residents.csv", "name,phone,idcard,email,dob,gender`r`nZZ Browser Res,0000000934,000000000934,,1990-01-01,Nam`r`n")

    $arguments = @('--headless=new', "--remote-debugging-port=$DebugPort", "--user-data-dir=$Work\profile", '--no-first-run', '--no-default-browser-check',
        '--disable-background-networking', '--disable-component-update', '--disable-sync', '--disable-extensions', '--no-proxy-server',
        '"--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE 127.0.0.1"', 'about:blank')
    $process = Start-Process -FilePath $Edge -ArgumentList $arguments -PassThru -WindowStyle Hidden
    $target = $null
    foreach ($i in 1..50) {
        Start-Sleep -Milliseconds 300
        try { $target = @((Invoke-WebRequest -UseBasicParsing "http://127.0.0.1:$DebugPort/json/list").Content | ConvertFrom-Json) | ForEach-Object { $_ } | Where-Object type -eq 'page' | Select-Object -First 1 } catch {}
        if ($target) { break }
    }
    if (-not $target) { throw 'the browser did not start' }
    $script:socket = New-Object Net.WebSockets.ClientWebSocket
    $script:socket.ConnectAsync([Uri]$target.webSocketDebuggerUrl, [Threading.CancellationToken]::None).Wait()
    foreach ($d in 'Page', 'Network', 'DOM') { $null = Invoke-Cdp "$d.enable" }

    # proof that the block is active before the application is opened
    $null = Invoke-Cdp 'Page.navigate' @{ url = 'http://example.invalid/' }
    $external = Eval-Js 'fetch("https://cdnjs.cloudflare.com/", { mode: "no-cors" }).then(function () { return "loaded"; }, function () { return "blocked"; })'
    Add-Result 'external hosts cannot be reached' ($external -eq 'blocked') $external
    if ($external -ne 'blocked') { throw 'external requests are not blocked; stopping' }

    Login 'resident1@example.test'
    Open-Page '/users/profile'
    Set-File 'input[name=avatar]' "$Fix\ok.png"
    Submit-AndWait "document.querySelector('input[name=avatar]').form.querySelector('[type=submit]').click()"
    $avatar = Val 'SELECT avatar FROM users WHERE id=4'
    Add-Result 'profile form: PNG avatar stored' ($avatar -match '^[0-9a-f]{32}\.png$') $avatar
    Open-Page '/users/profile'
    Add-Result 'profile page displays the avatar from the media endpoint' (Test-ImageShown '/media/avatar/4')

    Login 'admin@example.test'
    Open-Page '/buildings/edit/1'
    Set-File 'input[name=image]' "$Fix\ok.jpg"
    Submit-AndWait "document.querySelector('input[name=image]').form.querySelector('[type=submit]').click()"
    $image = Val "SELECT IFNULL(image,'') FROM buildings WHERE id=1"
    Add-Result 'building form: JPEG image stored' ($image -match '^[0-9a-f]{32}\.jpg$') $image
    Open-Page '/buildings/edit/1'
    Add-Result 'building page displays the image from the media endpoint' (Test-ImageShown '/media/building/1')

    Open-Page '/managers/edit/2'
    Set-File 'input[name=avatar]' "$Fix\ok.jpg"
    Submit-AndWait "document.querySelector('input[name=avatar]').form.requestSubmit()"
    Add-Result 'manager edit form: avatar stored' ((Val 'SELECT avatar FROM users WHERE id=2') -match '^[0-9a-f]{32}\.jpg$')

    Open-Page '/managers/assign/1'
    Set-File 'input[name=file_csv]' "$Fix\managers.csv"
    Submit-AndWait "document.querySelector('input[name=file_csv]').form.requestSubmit()"
    Add-Result 'manager CSV form imports' ((Val "SELECT COUNT(*) FROM users WHERE phone='0912000933'") -eq '1')

    Login 'manager.a@example.test'
    foreach ($page in '/residents/assign_manager/1', '/residents/import_view?building_id=1') {
        Invoke-TestSql "DELETE FROM residents WHERE phone='0000000934'; DELETE FROM users WHERE phone='0000000934'" 'apartment_test'
        Open-Page $page
        Set-File 'input[name=file_excel]' "$Fix\residents.csv"
        Submit-AndWait "document.querySelector('input[name=file_excel]').form.requestSubmit()"
        Add-Result "resident CSV form imports from $page" ((Val "SELECT COUNT(*) FROM residents WHERE phone='0000000934'") -eq '1')
    }

    $outside = @($script:answered | Where-Object { $_ -notlike 'http://127.0.0.1*' -and $_ -notlike 'data:*' })
    Add-Result 'no response was received from any other host' ($outside.Count -eq 0) "blocked requests: $($script:blocked)"
}
finally {
    if ($script:socket) { try { $null = Invoke-Cdp 'Browser.close' } catch {}; $script:socket.Dispose() }
    # only processes of the browser started here (identified by its own profile directory)
    Start-Sleep -Seconds 1
    Get-CimInstance Win32_Process -Filter "Name='msedge.exe'" | Where-Object { $_.CommandLine -like "*$Work\profile*" } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Get-Stored | Where-Object { $storedBefore -notcontains $_ } | ForEach-Object { Remove-Item $_ -Force }
    Start-Sleep -Seconds 1
    if (Test-Path $Work) { Remove-Item $Work -Recurse -Force -ErrorAction SilentlyContinue }
}

$Results | Export-Csv "$Repo\.runtime\logs\browser-forms-results.csv" -NoTypeInformation -Encoding UTF8
$failed = @($Results | Where-Object Result -eq 'FAIL')
$Results | ForEach-Object { "$($_.Result)  $($_.Test)  $($_.Detail)" }
"TOTAL PASS=$($Results.Count - $failed.Count) FAIL=$($failed.Count) of $($Results.Count)"
if ($failed) { exit 1 }
