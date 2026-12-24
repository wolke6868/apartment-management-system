# Billing, payment, water meter and water price tests against the LOCAL test site and the TEST database only.
# It reloads the fake demo data before and after the run (all rows in apartment_test are replaced).
# Expected amounts are worked out by hand from database/seed_demo.sql, not taken from the application.
. "$PSScriptRoot\http-test-common.ps1"

# room 2: rent 3000000 + water 9 m3 (4x9100 + 2x17100 + 3x19100 = 127900) + car 1000000 + cleaning 100000 + 35x6000
$Total2 = '4437900'
# room 1: 3000000 + water 12 m3 (4x9100 + 2x17100 + 6x19100 = 185200) + motorbike 100000 + gym 200000 + 35x6000
$Total1 = '3695200'
# room 4: 5500000 + water 15 m3 (4x9200 + 2x17200 + 9x19200 = 244000) + motorbike 120000 + pool 150000 + 60x7000
$Total4 = '6434000'

function Vn-Now { [TimeZoneInfo]::ConvertTimeBySystemTimeZoneId([DateTime]::UtcNow, 'SE Asia Standard Time') }
function Page($Who, $Room) { (Get-Page $Who "/residents/detail/$Room").Body }
# The amount in the "issue" dialog of the current period.
function Shown($Room) { [regex]::Match((Page $admin $Room), 'id="issueModal"[\s\S]*?name="total_money" value="(\d+)"').Groups[1].Value }
function Confirm-Pay($Who, $Room, $Amount, $Period = $month) {
    Send-Post $Who '/residents/confirm_payment' @{ room_id = $Room; month = $Period; total_money = $Amount }
}
function Issue($Who, $Room, $Amount, $Period = $month) {
    Send-Post $Who '/residents/issue_bill' @{ room_id = $Room; month = $Period; total_money = $Amount }
}
# The seed already holds bills for the current period (legacy for rooms 1 and 2, issued for room 4). Cases that
# need a period without a bill remove them first.
function Open-Period { Sql "DELETE FROM bills WHERE month='$month'" }
function Snapshot($Room, $Period = $month) {
    Val "SELECT CONCAT_WS('/', JSON_VALUE(calculation_snapshot,'$.items.rent'), JSON_VALUE(calculation_snapshot,'$.items.water'), JSON_VALUE(calculation_snapshot,'$.items.vehicle'), JSON_VALUE(calculation_snapshot,'$.items.service'), JSON_VALUE(calculation_snapshot,'$.items.management'), JSON_VALUE(calculation_snapshot,'$.total'), JSON_VALUE(calculation_snapshot,'$.period')) FROM bills WHERE room_id=$Room AND month='$Period'"
}
# The same request from two signed-in people at once. Returns the number of responses that were not a redirect.
function Send-Twice([string]$Path, [hashtable]$Form) {
    $pending = foreach ($w in $admin, $mgr) {
        $req = [Net.HttpWebRequest]::Create("$Base$Path")
        $req.Method = 'POST'; $req.AllowAutoRedirect = $false; $req.CookieContainer = $w.Jar; $req.Proxy = $null
        $req.ContentType = 'application/x-www-form-urlencoded'
        $fields = @{ csrf_token = $w.Token }
        foreach ($k in $Form.Keys) { $fields[$k] = $Form[$k] }
        $bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Query $fields))
        $req.ContentLength = $bytes.Length
        $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length)
        @{ Request = $req; Stream = $s }
    }
    $bad = 0
    foreach ($p in $pending) { $p.Stream.Close(); $p.Async = $p.Request.BeginGetResponse($null, $null) }
    foreach ($p in $pending) { $res = $p.Request.EndGetResponse($p.Async); if ([int]$res.StatusCode -ne 302) { $bad++ }; $res.Close() }
    foreach ($w in $admin, $mgr) { $null = Page $w 2 }
    return $bad
}
function Save-Water($Who, $Room, [hashtable]$Fields) {
    $form = @{ room_id = $Room; month = $month }
    foreach ($k in $Fields.Keys) { $form[$k] = $Fields[$k] }
    Send-Post $Who '/residents/save_utility' $form
}
function Bill($Room, $Period = $month) { Val "SELECT CONCAT_WS('|', status, total_money, IF(paid_at IS NULL, 'unpaid', 'paid')) FROM bills WHERE room_id=$Room AND month='$Period'" }
function Reading($Room, $Period = $month) { Val "SELECT CONCAT_WS('|', water_old, water_new) FROM utility_readings WHERE apartment_id=$Room AND month='$Period'" }
function Prices($Where) { Val "SELECT GROUP_CONCAT(CONCAT_WS('/', price_lv1, price_lv2, price_lv3) ORDER BY id) FROM utility_prices WHERE $Where" }
function Check([string]$Group, [string]$Case, [bool]$Ok, [string]$Detail = '') { Add-Result $Group $Case $Ok $Detail }

