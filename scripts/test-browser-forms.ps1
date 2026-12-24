# Submits the avatar, building image and CSV forms in a real browser (the installed Edge, headless),
# driven through its local debugging port. No host other than 127.0.0.1 can be resolved by the browser,
# so no external resource is loaded. Reloads the fake demo data; removes the files it creates.
# This file is ASCII.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Php = 'E:\xampp\php\php.exe'
$Work = "$Repo\.runtime\browser-test"
. "$PSScriptRoot\browser-common.ps1"
$Fix = "$Work\fixtures"
$Media = "$Repo\.local\media"
$Results = New-Object System.Collections.Generic.List[object]
function Add-Result($Name, [bool]$Ok, $Detail = '') { $Results.Add([pscustomobject]@{ Test = $Name; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = "$Detail" }) }
function Val([string]$Sql) { [string]((Invoke-TestSql $Sql 'apartment_test') -join "`n") }
function Get-Stored { @(Get-ChildItem "$Media\avatars", "$Media\buildings" -File -ErrorAction SilentlyContinue | ForEach-Object FullName) }

$storedBefore = Get-Stored
try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
    if (Test-Path $Work) { Remove-Item $Work -Recurse -Force }
    New-Item -ItemType Directory -Force $Fix | Out-Null
    & $Php "$PSScriptRoot\make-upload-fixtures.php" $Fix | Out-Null
    [IO.File]::WriteAllText("$Fix\managers.csv", "name,phone,email`r`nZZ Browser Mgr,0912000933,zz.browser.m@example.test`r`n")
    [IO.File]::WriteAllText("$Fix\residents.csv", "name,phone,idcard,email,dob,gender`r`nZZ Browser Res,0000000934,000000000934,,1990-01-01,Nam`r`n")

    Start-TestBrowser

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
    # Room 3 is free: an import into a room takes one profile, and only when the room can receive it.
    foreach ($page in '/residents/assign_manager/3', '/residents/import_view?building_id=1') {
        Invoke-TestSql "DELETE FROM residents WHERE phone='0000000934'; DELETE FROM users WHERE phone='0000000934'" 'apartment_test'
        Open-Page $page
        Set-File 'input[name=file_excel]' "$Fix\residents.csv"
        Submit-AndWait "document.querySelector('input[name=file_excel]').form.requestSubmit()"
        Add-Result "resident CSV form imports from $page" ((Val "SELECT COUNT(*) FROM residents WHERE phone='0000000934'") -eq '1')
    }

    Test-BrowserClean
    $outside = @($script:answered | Where-Object { $_ -notlike 'http://127.0.0.1*' -and $_ -notlike 'data:*' })
    Add-Result 'no response was received from any other host' ($outside.Count -eq 0) "blocked requests: $($script:blocked)"
}
finally {
    Stop-TestBrowser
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
