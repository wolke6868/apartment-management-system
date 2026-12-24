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

function Page($Who, $Room) { (Get-Page $Who "/residents/detail/$Room").Body }
function Shown($Room) { [regex]::Match((Page $admin $Room), 'name="total_money" value="(\d+)"').Groups[1].Value }
function Confirm-Pay($Who, $Room, $Amount, $Period = $month) {
    Send-Post $Who '/residents/confirm_payment' @{ room_id = $Room; month = $Period; total_money = $Amount }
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
    $null = Confirm-Pay $admin $Room 1000000
    $after = Page $admin $Room
    Check 'incomplete' "$Case -> no total, not confirmable" ($body -notmatch 'name="total_money"' -and $body -match 'id="bill-problems"' -and
        $body -match $Reason -and (Get-Sum) -eq $before -and $after -match 'chưa đủ dữ liệu') "reason '$Reason'"
}

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $vn = [TimeZoneInfo]::ConvertTimeBySystemTimeZoneId([DateTime]::UtcNow, 'SE Asia Standard Time')
    $month = $vn.ToString('yyyy-MM')
    $prev = $vn.AddMonths(-1).ToString('yyyy-MM')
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
    Check 'total' 'room 2: rent, water tiers, car, service, area fee' ((Shown 2) -eq $Total2) (Shown 2)
    Sql 'UPDATE bills SET status=0, paid_at=NULL WHERE id=4'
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

    # ------------------------------------------------------------ payment
    $before = Get-Sum
    foreach ($case in @(@('a lower amount from the client', '1000', $month), @('a higher amount from the client', '99999999', $month),
                        @('no amount', '', $month), @('negative amount', '-4437900', $month), @('decimal amount', '4437900.5', $month),
                        @('previous period', $Total2, $prev), @('month 13', $Total2, '2026-13'), @('MM-YYYY', $Total2, $vn.ToString('MM-yyyy')),
                        @('future period', $Total2, $vn.AddMonths(1).ToString('yyyy-MM')))) {
        $null = Confirm-Pay $admin 2 $case[1] $case[2]
        Check 'payment' "$($case[0]) -> nothing recorded" ((Get-Sum) -eq $before)
    }
    $null = Confirm-Pay $admin 2 '1000'
    Check 'payment' 'changed total -> user is told to look at the bill again' ((Page $admin 2) -match 'Tổng tiền đã thay đổi')
    $shownBefore = Shown 2
    Sql 'UPDATE apartments SET rent_price=3100000 WHERE id=2'
    $null = Confirm-Pay $mgr 2 $shownBefore
    Check 'payment' 'price changed after the page was shown -> refused' ((Bill 2) -eq '0|3350000|unpaid') (Bill 2)
    Sql 'UPDATE apartments SET rent_price=3000000 WHERE id=2'

    $other = Get-Sum
    $null = Confirm-Pay $mgr 4 $Total4
    Check 'payment' 'manager A cannot confirm a room of building B' ((Get-Sum) -eq $other)

    $r = Confirm-Pay $mgr 2 $Total2
    Check 'payment' 'valid confirmation records the server total' ($r.Status -eq 302 -and (Bill 2) -eq "1|$Total2|paid") (Bill 2)
    $age = [int](Val "SELECT ABS(TIMESTAMPDIFF(SECOND, paid_at, '$([TimeZoneInfo]::ConvertTimeBySystemTimeZoneId([DateTime]::UtcNow, 'SE Asia Standard Time').ToString('yyyy-MM-dd HH:mm:ss'))')) FROM bills WHERE room_id=2 AND month='$month'")
    Check 'payment' 'paid_at is Vietnam time' ($age -lt 120) "$age s"
    $paidAt = Val "SELECT paid_at FROM bills WHERE room_id=2 AND month='$month'"
    Start-Sleep -Seconds 1
    $null = Confirm-Pay $admin 2 $Total2
    Check 'payment' 'confirming again changes nothing' ((Bill 2) -eq "1|$Total2|paid" -and (Val "SELECT paid_at FROM bills WHERE room_id=2 AND month='$month'") -eq $paidAt)
    Check 'payment' 'second confirmation is reported' ((Page $admin 2) -match 'đã được xác nhận thu trước đó')

    Sql 'UPDATE apartments SET rent_price=9000000 WHERE id=2; UPDATE services SET price=900000 WHERE id=2'
    $body = Page $admin 2
    Check 'history' 'a paid bill keeps and shows the recorded total after price changes' ((Bill 2) -eq "1|$Total2|paid" -and $body -match '4,437,900' -and $body -notmatch '9,000,000' -and $body -notmatch 'name="total_money"')
    Sql 'UPDATE apartments SET rent_price=3000000 WHERE id=2; UPDATE services SET price=100000 WHERE id=2'
    Check 'history' 'bills of the previous period are untouched' ((Bill 1 $prev) -eq '1|3300000|paid' -and (Bill 2 $prev) -eq '1|3280000|paid') "$(Bill 1 $prev) $(Bill 2 $prev)"

    # A period without a bill row gets exactly one.
    Sql "DELETE FROM bills WHERE room_id=4 AND month='$month'"
    $null = Confirm-Pay $admin 4 $Total4
    $null = Confirm-Pay $admin 4 $Total4
    Check 'payment' 'no bill row yet -> exactly one is created' ((Val "SELECT COUNT(*) FROM bills WHERE room_id=4 AND month='$month'") -eq '1' -and (Bill 4) -eq "1|$Total4|paid") (Bill 4)

    # Two people confirm at the same time.
    $bad = 0
    foreach ($round in 1..6) {
        Sql "DELETE FROM bills WHERE room_id=2 AND month='$month'"
        $pending = foreach ($w in $admin, $mgr) {
            $req = [Net.HttpWebRequest]::Create("$Base/residents/confirm_payment")
            $req.Method = 'POST'; $req.AllowAutoRedirect = $false; $req.CookieContainer = $w.Jar; $req.Proxy = $null
            $req.ContentType = 'application/x-www-form-urlencoded'
            $bytes = [Text.Encoding]::UTF8.GetBytes((ConvertTo-Query @{ csrf_token = $w.Token; room_id = 2; month = $month; total_money = $Total2 }))
            $req.ContentLength = $bytes.Length
            $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length)
            @{ Request = $req; Stream = $s }
        }
        foreach ($p in $pending) { $p.Stream.Close(); $p.Async = $p.Request.BeginGetResponse($null, $null) }
        foreach ($p in $pending) { $res = $p.Request.EndGetResponse($p.Async); if ([int]$res.StatusCode -ne 302) { $bad++ }; $res.Close() }
        if ((Val "SELECT CONCAT_WS('|', COUNT(*), MAX(status), MAX(total_money)) FROM bills WHERE room_id=2 AND month='$month'") -ne "1|1|$Total2") { $bad++ }
        foreach ($w in $admin, $mgr) { $null = Page $w 2 }
    }
    Check 'concurrency' 'two simultaneous confirmations, 6 rounds -> one paid bill each, no error' ($bad -eq 0) "$bad bad"

    # Another transaction holds the room and pays first: the request must wait and then see "already paid".
    Sql "UPDATE bills SET status=0, paid_at=NULL, total_money=1 WHERE room_id=2 AND month='$month'"
    $hold = "$Repo\.runtime\run\hold.sql"
    Set-Content $hold "BEGIN; SELECT id FROM apartments WHERE id=2 FOR UPDATE; DO SLEEP(4); UPDATE bills SET status=1, total_money=111, paid_at=NOW() WHERE room_id=2 AND month='$month'; COMMIT;" -Encoding ASCII
    $holder = Start-Process cmd -ArgumentList "/c `"`"$MysqlBin\mysql.exe`" `"--defaults-file=$RootCnf`" apartment_test < `"$hold`"`"" -WindowStyle Hidden -PassThru
    Start-Sleep -Milliseconds 1500
    $watch = [Diagnostics.Stopwatch]::StartNew()
    $null = Confirm-Pay $admin 2 $Total2
    $watch.Stop()
    $holder.WaitForExit()
    Remove-Item $hold
    Check 'concurrency' 'confirmation waits for the lock and never overwrites a paid bill' ($watch.ElapsedMilliseconds -ge 1500 -and (Bill 2) -eq '1|111|paid') "$($watch.ElapsedMilliseconds) ms, $(Bill 2)"

    # A failure while writing leaves nothing behind.
    Sql "DELETE FROM bills WHERE room_id=2 AND month='$month'"
    Sql "CREATE TRIGGER apartment_test.test_fail_bill AFTER INSERT ON apartment_test.bills FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test'"
    try {
        $null = Page $admin 2   # read any pending message
        $before = Get-Sum
        $r = Confirm-Pay $admin 2 $Total2
        Check 'rollback' 'failure after the insert -> no bill row, user is told' ($r.Status -eq 302 -and (Get-Sum) -eq $before -and (Page $admin 2) -match 'không ghi nhận được thanh toán') "status $($r.Status)"
    } finally { Sql 'DROP TRIGGER apartment_test.test_fail_bill' }

    # ------------------------------------------------------------ water meter
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    $admin = New-User 'admin' 'admin@example.test'
    $mgr = New-User 'manager A' 'manager.a@example.test'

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
    Check 'price' 'paid bill total unchanged' ((Bill 1) -eq '1|3320000|paid' -and (Bill 2 $prev) -eq '1|3280000|paid')
    Check 'price' 'other building bill unchanged' ((Shown 4) -eq $Total4) (Shown 4)
    Sql 'DELETE FROM utility_prices WHERE building_id=1'
    $null = Save-Water $admin 2 (@{ water_new = '' } + $new)
    Check 'price' 'building without a row gets its own one' ((Prices 'building_id=1') -eq '9500/17500/19500' -and (Val 'SELECT COUNT(*) FROM utility_prices') -eq '3') (Prices 'building_id=1')
}
finally {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}
exit (Complete-Run 'billing-tests.csv')