# The bill of $Room cannot be confirmed: no button, a reason on the page, and a forged request records nothing.
function Check-Blocked([string]$Case, $Room, [string]$Reason) {
    $body = Page $admin $Room
    $before = Get-Sum
    $null = Issue $admin $Room 1000000
    $after = Page $admin $Room
    Check 'incomplete' "$Case -> no total, cannot be issued" ($body -notmatch 'id="issueModal"' -and $body -match 'id="bill-problems"' -and
        $body -match $Reason -and (Get-Sum) -eq $before -and $after -match 'chưa đủ dữ liệu') "reason '$Reason'"
}

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $vn = [TimeZoneInfo]::ConvertTimeBySystemTimeZoneId([DateTime]::UtcNow, 'SE Asia Standard Time')
    $month = $vn.ToString('yyyy-MM')
    $prev = $vn.AddMonths(-1).ToString('yyyy-MM')
    $older = $vn.AddMonths(-2).ToString('yyyy-MM')
    $next = $vn.AddMonths(1).ToString('yyyy-MM')
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'

    # ------------------------------------------------------------ pure calculations and periods
    foreach ($line in & 'E:\xampp\php\php.exe' "$PSScriptRoot\test-billing-units.php") {
        $part = $line -split "`t"
        if ($part.Count -lt 3) { Check 'units' "unexpected output: $line" $false; continue }
        Check 'units' $part[1] ($part[0] -eq 'PASS') $part[2]
    }
    Check 'units' 'unit script finished without error' ($LASTEXITCODE -eq 0) "exit $LASTEXITCODE"

    # ------------------------------------------------------------ totals
    Open-Period
    Check 'total' 'room 2: rent, water tiers, car, service, area fee' ((Shown 2) -eq $Total2) (Shown 2)
    Check 'total' 'room 1: rent, water tiers, motorbike, service, area fee' ((Shown 1) -eq $Total1) (Shown 1)
    Check 'total' 'room 4 uses the prices and parking fees of its own building' ((Shown 4) -eq $Total4) (Shown 4)
    Sql "UPDATE utility_readings SET water_new=8 WHERE apartment_id=2 AND month='$month'"
    Check 'total' 'no water used -> water 0, total without it' ((Shown 2) -eq '4310000') (Shown 2)
    Sql "UPDATE utility_readings SET water_new=17 WHERE apartment_id=2 AND month='$month'"
    Sql 'INSERT INTO apartment_services (apartment_id, service_id) VALUES (2, 2)'
    Check 'total' 'a service registered twice is charged once' ((Shown 2) -eq $Total2) (Shown 2)
    Sql 'DELETE FROM apartment_services WHERE apartment_id=2; INSERT INTO apartment_services (apartment_id, service_id) VALUES (2, 2)'
    Sql 'UPDATE apartments SET area=52.55, management_price=6001 WHERE id=2'
    Check 'total' 'area fee is rounded half up to a whole dong' ((Shown 2) -eq '4543253') (Shown 2)
    Sql 'UPDATE apartments SET area=35, management_price=6000 WHERE id=2'
    Sql "INSERT INTO vehicles (id, resident_id, building_id, basement_id, vehicle_type, license_plate) VALUES (50, 2, 2, 2, 'car', 'OTHER-B')"
    Check 'total' 'a vehicle of the resident in another building is not charged here' ((Shown 2) -eq $Total2) (Shown 2)
    Sql 'DELETE FROM vehicles WHERE id=50'
    Sql 'UPDATE utility_prices SET building_id=99 WHERE id=2'
    Check 'total' 'building without its own prices -> the general row' ((Shown 2) -eq '4437000') (Shown 2)
    Sql 'UPDATE utility_prices SET building_id=1 WHERE id=2'

    # ------------------------------------------------------------ missing or invalid source data
    Sql 'UPDATE apartments SET rent_price=-1 WHERE id=2'
    Check-Blocked 'negative rent' 2 'Giá thuê'
    Sql 'UPDATE apartments SET rent_price=3000000, management_price=NULL WHERE id=2'
    Check-Blocked 'missing management price' 2 'đơn giá quản lý'
    Sql 'UPDATE apartments SET management_price=6000 WHERE id=2; UPDATE services SET price=-5 WHERE id=2'
    Check-Blocked 'negative service price' 2 'Dịch vụ đã đăng ký không hợp lệ'
    Sql 'UPDATE services SET price=100000 WHERE id=2; UPDATE apartment_services SET service_id=3 WHERE apartment_id=2'
    Check-Blocked 'service of another building' 2 'Dịch vụ đã đăng ký không hợp lệ'
    Sql 'UPDATE apartment_services SET service_id=2 WHERE apartment_id=2; UPDATE vehicles SET basement_id=NULL WHERE id=2'
    Check-Blocked 'vehicle without a basement' 2 'chưa thuộc hầm'
    Sql 'UPDATE vehicles SET basement_id=2 WHERE id=2'
    Check-Blocked 'basement of another building' 2 'chưa thuộc hầm'
    Sql 'UPDATE vehicles SET basement_id=1 WHERE id=2; UPDATE apartments SET resident_id=2 WHERE id=3'
    Check-Blocked 'resident with two rooms and a vehicle' 2 'nhiều căn hộ'
    Sql 'UPDATE apartments SET resident_id=NULL WHERE id=3; UPDATE apartments SET resident_id=NULL WHERE id=2'
    Check-Blocked 'no resident' 2 'chưa có cư dân'
    Sql "UPDATE apartments SET resident_id=2 WHERE id=2; DELETE FROM utility_readings WHERE apartment_id=2 AND month='$month'"
    Check-Blocked 'no reading this period' 2 'Chưa ghi chỉ số nước'
    Sql "INSERT INTO utility_readings (apartment_id, month, water_old, water_new) VALUES (2, '$month', 8, 3)"
    Check-Blocked 'closing below opening' 2 'không hợp lệ'
    Sql "UPDATE utility_readings SET water_old=0, water_new=17 WHERE apartment_id=2 AND month='$month'"
    Check-Blocked 'stored opening differs from the previous closing' 2 'không khớp'
    Sql "UPDATE utility_readings SET water_old=8 WHERE apartment_id=2 AND month='$month'; DELETE FROM utility_prices WHERE building_id=1 OR building_id IS NULL"
    Check-Blocked 'no water price' 2 'chưa có đơn giá nước'
    Sql 'INSERT INTO utility_prices (id, building_id, price_lv1, price_lv2, price_lv3) VALUES (1, NULL, 9000, 17000, 19000), (2, 1, 9100, 17100, 19100)'
    Check 'incomplete' 'data restored -> same total again' ((Shown 2) -eq $Total2) (Shown 2)

    # Vietnamese text is written as UTF-8 bytes: the mysql command line does not carry it reliably.
    Sql "UPDATE services SET unit=CONVERT(UNHEX('4CE1BAA76E') USING utf8mb4) WHERE id=2"   # per use
    Check-Blocked 'service priced per use, no quantity recorded' 2 'chưa có số lượng sử dụng'
    Sql "UPDATE services SET unit='kWh' WHERE id=2"
    Check-Blocked 'service priced per unit, no quantity recorded' 2 'chưa có số lượng sử dụng'
    Sql "UPDATE services SET unit=CONVERT(UNHEX('5468C3A16E67') USING utf8mb4) WHERE id=2"   # monthly

    # ------------------------------------------------------------ issuing
    $null = Page $admin 2
    $before = Get-Sum
    foreach ($case in @(@('a lower amount from the client', '1000', $month), @('a higher amount from the client', '99999999', $month),
                        @('no amount', '', $month), @('negative amount', '-4437900', $month), @('decimal amount', '4437900.5', $month),
                        @('previous period', $Total2, $prev), @('an older period', $Total2, $vn.AddMonths(-5).ToString('yyyy-MM')),
                        @('month 13', $Total2, '2026-13'), @('MM-YYYY', $Total2, $vn.ToString('MM-yyyy')), @('future period', $Total2, $next))) {
        $null = Issue $admin 2 $case[1] $case[2]
        Check 'issue' "$($case[0]) -> nothing written" ((Get-Sum) -eq $before)
    }
    $null = Page $admin 2
    $null = Issue $admin 2 '1000'
    Check 'issue' 'changed total -> user is told to look again' ((Page $admin 2) -match 'Tổng tiền đã thay đổi')
    $null = Confirm-Pay $admin 2 $Total2
    Check 'issue' 'a bill that was not issued cannot be collected' ((Get-Sum) -eq $before -and (Page $admin 2) -match 'chưa phát hành hóa đơn')

    $shownBefore = Shown 2
    Sql 'UPDATE apartments SET rent_price=3100000 WHERE id=2'
    $null = Issue $mgr 2 $shownBefore
    Check 'issue' 'price changed after the page was shown -> refused' ((Val "SELECT COUNT(*) FROM bills WHERE room_id=2 AND month='$month'") -eq '0')
    Sql 'UPDATE apartments SET rent_price=3000000 WHERE id=2'

    $r = Issue $mgr 2 $Total2
    Check 'issue' 'issued with the server total, unpaid' ($r.Status -eq 302 -and (Bill 2) -eq "0|$Total2|unpaid") (Bill 2)
    Check 'issue' 'snapshot holds each item of the calculation and the period' ((Snapshot 2) -eq "3000000/127900/1000000/100000/210000/$Total2/$month") (Snapshot 2)
    $age = [int](Val "SELECT ABS(TIMESTAMPDIFF(SECOND, issued_at, '$((Vn-Now).ToString('yyyy-MM-dd HH:mm:ss'))')) FROM bills WHERE room_id=2 AND month='$month'")
    Check 'issue' 'issued_at is Vietnam time' ($age -lt 120) "$age s"
    $json = Val "SELECT calculation_snapshot FROM bills WHERE room_id=2 AND month='$month'"
    Check 'issue' 'snapshot carries no personal data' ($json -notmatch 'Demo|TEST|0000000005|@') $json

    $stored = Val "SELECT CONCAT_WS('|', id, total_money, issued_at, calculation_snapshot) FROM bills WHERE room_id=2 AND month='$month'"
    Start-Sleep -Seconds 1
    $null = Issue $admin 2 $Total2
    Check 'issue' 'issuing again changes nothing and says so' ((Val "SELECT CONCAT_WS('|', id, total_money, issued_at, calculation_snapshot) FROM bills WHERE room_id=2 AND month='$month'") -eq $stored -and (Page $admin 2) -match 'đã được phát hành trước đó')

    Sql 'UPDATE apartments SET rent_price=9000000, area=99, management_price=9999 WHERE id=2; UPDATE services SET price=900000, unit=''kWh'' WHERE id=2; UPDATE basements SET fee_car=5000000 WHERE id=1; UPDATE utility_prices SET price_lv1=50000 WHERE building_id=1'
    $null = Issue $admin 2 $Total2
    $body = Page $admin 2
    Check 'fixed' 'prices, fees and services change after issuing -> bill and snapshot unchanged' ((Val "SELECT CONCAT_WS('|', id, total_money, issued_at, calculation_snapshot) FROM bills WHERE room_id=2 AND month='$month'") -eq $stored)
    Check 'fixed' 'the page shows the stored items, not a recalculation' ($body -match '4,437,900' -and $body -match '3,000,000' -and $body -match '127,900' -and $body -match '1,000,000' -and $body -notmatch '9,000,000' -and $body -notmatch 'id="bill-problems"')
    $before = Get-Sum
    $null = Save-Water $admin 2 @{ water_new = 40 }
    Check 'fixed' 'the meter of an issued period cannot be changed' ((Get-Sum) -eq $before -and (Page $admin 2) -notmatch 'name="water_new"')

    # ------------------------------------------------------------ collecting
    foreach ($case in @(@('a lower amount', '1000'), @('a higher amount', '99999999'), @('no amount', ''), @('today''s recalculated amount', '10000000'))) {
        $null = Confirm-Pay $admin 2 $case[1]
        Check 'payment' "$($case[0]) from the client -> nothing recorded" ((Get-Sum) -eq $before)
    }
    $r = Confirm-Pay $mgr 2 $Total2
    Check 'payment' 'issued bill of this period is collected at the stored total' ($r.Status -eq 302 -and (Bill 2) -eq "1|$Total2|paid") (Bill 2)
    $age = [int](Val "SELECT ABS(TIMESTAMPDIFF(SECOND, paid_at, '$((Vn-Now).ToString('yyyy-MM-dd HH:mm:ss'))')) FROM bills WHERE room_id=2 AND month='$month'")
    Check 'payment' 'paid_at is Vietnam time' ($age -lt 120) "$age s"
    $paidAt = Val "SELECT paid_at FROM bills WHERE room_id=2 AND month='$month'"
    $null = Page $admin 2
    Start-Sleep -Seconds 1
    $null = Confirm-Pay $admin 2 $Total2
    Check 'payment' 'confirming again changes nothing' ((Bill 2) -eq "1|$Total2|paid" -and (Val "SELECT paid_at FROM bills WHERE room_id=2 AND month='$month'") -eq $paidAt)
    Check 'payment' 'second confirmation is reported' ((Page $admin 2) -match 'đã được xác nhận thu trước đó')
    Check 'payment' 'a paid bill still shows its stored items' ((Page $admin 2) -match '127,900')

    # ------------------------------------------------------------ earlier periods (seed: room 2 owes an issued bill)
    $body = Page $admin 2
    Check 'earlier' 'the unpaid bill of last month is listed with a confirm button' ($body -match 'id="earlier-bills"' -and $body -match "name=`"month`" value=`"$prev`"" -and $body -match '4,418,800')
    $before = Get-Sum
    $null = Confirm-Pay $admin 2 '1' $prev
    Check 'earlier' 'wrong amount -> nothing recorded' ((Get-Sum) -eq $before)
    # The resident leaves. (The profile itself can no longer be deleted: it owns issued bills.)
    Sql "UPDATE apartments SET resident_id=NULL, status='available' WHERE id=2"
    $null = Confirm-Pay $mgr 2 4418800 $prev
    Check 'earlier' 'issued bill of last month is collected, even after the resident left' ((Bill 2 $prev) -eq '1|4418800|paid') (Bill 2 $prev)
    Check 'earlier' 'the current bill is untouched by it' ((Bill 2) -eq "1|$Total2|paid")

    # ------------------------------------------------------------ legacy bills (no calculation stored)
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'
    $body = Page $admin 2
    Check 'legacy' 'unpaid legacy bill of this period shows as needing verification, with no action' ($body -match 'CẦN XÁC MINH' -and $body -notmatch 'name="total_money" value="3350000"' -and $body -notmatch 'id="issueModal"')
    $before = Get-Sum
    $null = Confirm-Pay $admin 2 3350000
    Check 'legacy' 'it cannot be collected' ((Get-Sum) -eq $before -and (Page $admin 2) -match 'cần xác minh')
    $null = Issue $admin 2 $Total2
    Check 'legacy' 'issuing does not overwrite it' ((Get-Sum) -eq $before)
    $null = Confirm-Pay $admin 1 3290000 $older
    Check 'legacy' 'unpaid legacy bill of an earlier period cannot be collected' ((Get-Sum) -eq $before -and (Bill 1 $older) -eq '0|3290000|unpaid')
    $body = Page $admin 1
    Check 'legacy' 'paid legacy bills keep their total and show no invented items' ($body -match '3,320,000' -and $body -match 'không lưu chi tiết' -and $body -notmatch 'fa-broom"></i> Phí Quản lý:</span>')
    Sql "UPDATE bills SET total_money=1 WHERE id=6"
    $before = Get-Sum
    $null = Confirm-Pay $admin 4 1
    Check 'legacy' 'a bill that no longer matches its snapshot is not collected' ((Get-Sum) -eq $before -and (Page $admin 4) -match 'CẦN XÁC MINH')
    Sql "UPDATE bills SET total_money=6434000, issued_at=NULL WHERE id=6"
    $before = Get-Sum
    $null = Confirm-Pay $admin 4 6434000
    Check 'legacy' 'a snapshot without issued_at is not collected' ((Get-Sum) -eq $before)
    Sql "UPDATE bills SET issued_at=NOW() WHERE id=6"

    # ------------------------------------------------------------ who may issue and collect
    $resident = New-User 'resident' 'resident1@example.test'
    $guest = New-Guest
    Open-Period
    $before = Get-Sum
    foreach ($w in $resident, $guest) {
        $a = Issue $w 2 $Total2
        $b = Confirm-Pay $w 2 4418800 $prev
        Check 'access' "$($w.Name) cannot issue or collect" ((Get-Sum) -eq $before -and $a.Status -in 302, 403 -and $b.Status -in 302, 403) "$($a.Status)/$($b.Status)"
    }
    $a = Issue $mgr 4 $Total4
    $b = Confirm-Pay $mgr 4 6376400 $prev
    Check 'access' 'manager A cannot issue or collect in building B' ((Get-Sum) -eq $before -and $a.Status -eq 403 -and $b.Status -eq 403) "$($a.Status)/$($b.Status)"
    $a = Send-Request $admin 'POST' '/residents/issue_bill' @{ room_id = 2; month = $month; total_money = $Total2 }
    $b = Send-Request $admin 'GET' "/residents/issue_bill?room_id=2&month=$month&total_money=$Total2"
    Check 'access' 'issuing needs a CSRF token and POST' ((Get-Sum) -eq $before -and $a.Status -eq 403 -and $b.Status -eq 405) "$($a.Status)/$($b.Status)"

    # ------------------------------------------------------------ concurrency and rollback
    $bad = 0
    foreach ($round in 1..6) {
        Sql "DELETE FROM bills WHERE room_id=2 AND month='$month'"
        $bad += Send-Twice '/residents/issue_bill' @{ room_id = 2; month = $month; total_money = $Total2 }
        if ((Val "SELECT CONCAT_WS('|', COUNT(*), MAX(status), MAX(total_money)) FROM bills WHERE room_id=2 AND month='$month'") -ne "1|0|$Total2") { $bad++ }
        $bad += Send-Twice '/residents/confirm_payment' @{ room_id = 2; month = $month; total_money = $Total2 }
        if ((Val "SELECT CONCAT_WS('|', COUNT(*), MAX(status), MAX(total_money)) FROM bills WHERE room_id=2 AND month='$month'") -ne "1|1|$Total2") { $bad++ }
    }
    Check 'concurrency' 'two simultaneous issues, then two confirmations, 6 rounds -> one bill, paid once' ($bad -eq 0) "$bad bad"

    # Another transaction holds the room and pays first: the request must wait and then see "already paid".
    Sql "UPDATE bills SET status=0, paid_at=NULL WHERE room_id=2 AND month='$month'"
    $hold = "$Repo\.runtime\run\hold.sql"
    Set-Content $hold "BEGIN; SELECT id FROM apartments WHERE id=2 FOR UPDATE; DO SLEEP(4); UPDATE bills SET status=1, paid_at='2000-01-01 00:00:00' WHERE room_id=2 AND month='$month'; COMMIT;" -Encoding ASCII
    $holder = Start-Process cmd -ArgumentList "/c `"`"$MysqlBin\mysql.exe`" `"--defaults-file=$RootCnf`" apartment_test < `"$hold`"`"" -WindowStyle Hidden -PassThru
    Start-Sleep -Milliseconds 1500
    $watch = [Diagnostics.Stopwatch]::StartNew()
    $null = Confirm-Pay $admin 2 $Total2
    $watch.Stop()
    $holder.WaitForExit()
    Remove-Item $hold
    $kept = Val "SELECT paid_at FROM bills WHERE room_id=2 AND month='$month'"
    Check 'concurrency' 'confirmation waits for the lock and keeps the first paid_at' ($watch.ElapsedMilliseconds -ge 1500 -and $kept -eq '2000-01-01 00:00:00') "$($watch.ElapsedMilliseconds) ms, $kept"

    foreach ($case in @(@('issuing', 'INSERT'), @('collecting', 'UPDATE'))) {
        $null = Page $admin 2
        if ($case[1] -eq 'INSERT') { Sql "DELETE FROM bills WHERE room_id=2 AND month='$month'" }
        else { $null = Issue $admin 2 $Total2; $null = Page $admin 2 }
        Sql "CREATE TRIGGER apartment_test.test_fail_bill AFTER $($case[1]) ON apartment_test.bills FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test'"
        try {
            $before = Get-Sum
            $r = if ($case[1] -eq 'INSERT') { Issue $admin 2 $Total2 } else { Confirm-Pay $admin 2 $Total2 }
            Check 'rollback' "failure while $($case[0]) -> nothing changed, user is told" ($r.Status -eq 302 -and (Get-Sum) -eq $before -and (Page $admin 2) -match 'không ghi nhận được') "status $($r.Status)"
        } finally { Sql 'DROP TRIGGER apartment_test.test_fail_bill' }
    }
    # ------------------------------------------------------------ water meter
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'
    Sql "DELETE FROM bills WHERE id=5"   # room 2: no bill yet, so the meter is open

    $before = Get-Sum
    foreach ($case in @(@('paid period', 1, @{ water_new = 40 }), @('closing below opening', 2, @{ water_new = 7 }),
                        @('negative closing', 2, @{ water_new = '-1' }), @('decimal closing', 2, @{ water_new = '20.5' }),
                        @('text closing', 2, @{ water_new = 'abc' }), @('huge closing', 2, @{ water_new = '99999999' }),
                        @('empty form', 2, @{ water_new = '' }))) {
        $null = Save-Water $admin $case[1] $case[2]
        Check 'water' "$($case[0]) -> refused" ((Get-Sum) -eq $before)
    }
    $null = Send-Post $admin '/residents/save_utility' @{ room_id = 2; month = $prev; water_new = 30 }
    Check 'water' 'previous period -> refused' ((Get-Sum) -eq $before)

    $null = Save-Water $mgr 2 @{ water_new = 20; water_old = 0 }
    Check 'water' 'opening comes from the previous closing, not from the client' ((Reading 2) -eq '8|20') (Reading 2)
    Check 'water' 'one row per apartment and period' ((Val "SELECT COUNT(*) FROM utility_readings WHERE apartment_id=2 AND month='$month'") -eq '1')
    $body = Page $admin 2
    Check 'water' 'page shows old, new and consumption' ($body -match 'id="water_opening"[^>]*value="8"' -and $body -match 'name="water_new"[^>]*value="20"' -and $body -match 'id="water_usage"[^>]*value="12"')
    $null = Page $mgr 2
    $null = Save-Water $mgr 2 @{ water_new = 7 }
    Check 'water' 'the refusal explains the lowest accepted value' ((Page $mgr 2) -match 'không được nhỏ hơn chỉ số cũ \(8\)')
    Sql "UPDATE utility_readings SET water_old=0 WHERE apartment_id=2 AND month='$month'"
    $null = Save-Water $mgr 2 @{ water_new = 17 }
    Check 'water' 'a row saved by the old code (opening 0) is corrected by saving again' ((Reading 2) -eq '8|17') (Reading 2)
    Sql "UPDATE utility_readings SET water_old=0 WHERE apartment_id=1 AND month='$month'"
    $before = Get-Sum
    $body = Page $admin 1
    Check 'water' 'mismatch on a paid period is shown, and nothing is changed by itself' ($body -match 'id="water-warning"' -and $body -notmatch 'name="water_new"' -and (Get-Sum) -eq $before)
    Sql "UPDATE utility_readings SET water_old=10 WHERE apartment_id=1 AND month='$month'"

    # Room 5 has no history at all.
    $before = Get-Sum
    $null = Save-Water $admin 5 @{ water_new = 105 }
    Check 'water' 'no history and no opening value -> refused' ((Get-Sum) -eq $before)
    Check 'water' 'no history -> the page asks for the opening value' ((Page $admin 5) -match 'name="water_old"')
    $null = Save-Water $admin 5 @{ water_new = 99; water_old = 100 }
    Check 'water' 'no history, closing below the typed opening -> refused' ((Get-Sum) -eq $before)
    $null = Save-Water $admin 5 @{ water_new = 105; water_old = 100 }
    Check 'water' 'no history, opening and closing accepted' ((Reading 5) -eq '100|105') (Reading 5)

    # A gap: nothing for the previous month, an older reading exists.
    Sql "UPDATE utility_readings SET month='2020-01' WHERE apartment_id=2 AND month='$prev'; DELETE FROM utility_readings WHERE apartment_id=2 AND month='$month'"
    $before = Get-Sum
    $null = Save-Water $admin 2 @{ water_new = 30; water_old = 5 }
    Check 'water' 'gap: opening below the last known closing -> refused' ((Get-Sum) -eq $before)
    $null = Save-Water $admin 2 @{ water_new = 30 }
    Check 'water' 'gap: the missing value is not invented' ((Get-Sum) -eq $before)
    $null = Save-Water $admin 2 @{ water_new = 30; water_old = 25 }
    Check 'water' 'gap: typed opening accepted' ((Reading 2) -eq '25|30') (Reading 2)

    Sql "INSERT INTO utility_readings (apartment_id, month, water_old, water_new) VALUES (2, '2099-01', 30, 31)"
    $before = Get-Sum
    $null = Save-Water $admin 2 @{ water_new = 33; water_old = 25 }
    Check 'water' 'a later period exists -> this one cannot change' ((Get-Sum) -eq $before)

    # ------------------------------------------------------------ water prices per building
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'
    $new = @{ price_lv1 = 9500; price_lv2 = 17500; price_lv3 = 19500 }
    Sql "DELETE FROM bills WHERE id=5"

    $before = Get-Sum
    foreach ($bad in '-1', '1.5', 'abc', '', '99999999') {
        $null = Save-Water $admin 2 @{ water_new = ''; price_lv1 = $bad; price_lv2 = 17500; price_lv3 = 19500 }
        Check 'price' "price '$bad' -> refused" ((Get-Sum) -eq $before)
    }
    $null = Save-Water $mgr 4 $new
    Check 'price' 'manager A cannot touch building B' ((Get-Sum) -eq $before)
    $null = Save-Water $mgr 2 (@{ water_new = 18 } + $new)
    Check 'price' 'manager: reading saved, prices unchanged' ((Reading 2) -eq '8|18' -and (Prices 'building_id=1') -eq '9100/17100/19100') (Prices 'building_id=1')
    Check 'price' 'manager can read the prices of the building' ((Page $mgr 2) -match 'name="price_lv1"[^>]*readonly[^>]*value="9100"')

    $null = Save-Water $admin 1 (@{ water_new = '' } + $new)
    Check 'price' 'admin changes prices even when the period of the room is paid' ((Prices 'building_id=1') -eq '9500/17500/19500') (Prices 'building_id=1')
    Check 'price' 'other building and general row unchanged' ((Prices 'building_id=2') -eq '9200/17200/19200' -and (Prices 'building_id IS NULL') -eq '9000/17000/19000')
    Check 'price' 'paid and issued bills unchanged' ((Bill 1) -eq '1|3320000|paid' -and (Bill 2 $prev) -eq '0|4418800|unpaid')
    Sql "DELETE FROM bills WHERE id=6"
    Check 'price' 'other building bill unchanged' ((Shown 4) -eq $Total4) (Shown 4)
    Sql 'DELETE FROM utility_prices WHERE building_id=1'
    $null = Save-Water $admin 2 (@{ water_new = '' } + $new)
    Check 'price' 'building without a row gets its own one' ((Prices 'building_id=1') -eq '9500/17500/19500' -and (Val 'SELECT COUNT(*) FROM utility_prices') -eq '3') (Prices 'building_id=1')
}
finally {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}
exit (Complete-Run 'billing-tests.csv')
