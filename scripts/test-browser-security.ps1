# Uses the pages in a real browser (the installed Edge, headless) after the CSRF and XSS changes: forms,
# vehicle lists built by script, modals, flash messages. No host other than 127.0.0.1 can be resolved, so
# CDN libraries (jQuery, DataTables, SweetAlert2, Selectize, Chart.js, icon and web fonts) do not load:
# what depends on them is reported BLOCKED, not passed. Behaviour only, not layout.
# Reloads the fake demo data before and after. This file is ASCII.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Work = "$Repo\.runtime\browser-test"
. "$PSScriptRoot\browser-common.ps1"
$Results = New-Object System.Collections.Generic.List[object]
function Add-Result($Name, [bool]$Ok, $Detail = '') { $Results.Add([pscustomobject]@{ Test = $Name; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = $(if ($Ok) { '' } else { "$Detail" }) }); Write-Host "  done: $Name $(if (-not $Ok) { "FAIL $Detail" })" }
function Add-Blocked($Name, $Why) { $Results.Add([pscustomobject]@{ Test = $Name; Result = 'BLOCKED'; Detail = $Why }) }
function Val([string]$Sql) { [string]((Invoke-TestSql $Sql 'apartment_test') -join "`n") }

$Vi = "Nguy$([char]0x1EC5)n $([char]0x0110)$([char]0x1EE9)c"
$M = '<zzx zzattr="1">''`${1}'
$Name = "$Vi $M"
function ConvertTo-SqlText([string]$s) { "'" + $s.Replace('\', '\\').Replace("'", "''") + "'" }
# Non-ASCII text is compared as UTF-8 bytes: the mysql command line does not carry it reliably.
function Hex([string]$s) { ([Text.Encoding]::UTF8.GetBytes($s) | ForEach-Object { $_.ToString('X2') }) -join '' }
function ConvertTo-JsText([string]$s) { ConvertTo-Json $s -Compress }

# Opens a page; native dialogs are answered "yes". Then no element or attribute of the marker may exist.
function Show([string]$Path) {
    Open-Page $Path
    $null = Eval-Js 'window.confirm = function () { return true; }; window.alert = function () {}; true'
}
function Test-Inert([string]$Case) {
    $n = Eval-Js 'document.querySelectorAll("zzx, [zzattr]").length'
    Add-Result "$Case : marker created no element or attribute" ($n -eq 0) "$n nodes"
}
function Submit([string]$Js) {
    Submit-AndWait $Js
    $null = Eval-Js 'window.confirm = function () { return true; }; window.alert = function () {}; true'
}
function Fill([hashtable]$Fields, [string]$Scope = 'document') {
    foreach ($k in $Fields.Keys) { $null = Eval-Js "$Scope.querySelector('[name=""$k""]').value = $(ConvertTo-JsText $Fields[$k]); true" }
}
function Text([string]$Selector) { Eval-Js "(document.querySelector('$Selector') || {}).textContent || ''" }
function Wait-For([string]$Expression) {
    foreach ($i in 1..50) { if ((Eval-Js $Expression) -eq $true) { return $true }; Start-Sleep -Milliseconds 100 }
    return $false
}
function Logout([string]$Who) {
    Show '/dashboard'
    Submit "document.querySelector('form[action`$=""/users/logout""]').requestSubmit()"
    Add-Result "logout button ($Who)" ((Eval-Js 'location.pathname') -match '/users/login') (Eval-Js 'location.pathname')
}

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
    if (Test-Path $Work) { Remove-Item $Work -Recurse -Force }
    New-Item -ItemType Directory -Force $Work | Out-Null
    $n = ConvertTo-SqlText $Name
    $plate = ConvertTo-SqlText '<zzx>"''&'
    $brand = ConvertTo-SqlText $M
    [IO.File]::WriteAllText("$Work\fixtures.sql", @"
SET NAMES utf8mb4;
UPDATE buildings SET name=$n, address=$n WHERE id=1;
UPDATE services SET name=$n, description=$n WHERE id=1;
UPDATE basements SET name=$(ConvertTo-SqlText "$Vi <zzx>`"'") WHERE id=1;
INSERT INTO residents (id,user_id,fullname,phone,id_card) VALUES (90,NULL,$n,'0000000190','TEST00000090'),(91,NULL,'Fixture Room','0000000191','TEST00000091');
INSERT INTO resident_building (resident_id,building_id) VALUES (90,1),(91,1);
INSERT INTO vehicles (id,resident_id,building_id,basement_id,vehicle_type,license_plate,brand) VALUES (90,90,1,1,'motorbike',$plate,$brand);
UPDATE vehicles SET brand=$brand WHERE id=1;
"@, (New-Object Text.UTF8Encoding $false))
    Invoke-TestSqlFile "$Work\fixtures.sql" 'apartment_test' | Out-Null

    Start-TestBrowser

    # ------------------------------------------------------------ three roles
    Login 'resident1@example.test'
    Add-Result 'resident dashboard opens' ((Text 'body').Length -gt 100)
    Logout 'resident'

    # ------------------------------------------------------------ admin
    Login 'admin@example.test'
    Add-Result 'admin dashboard opens' ((Text 'body').Length -gt 100)
    Add-Blocked 'admin dashboard chart' 'Chart.js comes from a CDN'

    Show '/buildings/add'
    $typed = "ZZ Browser $Vi & <Tower> 'B'"
    Fill @{ name = $typed; address = "12 $Vi"; total_floors = '3'; total_basements = '2'; room_prefix = 'ZB' }
    Submit "document.querySelector('[name=name]').form.requestSubmit()"
    Add-Result 'add building form stores the text unchanged' ((Val "SELECT HEX(name) FROM buildings WHERE room_prefix='ZB'") -eq (Hex $typed))
    Show '/buildings'
    Add-Result 'building list shows Vietnamese and special characters as text' ((Text 'body').Contains($typed) -and (Text 'body').Contains($Name))
    Test-Inert 'building list'
    Add-Blocked 'province/district/ward selector' 'jQuery, Selectize, axios and the province API are external'
    Add-Blocked 'delete building confirmation' 'SweetAlert2 comes from a CDN (server side covered by test-csrf.ps1)'

    $b = Val "SELECT id FROM buildings WHERE room_prefix='ZB'"
    Show "/buildings/edit/$b"
    Fill @{ name = "ZZ Edited $Vi" }
    Submit "document.querySelector('[name=name]').form.requestSubmit()"
    Add-Result 'edit building form' ((Val "SELECT HEX(name) FROM buildings WHERE id=$b") -eq (Hex "ZZ Edited $Vi"))
    $shown = Eval-Js '(function () { var m = document.getElementById("globalMsg"); return m ? m.textContent : ""; })()'
    Add-Result 'flash message is shown' ([string]$shown -ne '') 'empty'

    Show '/apartments/add_bulk'
    $null = Eval-Js "var s = document.getElementById('buildingSelect'); s.value = '$b'; s.dispatchEvent(new Event('change')); document.getElementById('end_floor').value = '2'; renderPriceTable(); document.getElementById('base_price').value = '1234000'; applyBasePrice(); true"
    Add-Result 'bulk room form: price rows are built and filled' ((Eval-Js "document.querySelectorAll('.price-input').length") -eq 2 -and (Eval-Js "document.querySelector('[name=""price_floor[2]""]').value") -eq '1234000')
    $null = Eval-Js "document.querySelector('[name=rooms_per_floor]').value = '2'; document.querySelector('[name=area]').value = '40'; true"
    Submit "document.getElementById('genForm').requestSubmit()"
    Add-Result 'bulk room form creates the rooms' ((Val "SELECT CONCAT(COUNT(*),0x2F,MIN(rent_price)) FROM apartments WHERE building_id=$b") -eq '4/1234000') (Val "SELECT COUNT(*) FROM apartments WHERE building_id=$b")

    Show "/apartments/basement?building_id=$b"
    Add-Result 'new building: viewing basements creates none' ((Val "SELECT COUNT(*) FROM basements WHERE building_id=$b") -eq '0')
    Submit "document.querySelector('[name=sync_basements]').click()"
    Add-Result 'basement initialization button' ((Val "SELECT COUNT(*) FROM basements WHERE building_id=$b") -eq '2')
    Add-Result 'button disappears once initialized' ((Eval-Js "!document.querySelector('[name=sync_basements]')") -eq $true)

    Show '/apartments/basement?building_id=1'
    $null = Eval-Js "document.querySelector('.v-box').click(); true"
    Add-Result 'basement vehicle list opens and shows markers as text' ((Text '#list_body').Contains($M) -and (Text '#list_base_name').Contains($Vi)) (Text '#list_body')
    Test-Inert 'basement vehicle list'
    $null = Eval-Js "document.querySelector('[data-base]').click(); true"
    Add-Result 'basement configuration dialog is filled' ((Eval-Js "document.getElementById('cfg_id').value") -eq '1' -and (Text '#cfg_name').Contains($Vi))
    $null = Eval-Js "document.getElementById('cfg_max_bikes').value = '77'; true"
    Submit "document.querySelector('[name=update_config]').click()"
    Add-Result 'basement configuration saves' ((Val 'SELECT max_motorbikes FROM basements WHERE id=1') -eq '77')

    Show '/managers/add'
    Fill @{ fullname = "ZZ $Vi Manager"; phone = '0000000951'; email = 'zz.browser@example.test' }
    Submit "document.querySelector('[name=fullname]').form.requestSubmit()"
    Add-Result 'add manager form shows the temporary password once' ((Text '.temp-password').Length -eq 20)
    $managerId = Val "SELECT id FROM users WHERE phone='0000000951'"
    Show '/managers/assign/1'
    Submit "document.querySelector('input[name=assign_id][value=""$managerId""]').form.requestSubmit()"
    Add-Result 'assign manager button' ((Val "SELECT COUNT(*) FROM building_managers WHERE manager_id=$managerId") -eq '1')
    Add-Blocked 'remove manager button on the assign page' 'existing defect: getAllManagers() returns no building_ids, so the button is never rendered (POST covered by test-csrf.ps1)'
    # A form on another origin (data: URL) posts to the application while the admin is signed in.
    foreach ($p in '/users/logout', '/buildings/delete/999999') {
        $html = "<form method=post action='$Base$p'></form><script>document.forms[0].submit()</script>"
        $null = Invoke-Cdp 'Page.navigate' @{ url = "data:text/html,$([Uri]::EscapeDataString($html))" }
        Start-Sleep -Seconds 3
        Show '/dashboard'
        Add-Result "cross-site POST $p does not sign the user out" ((Eval-Js 'location.pathname') -match '/dashboard') (Eval-Js 'location.pathname')
    }
    Logout 'admin'

    # ------------------------------------------------------------ manager: residents, rooms, vehicles
    Login 'manager.a@example.test'
    Add-Result 'manager dashboard shows the building name as text' ((Text 'body').Contains($Name))
    Test-Inert 'manager dashboard'

    Show '/residents/add?building_id=1'
    Fill @{ fullname = "ZZ $Vi & <Resident>"; phone = '0000000952'; id_card = 'ZZ0000000952'; email = 'zz.res@example.test'; dob = '1990-01-01' }
    Submit "document.querySelector('[name=fullname]').form.requestSubmit()"
    Add-Result 'add resident form stores the text unchanged' ((Val "SELECT HEX(fullname) FROM residents WHERE phone='0000000952'") -eq (Hex "ZZ $Vi & <Resident>"))

    $find90 = '[].find.call(document.querySelectorAll("[data-resident]"), function (x) { return JSON.parse(x.dataset.resident).id === 90; })'
    Show '/residents?building_id=1'
    Add-Result 'resident list shows names as text' ((Text 'body').Contains($Name))
    Test-Inert 'resident list'
    $null = Eval-Js "$find90.closest('tr').querySelector('[data-name]').click(); true"
    Add-Result 'assign dialog shows the name as text' ((Text '#assignResName') -eq $Name) (Text '#assignResName')
    $null = Eval-Js "document.querySelector('.room-item').click(); true"
    Submit "document.getElementById('selectedApartmentId').form.requestSubmit()"
    Add-Result 'assign room from the dialog' ((Val 'SELECT COUNT(*) FROM apartments WHERE resident_id=90') -eq '1')

    $room = Val 'SELECT id FROM apartments WHERE resident_id=90'
    Show "/residents/assign_manager/$room"
    $null = Eval-Js "document.querySelector('form[action`$=""/residents/unassign/90""] button').click(); true"
    Add-Result 'leave room asks for confirmation' ((Eval-Js "document.getElementById('confirmModal').style.display") -eq 'flex')
    Submit 'submitStoredForm()'
    Add-Result 'leave room' ((Val 'SELECT COUNT(*) FROM apartments WHERE resident_id=90') -eq '0')

    Show '/residents?building_id=1'
    $null = Eval-Js "$find90.click(); true"
    $ok = Wait-For "document.querySelectorAll('#vehicleListBody .btn-delete-vehicle').length === 1"
    Add-Result 'vehicle list loads by AJAX and shows markers as text' ($ok -and (Text '#vehicleListBody').Contains($M) -and (Text '#vehicleListBody').Contains('<zzx>"''&')) (Text '#vehicleListBody')
    Test-Inert 'vehicle dialog'
    $id = 90
    Fill @{ license_plate = 'zz-br-1'; brand = 'Brand' }
    Submit "document.querySelector('[name=license_plate]').form.requestSubmit()"
    Add-Result 'add vehicle from the dialog' ((Val "SELECT COUNT(*) FROM vehicles WHERE license_plate='ZZ-BR-1' AND resident_id=$id") -eq '1')
    Show '/residents?building_id=1'
    $null = Eval-Js "$find90.click(); true"
    $null = Wait-For "document.querySelectorAll('#vehicleListBody .btn-delete-vehicle').length > 0"
    Submit "document.querySelector('#vehicleListBody .btn-delete-vehicle').click()"
    Add-Result 'delete vehicle button in the dialog (POST)' ((Val 'SELECT COUNT(*) FROM vehicles WHERE id=90') -eq '0')

    Show '/residents/detail/1'
    Add-Result 'room page shows vehicle brand as text' ((Text 'body').Contains($M))
    Test-Inert 'room page'
    $null = Eval-Js "document.querySelector('[onclick^=""openDeleteModal""]').click(); true"
    Submit "document.querySelector('#deleteVehicleForm button').click()"
    Add-Result 'delete vehicle from the room page (POST)' ((Val 'SELECT COUNT(*) FROM vehicles WHERE id=1') -eq '0')
    Show '/residents/detail/1'
    Fill @{ management_price = '6600' }
    Submit "document.querySelector('[name=management_price]').form.requestSubmit()"
    Add-Result 'management fee form' ((Val 'SELECT management_price FROM apartments WHERE id=1') -eq '6600')
    Show '/residents/detail/1'
    Fill @{ water_new = '31' }
    Submit "document.querySelector('[name=water_new]').form.requestSubmit()"
    Add-Result 'water reading form' ((Val 'SELECT water_new FROM utility_readings WHERE apartment_id=1 ORDER BY month DESC LIMIT 1') -eq '31')

    Show '/residents/edit/2'
    Fill @{ fullname = "$Vi Two & <b>" }
    Submit "document.querySelector('[name=fullname]').form.requestSubmit()"
    Add-Result 'edit resident form' ((Val 'SELECT HEX(fullname) FROM residents WHERE id=2') -eq (Hex "$Vi Two & <b>"))

    Show '/services?building_id=1'
    Test-Inert 'services'
    $null = Eval-Js "document.querySelector('[data-service]:not([data-service*=""Cleaning""])').click(); true"
    Add-Result 'edit service dialog is filled with the exact text' ((Eval-Js "document.getElementById('sv_name').value") -eq $Name) (Eval-Js "document.getElementById('sv_name').value")
    $null = Eval-Js "document.getElementById('sv_price').value = '210000'; true"
    Submit "document.getElementById('svForm').requestSubmit()"
    Add-Result 'edit service saves and keeps the text' ((Val 'SELECT HEX(CONCAT(price,0x7C,name)) FROM services WHERE id=1') -eq (Hex "210000|$Name"))
    Show '/services?building_id=1'
    $null = Eval-Js "openModal('add'); true"
    $null = Eval-Js "document.getElementById('sv_name').value = 'ZZ Browser Service'; document.getElementById('sv_price').value = '5000'; true"
    Submit "document.getElementById('svForm').requestSubmit()"
    Add-Result 'add service dialog' ((Val "SELECT COUNT(*) FROM services WHERE name='ZZ Browser Service'") -eq '1')
    Show '/services?building_id=1'
    $s = Val "SELECT id FROM services WHERE name='ZZ Browser Service'"
    Submit "document.querySelector('form[action`$=""/services/delete/$s""] [type=submit]').click()"
    Add-Result 'delete service button' ((Val "SELECT COUNT(*) FROM services WHERE id=$s") -eq '0')
    Logout 'manager'

    Add-Blocked 'table search, sort and paging (DataTables)' 'jQuery and DataTables come from a CDN'
    $cdn = '\$ is not defined|jQuery|Swal|Chart is not defined|DataTable|selectize|axios'
    $own = @($script:errors | Where-Object { $_ -notmatch $cdn })
    Add-Result 'no script error other than missing CDN libraries' ($own.Count -eq 0) (($own | Select-Object -Unique) -join ' | ')
    $outside = @($script:answered | Where-Object { $_ -notlike 'http://127.0.0.1*' -and $_ -notlike 'data:*' })
    Add-Result 'no response was received from any other host' ($outside.Count -eq 0) "$($outside.Count) responses"
}
finally {
    Stop-TestBrowser
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Start-Sleep -Seconds 1
    if (Test-Path $Work) { Remove-Item $Work -Recurse -Force -ErrorAction SilentlyContinue }
}

$Results | Export-Csv "$Repo\.runtime\logs\browser-security-results.csv" -NoTypeInformation -Encoding UTF8
$failed = @($Results | Where-Object Result -eq 'FAIL')
$blocked = @($Results | Where-Object Result -eq 'BLOCKED')
$Results | ForEach-Object { "$($_.Result)  $($_.Test)  $($_.Detail)" }
"TOTAL PASS=$($Results.Count - $failed.Count - $blocked.Count) FAIL=$($failed.Count) BLOCKED=$($blocked.Count) of $($Results.Count)"
if ($failed) { exit 1 }
