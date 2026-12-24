# Headless Edge over its local debugging port, for the browser tests. Set $Work and $Base before dot-sourcing.
# No host other than 127.0.0.1 can be resolved by the browser. This file is ASCII.
$Edge = Get-Setting 'edge_exe' (@(${env:ProgramFiles(x86)}, $env:ProgramFiles) | ForEach-Object { "$_\Microsoft\Edge\Application\msedge.exe" } | Where-Object { Test-Path $_ } | Select-Object -First 1)
if (-not (Test-Path $Edge)) { 'BLOCKED: Microsoft Edge is not installed'; exit 2 }
$DebugPort = [int](Get-Setting 'browser_debug_port' 9333)
if (Get-PortOwner $DebugPort) { throw "port $DebugPort is in use" }

$script:socket = $null
$script:next = 0
$script:requests = @{}       # requestId -> url
$script:answered = New-Object System.Collections.Generic.List[string]
$script:blocked = 0
$script:errors = New-Object System.Collections.Generic.List[string]
$script:console = New-Object System.Collections.Generic.List[string]     # console.error, incl. CSP violations
$script:notServed = New-Object System.Collections.Generic.List[string]   # local assets answered with an error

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
        'Runtime.exceptionThrown' { $script:errors.Add("$($message.params.exceptionDetails.exception.description)".Split("`n")[0]) }
        'Network.responseReceived' {
            $r = $message.params.response
            $script:answered.Add($r.url)
            if ($r.url -like '*/public/*' -and $r.status -ge 400) { $script:notServed.Add("$($r.status) $($r.url)") }
        }
        'Runtime.consoleAPICalled' {
            if ($message.params.type -eq 'error') { $script:console.Add((@($message.params.args | ForEach-Object { $_.value }) -join ' ')) }
        }
        'Log.entryAdded' {
            if ($message.params.entry.source -eq 'security') { $script:console.Add($message.params.entry.text) }
        }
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
function Wait-Loaded([string]$Action = '') {
    foreach ($i in 1..100) {
        Start-Sleep -Milliseconds 200
        try { if ((Eval-Js 'document.readyState === "complete" && !window.zzOld') -eq $true) { return } } catch {}
    }
    throw "page did not finish loading: $Action (script errors: $(($script:errors | Select-Object -Last 2) -join ' | '))"
}
function Open-Page([string]$Path) {
    try { $null = Eval-Js 'window.zzOld = true' } catch {}
    $null = Invoke-Cdp 'Page.navigate' @{ url = "$Base$Path" }
    Wait-Loaded
}
function Submit-AndWait([string]$Script) {
    $null = Eval-Js "window.zzOld = true; setTimeout(function () { $Script }, 50); true"
    Wait-Loaded $Script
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

# Starts the browser, connects, and stops unless external hosts are proven unreachable.
function Start-TestBrowser {

    $arguments = @('--headless=new', "--remote-debugging-port=$DebugPort", "`"--user-data-dir=$Work\profile`"",'--no-first-run', '--no-default-browser-check',
        '--disable-background-networking', '--disable-component-update', '--disable-sync', '--disable-extensions', '--no-proxy-server',
        '"--host-resolver-rules=MAP * ~NOTFOUND , EXCLUDE 127.0.0.1"', 'about:blank')
    $script:process = Start-Process -FilePath $Edge -ArgumentList $arguments -PassThru -WindowStyle Hidden
    $target = $null
    foreach ($i in 1..50) {
        Start-Sleep -Milliseconds 300
        try { $target = @((Invoke-WebRequest -UseBasicParsing "http://127.0.0.1:$DebugPort/json/list").Content | ConvertFrom-Json) | ForEach-Object { $_ } | Where-Object type -eq 'page' | Select-Object -First 1 } catch {}
        if ($target) { break }
    }
    if (-not $target) { throw 'the browser did not start' }
    $script:socket = New-Object Net.WebSockets.ClientWebSocket
    $script:socket.ConnectAsync([Uri]$target.webSocketDebuggerUrl, [Threading.CancellationToken]::None).Wait()
    foreach ($d in 'Page', 'Network', 'DOM', 'Runtime', 'Log') { $null = Invoke-Cdp "$d.enable" }
    $null = Invoke-Cdp 'Page.addScriptToEvaluateOnNewDocument' @{ source = 'document.addEventListener("securitypolicyviolation", function (e) { console.error("CSP " + e.violatedDirective + " " + e.blockedURI); });' }
    
    # proof that the block is active before the application is opened
    $null = Invoke-Cdp 'Page.navigate' @{ url = 'http://example.invalid/' }
    $external = Eval-Js 'fetch("https://cdnjs.cloudflare.com/", { mode: "no-cors" }).then(function () { return "loaded"; }, function () { return "blocked"; })'
    Add-Result 'external hosts cannot be reached' ($external -eq 'blocked') $external
    if ($external -ne 'blocked') { throw 'external requests are not blocked; stopping' }
}

# Reported at the end of each browser run.
function Test-BrowserClean {
    Add-Result 'no JavaScript error' ($script:errors.Count -eq 0) (($script:errors | Select-Object -Unique) -join ' | ')
    Add-Result 'no console error or CSP violation' ($script:console.Count -eq 0) (($script:console | Select-Object -Unique) -join ' | ')
    Add-Result 'every local asset was served' ($script:notServed.Count -eq 0) (($script:notServed | Select-Object -Unique) -join ' | ')
}

# Closes the browser started here; only processes using its own profile directory are touched.
function Stop-TestBrowser {
    if ($script:socket) { try { $null = Invoke-Cdp 'Browser.close' } catch {}; $script:socket.Dispose() }
    Start-Sleep -Seconds 1
    Get-CimInstance Win32_Process -Filter "Name='msedge.exe'" | Where-Object { $_.CommandLine -like "*$Work\profile*" } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
}
