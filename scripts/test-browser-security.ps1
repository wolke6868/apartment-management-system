# Uses the pages in a real browser (the installed Edge, headless) after the CSRF and XSS changes: forms,
# vehicle lists built by script, modals, flash messages, and the local libraries (jQuery, DataTables,
# SweetAlert2, Selectize, Chart.js, fonts). No host other than 127.0.0.1 can be resolved: what needs the
# online address API is reported BLOCKED, not passed. Behaviour only, not layout.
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
INSERT INTO users (fullname,email,phone,password,avatar,role) VALUES $(@(1..12 | ForEach-Object { "('ZZ Paging {0:D2}','zz.page{0}@example.test','00000007{0:D2}','x','','manager')" -f $_ }) -join ',');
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
    $drawn = '(function () { var c = document.getElementById("ID"); return !!(window.Chart && c && Chart.getChart(c) && c.width > 0); })()'
    Show '/dashboard'
    Add-Result 'admin dashboard chart is drawn' ((Wait-For $drawn.Replace('ID', 'buildingPieChart')) -eq $true)
    foreach ($font in '400 16px Quicksand', '900 16px "Font Awesome 6 Free"') {
        $n = Eval-Js "document.fonts.load('$font').then(function (f) { return f.filter(function (x) { return x.status === 'loaded'; }).length; })"
        Add-Result "local font is loaded: $font" ($n -gt 0) "$n faces"
    }
    $links = @(Eval-Js '[].map.call(document.querySelectorAll(".nav-links a, .sidebar a"), function (a) { return a.getAttribute("href"); }).filter(function (h) { return h && h.indexOf("http") === 0; })' | Select-Object -Unique)
    $broken = @($links | Where-Object { Open-Page $_.Substring($Base.Length); (Eval-Js 'location.pathname') -match '/users/login' -or (Text 'body') -match 'Fatal error|Warning:' })
    Add-Result "admin menu links open ($($links.Count))" ($links.Count -ge 3 -and $broken.Count -eq 0) ($broken -join ' ')

    Show '/buildings/add'
    $typed = "ZZ Browser $Vi & <Tower> 'B'"
    # The address API is unreachable here, so the form must offer manual entry by itself.
    Add-Result 'libraries of the address form are loaded from this server' ((Eval-Js '!!(window.jQuery && window.Selectize && document.querySelectorAll(".selectize-control").length === 3)') -eq $true)
    Add-Result 'address API unreachable: manual entry appears' ((Wait-For "document.getElementById('full_address').type === 'text' && document.getElementById('address_picker').style.display === 'none'") -eq $true)
    Fill @{ name = $typed; address = "12 $Vi"; total_floors = '3'; total_basements = '2'; room_prefix = 'ZB' }
    Submit "document.querySelector('[name=name]').form.requestSubmit()"
    Add-Result 'add building form stores the text unchanged' ((Val "SELECT HEX(name) FROM buildings WHERE room_prefix='ZB'") -eq (Hex $typed))
    Add-Result 'manual address is stored unchanged' ((Val "SELECT HEX(address) FROM buildings WHERE room_prefix='ZB'") -eq (Hex "12 $Vi"))
    Show '/buildings'
    Add-Result 'building list shows Vietnamese and special characters as text' ((Text 'body').Contains($typed) -and (Text 'body').Contains($Name))
    Test-Inert 'building list'
    # Stubbed answers: this proves the page code only, not the external service.
    $stub = 'window.fetch = function (u) { var d = u.indexOf("/p/") > 0 ? { districts: [{ code: 2, name: "ZZ District" }] } : u.indexOf("/d/") > 0 ? { wards: [{ code: 3, name: "ZZ Ward" }] } : [{ code: 1, name: "ZZ Province" }]; return Promise.resolve({ ok: true, json: function () { return Promise.resolve(d); } }); };'
    $script = (Invoke-Cdp 'Page.addScriptToEvaluateOnNewDocument' @{ source = $stub }).identifier
    Show '/buildings/add'
    $null = Eval-Js 'document.getElementById("province").selectize.setValue("1"); true'
    $null = Wait-For 'Object.keys(document.getElementById("district").selectize.options).length === 1'
    $null = Eval-Js 'document.getElementById("district").selectize.setValue("2"); true'
    $null = Wait-For 'Object.keys(document.getElementById("ward").selectize.options).length === 1'
    $null = Eval-Js 'document.getElementById("ward").selectize.setValue("3"); true'
    Add-Result 'address selector builds the address (stubbed API answers)' ((Eval-Js 'document.getElementById("full_address").value') -eq 'ZZ Ward, ZZ District, ZZ Province') (Eval-Js 'document.getElementById("full_address").value')
    $null = Eval-Js 'document.getElementById("address_manual").click(); true'
    Add-Result 'manual entry button keeps the chosen address editable' ((Eval-Js 'var i = document.getElementById("full_address"); i.type + "|" + i.required + "|" + i.value') -eq 'text|true|ZZ Ward, ZZ District, ZZ Province')
    $null = Invoke-Cdp 'Page.removeScriptToEvaluateOnNewDocument' @{ identifier = $script }
    Add-Blocked 'province/district/ward selector with the real API' 'external service; not reachable in the test browser by design'

    $doomed = Val "SELECT id FROM buildings WHERE room_prefix='ZB'"
    Show '/buildings/add'
    Fill @{ name = 'ZZ To Delete'; address = 'x'; total_floors = '1'; total_basements = '0'; room_prefix = 'ZD' }
    Submit "document.querySelector('[name=name]').form.requestSubmit()"
    $doomed = Val "SELECT id FROM buildings WHERE room_prefix='ZD'"
    Show '/buildings'
    $null = Eval-Js "confirmDelete($doomed); true"
    Add-Result 'delete building: SweetAlert2 dialog opens' ((Wait-For '!!document.querySelector(".swal2-popup .swal2-confirm")') -eq $true)
    $null = Eval-Js 'document.querySelector(".swal2-cancel").click(); true'
    Start-Sleep -Milliseconds 500
    Add-Result 'delete building: cancel keeps it' ((Val "SELECT COUNT(*) FROM buildings WHERE id=$doomed") -eq '1')
    $null = Eval-Js "confirmDelete($doomed); true"
    $null = Wait-For '!!document.querySelector(".swal2-popup .swal2-confirm")'
    Submit 'document.querySelector(".swal2-confirm").click()'
    Add-Result 'delete building: confirm removes it' ((Val "SELECT COUNT(*) FROM buildings WHERE id=$doomed") -eq '0')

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

    Show '/managers'
    $rows = 'document.querySelectorAll("#globalManagersTable tbody tr").length'
    $first = 'document.querySelector("#globalManagersTable tbody tr").textContent.replace(/\s+/g, " ")'
    Add-Result 'managers table is paged by DataTables' ((Eval-Js $rows) -eq 10 -and (Eval-Js '!!document.querySelector(".dataTables_paginate")') -eq $true) "$(Eval-Js $rows) rows"
    $before = Eval-Js $first
    $null = Eval-Js 'document.querySelector(".paginate_button.next").click(); true'
    Add-Result 'managers table: next page' ((Eval-Js $first) -ne $before)
    $null = Eval-Js 'var s = document.getElementById("customSearch"); s.value = "zz.page7@example.test"; jQuery(s).trigger("keyup"); true'
    Add-Result 'managers table: search' ((Eval-Js $rows) -eq 1 -and (Eval-Js $first).Contains('ZZ Paging 07')) "$(Eval-Js $rows) rows"
    $null = Eval-Js 'var s = document.getElementById("customSearch"); s.value = "ZZ Paging"; jQuery(s).trigger("keyup"); true'
    $column = '(function () { var t = jQuery("#globalManagersTable").DataTable(); var h = [].filter.call(t.table().header().querySelectorAll("th"), function (x) { return x.classList.contains("sorting") || /sorting_/.test(x.className); }); return h.length; })()'
    $byName = '[].findIndex.call(document.querySelectorAll("#globalManagersTable tbody tr:first-child td"), function (td) { return td.textContent.indexOf("ZZ Paging") >= 0; })'
    $i = Eval-Js $byName
    $head = "document.querySelectorAll('#globalManagersTable thead th')[$i]"
    $null = Eval-Js "$head.click(); true"
    $one = Eval-Js $first
    $null = Eval-Js "$head.click(); true"
    Add-Result 'managers table: sort both ways' ($one -ne (Eval-Js $first) -and "$one$(Eval-Js $first)" -match 'ZZ Paging 01' -and "$one$(Eval-Js $first)" -match 'ZZ Paging 12') "$one / $(Eval-Js $first)"

    Show '/managers/add'
    Fill @{ fullname = "ZZ $Vi Manager"; phone = '0000000951'; email = 'zz.browser@example.test' }
    Submit "document.querySelector('[name=fullname]').form.requestSubmit()"
    Add-Result 'add manager form shows the temporary password once' ((Text '.temp-password').Length -eq 20)
    $managerId = Val "SELECT id FROM users WHERE phone='0000000951'"
    Show '/managers/assign/1'
    Submit "document.querySelector('input[name=assign_id][value=""$managerId""]').form.requestSubmit()"
    Add-Result 'assign manager button' ((Val "SELECT COUNT(*) FROM building_managers WHERE manager_id=$managerId") -eq '1')
    # The button opens a SweetAlert2 dialog first.
    $null = Eval-Js "document.querySelector('input[name=remove_id][value=""$managerId""]').form.querySelector('[type=submit]').click(); true"
    Add-Result 'remove manager: confirmation dialog opens' ((Wait-For '!!document.querySelector(".swal2-popup .swal2-confirm")') -eq $true)
    Submit 'document.querySelector(".swal2-confirm").click()'
    Add-Result 'remove manager button on the assign page' ((Val "SELECT CONCAT(COUNT(*)) FROM building_managers WHERE manager_id=$managerId") -eq '0' -and (Val "SELECT COUNT(*) FROM users WHERE id=$managerId") -eq '1')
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
    Show '/apartments?building_id=1'
    Add-Result 'manager apartment chart is drawn' ((Wait-For $drawn.Replace('ID', 'statusChart')) -eq $true)
    $links = @(Eval-Js '[].map.call(document.querySelectorAll(".sidebar a, aside a"), function (a) { return a.getAttribute("href"); }).filter(function (h) { return h && h.indexOf("http") === 0; })' | Select-Object -Unique)
    $broken = @($links | Where-Object { Open-Page $_.Substring($Base.Length); (Eval-Js 'location.pathname') -match '/users/login' -or (Text 'body') -match 'Fatal error|Warning:' })
    Add-Result "manager menu links open ($($links.Count))" ($links.Count -ge 2 -and $broken.Count -eq 0) ($broken -join ' ')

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
    Add-Result 'paid room: reading is locked, no confirm button' ((Eval-Js "!document.querySelector('[name=water_new]') && !document.querySelector('[name=total_money]')") -eq $true)

    Show '/apartments/dashboard/1'
    Add-Result 'apartment dashboard shows the room and its recorded total' ((Text 'body').Contains('Demo Tower A-101') -and (Text '.bill-total').Length -gt 0 -and (Text 'body').Contains('3,320,000'))
    Test-Inert 'apartment dashboard'

    # Room 2 has a legacy bill for this period in the seed: remove it to issue a new one.
    Invoke-TestSql "DELETE FROM bills WHERE id=5" 'apartment_test' | Out-Null
    Show '/residents/detail/2'
    Fill @{ water_new = '31' }
    Submit "document.querySelector('[name=water_new]').form.requestSubmit()"
    Add-Result 'water reading form' ((Val "SELECT CONCAT(water_old,0x2F,water_new) FROM utility_readings WHERE apartment_id=2 ORDER BY month DESC LIMIT 1") -eq '8/31')
    Add-Result 'room page shows consumption and the new total' ((Eval-Js "document.getElementById('water_usage').value") -eq '23' -and (Text '.total-bill-display').Contains('4,705,300')) (Text '.total-bill-display')
    $null = Eval-Js "document.querySelector('#bill-card .btn-confirm-pay').click(); true"
    Add-Result 'issue dialog shows the amount' ((Eval-Js "document.getElementById('issueModal').style.display") -eq 'flex' -and (Text '#issueModal').Contains('4,705,300'))
    Submit "document.querySelector('#issueModal [type=submit]').click()"
    Add-Result 'issuing stores the amount shown, unpaid' ((Val "SELECT CONCAT(status,0x2F,total_money) FROM bills WHERE room_id=2 ORDER BY month DESC LIMIT 1") -eq '0/4705300' -and (Eval-Js "!document.querySelector('[name=water_new]')") -eq $true)
    $null = Eval-Js "document.querySelector('#bill-card .btn-confirm-pay').click(); true"
    Add-Result 'payment confirmation dialog shows the amount' ((Eval-Js "document.getElementById('paymentConfirmModal').style.display") -eq 'flex' -and (Text '#paymentConfirmModal').Contains('4,705,300'))
    Submit "document.querySelector('#paymentConfirmModal [type=submit]').click()"
    Add-Result 'payment confirmation records the amount shown' ((Val "SELECT CONCAT(status,0x2F,total_money) FROM bills WHERE room_id=2 ORDER BY month DESC LIMIT 1") -eq '1/4705300' -and (Eval-Js "!document.getElementById('paymentConfirmModal')") -eq $true)
    Show '/residents/detail/2'
    $null = Eval-Js 'window.confirm = function () { return true; }; true'
    Submit "document.querySelector('#earlier-bills button[data-confirm]').click()"
    Add-Result 'earlier bill: collected from the list' ((Val "SELECT CONCAT(status,0x2F,total_money) FROM bills WHERE room_id=2 ORDER BY month LIMIT 1") -eq '1/4418800')
    Show '/apartments?building_id=1'
    Submit "document.querySelector('a[href`$=""/apartments/dashboard/2""]').click()"
    Add-Result 'apartment list link opens the room dashboard' ((Eval-Js 'location.pathname') -match '/apartments/dashboard/2$' -and (Text 'body').Contains('Demo Tower A-102'))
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

$Results | Export-Csv "$Repo\.runtime\logs\browser-security-results.csv" -NoTypeInformation -Encoding UTF8
$failed = @($Results | Where-Object Result -eq 'FAIL')
$blocked = @($Results | Where-Object Result -eq 'BLOCKED')
$Results | ForEach-Object { "$($_.Result)  $($_.Test)  $($_.Detail)" }
"TOTAL PASS=$($Results.Count - $failed.Count - $blocked.Count) FAIL=$($failed.Count) BLOCKED=$($blocked.Count) of $($Results.Count)"
if ($failed) { exit 1 }
