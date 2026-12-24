# The resident portal in a real browser (the installed Edge, headless), at a desktop and a phone viewport:
# login, pages, links, filters, empty states, profile and logout. No host other than 127.0.0.1 can be
# resolved. Screenshots of the fake demo data go to .runtime\screens. TEST database only. This file is ASCII.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Work = "$Repo\.runtime\browser-test"
$Screens = "$Repo\.runtime\screens"
. "$PSScriptRoot\browser-common.ps1"
$Results = New-Object System.Collections.Generic.List[object]
function Add-Result($Name, [bool]$Ok, $Detail = '') { $Results.Add([pscustomobject]@{ Test = $Name; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = $(if ($Ok) { '' } else { "$Detail" }) }) }
function Text([string]$Selector) { Eval-Js "(document.querySelector('$Selector') || {}).textContent || ''" }
function Count-Of([string]$Selector) { [int](Eval-Js "document.querySelectorAll('$Selector').length") }
function Set-Viewport([int]$Width, [int]$Height, [bool]$Mobile) {
    $script:viewWidth = $Width
    $null = Invoke-Cdp 'Emulation.setDeviceMetricsOverride' @{ width = $Width; height = $Height; deviceScaleFactor = 1; mobile = $Mobile }
}
function Save-Screen([string]$Name) {
    $shot = Invoke-Cdp 'Page.captureScreenshot' @{ format = 'png'; captureBeyondViewport = $true }
    [IO.File]::WriteAllBytes("$Screens\$Name.png", [Convert]::FromBase64String($shot.data))
}
# The page as a whole must not scroll sideways (wide tables scroll inside their own box), with no PHP message.
function Test-Page([string]$Case, [string]$Shot) {
    # against the requested width: on a phone window.innerWidth grows with content that is too wide
    $width = "$(Eval-Js 'document.documentElement.scrollWidth')/$($script:viewWidth)"
    $w, $v = $width -split '/'
    Add-Result "$Case : fits the viewport" ([int]$w -le [int]$v) $width
    Add-Result "$Case : no PHP message" ((Text 'body') -notmatch 'Warning:|Notice:|Fatal error|Deprecated:')
    if ($Shot) { Save-Screen $Shot }
}
# Every link of the page leads to a working page of this application.
function Test-Links([string]$Case) {
    $here = Eval-Js 'location.href'
    $links = @(Eval-Js '[].map.call(document.querySelectorAll("a"), function (a) { return a.getAttribute("href") || ""; })' | Select-Object -Unique)
    $broken = @()
    foreach ($link in $links) {
        if (-not $link.StartsWith("$Base/")) { $broken += "'$link'"; continue }
        Open-Page $link.Substring($Base.Length)
        if ((Text 'body') -match 'Fatal error|Warning:' -or (Eval-Js 'document.title') -match '^40[0-9]' -or (Eval-Js 'location.pathname') -match '/users/login') { $broken += $link }
    }
    Add-Result "$Case : all $($links.Count) links work" ($links.Count -gt 0 -and $broken.Count -eq 0) ($broken -join ' ')
    Open-Page $here.Substring($Base.Length)
}
function Logout([string]$Case) {
    Submit-AndWait "document.querySelector('form[action`$=""/users/logout""]').requestSubmit()"
    Add-Result "$Case : logout" ((Eval-Js 'location.pathname') -match '/users/login') (Eval-Js 'location.pathname')
    Open-Page '/portal/bills'
    Add-Result "$Case : history needs a login again" ((Eval-Js 'location.pathname') -match '/users/login') (Eval-Js 'location.pathname')
}

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
    if (Test-Path $Work) { Remove-Item $Work -Recurse -Force }
    New-Item -ItemType Directory -Force $Work, $Screens | Out-Null
    Start-TestBrowser

    foreach ($view in @(@('desktop', 1366, 800, $false), @('mobile', 390, 844, $true))) {
        $v = $view[0]
        Set-Viewport $view[1] $view[2] $view[3]

        Login 'resident3@example.test'
        Add-Result "$v dashboard : totals from the database" ((Text '#outstandingTotal') -match '^6,434,000' -and (Text '#unpaidCount') -eq '1' -and (Text '#serviceCount') -eq '1' -and (Text '#vehicleCount') -eq '1')
        Add-Result "$v dashboard : apartment, current bill, services, vehicles" ((Text '#apartments').Contains('Demo Tower B-101') -and (Text '.current-total') -match '^6,434,000' -and
            (Text '#services').Contains('Demo Pool') -and (Text '#vehicles').Contains('TEST-003'))
        Add-Result "$v dashboard : no button except logout" ((Count-Of 'button') -eq 1 -and (Count-Of 'script') -eq 0) "$(Count-Of 'button') buttons"
        Test-Page "$v dashboard" "$v-dashboard"
        Test-Links "$v dashboard"

        Submit-AndWait "document.querySelector('.bill-card a').click()"
        Add-Result "$v current bill : detail with five items" ((Count-Of '#bill-items tbody tr') -eq 5 -and (Text '#billTotal') -match '^6,434,000')
        Test-Page "$v detail" "$v-detail"
        Test-Links "$v detail"

        Open-Page '/portal/bills'
        Add-Result "$v history : both own bills" ((Count-Of '#bill-history tbody tr') -eq 2)
        Test-Page "$v history" "$v-history"
        Test-Links "$v history"
        $null = Eval-Js "document.querySelector('#status').value = 'paid'; true"
        Submit-AndWait "document.querySelector('.filters button').click()"
        Add-Result "$v history : status filter" ((Count-Of '#bill-history tbody tr') -eq 1 -and (Eval-Js "document.querySelector('#status').value") -eq 'paid')
        Submit-AndWait "document.querySelector('.filters a').click()"
        Add-Result "$v history : filter removed" ((Count-Of '#bill-history tbody tr') -eq 2)

        Open-Page '/users/profile'
        Add-Result "$v profile : opens" ((Count-Of '[name=fullname]') -eq 1)
        Test-Page "$v profile" "$v-profile"
        Open-Page '/dashboard'
        Logout "$v resident"

        # empty states: legacy bills only
        Login 'resident1@example.test'
        Add-Result "$v no own bill : states it, no debt" ((Text '#outstandingTotal') -match '^0 ' -and (Count-Of '.badge-none') -eq 1)
        Open-Page '/portal/bills'
        Add-Result "$v no history : empty message" ((Count-Of '.empty') -eq 1 -and (Count-Of '#bill-history') -eq 0)
        Test-Page "$v empty history" "$v-empty-history"
        Open-Page '/dashboard'
        Logout "$v empty"
    }

    # no apartment, service or vehicle; then no profile at all
    Set-Viewport 390 844 $true
    Invoke-TestSql 'DELETE FROM vehicles WHERE resident_id=1; DELETE FROM apartment_services WHERE apartment_id=1; UPDATE apartments SET resident_id=NULL WHERE resident_id=1' 'apartment_test' | Out-Null
    Login 'resident1@example.test'
    Add-Result 'mobile no apartment, service or vehicle' ((Count-Of '#apartments .empty') -eq 1 -and (Count-Of '#services .empty') -eq 1 -and (Count-Of '#vehicles .empty') -eq 1 -and (Count-Of '.bill-card') -eq 0)
    Test-Page 'mobile empty dashboard' 'mobile-empty-dashboard'
    Invoke-TestSql 'UPDATE residents SET user_id=NULL WHERE id=1' 'apartment_test' | Out-Null
    Open-Page '/dashboard'
    Add-Result 'mobile unlinked account : notice only' ((Count-Of '.stats') -eq 0 -and (Count-Of '.card') -eq 1)
    Test-Page 'mobile unlinked' 'mobile-unlinked'
    Test-Links 'mobile unlinked'

    Test-BrowserClean
    $outside = @($script:answered | Where-Object { $_ -notlike 'http://127.0.0.1*' -and $_ -notlike 'data:*' })
    Add-Result 'no response was received from any other host' ($outside.Count -eq 0) "$($outside.Count) responses"
}
finally {
    Stop-TestBrowser
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Start-Sleep -Seconds 1
    if (Test-Path $Work) { Remove-Item $Work -Recurse -Force -ErrorAction SilentlyContinue }
}

$Results | Export-Csv "$Repo\.runtime\logs\browser-resident-results.csv" -NoTypeInformation -Encoding UTF8
$failed = @($Results | Where-Object Result -eq 'FAIL')
$Results | ForEach-Object { "$($_.Result)  $($_.Test)  $($_.Detail)" }
"TOTAL PASS=$($Results.Count - $failed.Count) FAIL=$($failed.Count) of $($Results.Count)"
if ($failed) { exit 1 }
