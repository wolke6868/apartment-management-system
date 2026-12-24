# SQL text in IDs, filters, login and free-text fields, against the LOCAL test site and TEST database only.
# It reloads the fake demo data before and after the run. The inputs are harmless: at worst they would
# widen a filter; none of them changes or deletes anything if it were executed by mistake.
# This file is ASCII.
. "$PSScriptRoot\http-test-common.ps1"

function Hex([string]$s) { ([Text.Encoding]::UTF8.GetBytes($s) | ForEach-Object { $_.ToString('X2') }) -join '' }
$Or = "1' OR '1'='1"
$Literal = "O'Brien `" \ -- %_ OR 1=1"

try {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
    Invoke-TestSql 'DELETE FROM login_throttle' 'apartment_test'
    $admin = New-User 'admin' 'admin@example.test'
    $manager = New-User 'manager.a' 'manager.a@example.test'

    $guest = New-Guest
    foreach ($pair in @(@("' OR '1'='1", "' OR '1'='1"), @("admin@example.test' -- ", 'x'))) {
        $r = Send-Post $guest '/users/login' @{ email = $pair[0]; password = $pair[1] }
        Add-Result 'login' "SQL text does not sign in: $($pair[0])" ($r.Status -ne 302 -and (Get-Page $guest '/users/profile').Status -ne 200) "status $($r.Status)"
    }

    foreach ($who in $admin, $manager) {
        foreach ($p in '/residents?building_id=', '/services?building_id=', '/apartments/basement?building_id=',
                       '/residents/detail/', '/residents/get_vehicles_json/') {
            $r = Get-Page $who ($p + [Uri]::EscapeDataString($Or))
            Add-Result 'id filter' "$($who.Name) GET $p is refused" ($r.Status -in 302, 403, 404) "status $($r.Status)"
        }
    }

    # The apartment list discards a filter it does not recognise and shows the default page.
    foreach ($who in $admin, $manager) {
        $plain = (Get-Page $who '/apartments').Body
        $r = Get-Page $who ('/apartments?building_id=' + [Uri]::EscapeDataString($Or))
        Add-Result 'id filter' "$($who.Name) apartment list ignores SQL text in the filter" ($r.Status -eq 200 -and $r.Body -eq $plain) "status $($r.Status)"
    }

    $before = Get-Sum
    foreach ($case in @(
            @('/services/delete/' + [Uri]::EscapeDataString('1 OR 1=1'), @{}),
            @('/residents/delete/' + [Uri]::EscapeDataString($Or), @{}),
            @('/residents/confirm_payment', @{ room_id = '1 OR 1=1'; month = '2026-01'; total_money = '1' }),
            @('/residents/confirm_payment', @{ room_id = '1'; month = $Or; total_money = '1' }),
            @('/residents/confirm_payment', @{ room_id = '1'; month = '2026-01'; total_money = '1, status=1' }))) {
        $r = Send-Post $admin $case[0] $case[1]
        Add-Result 'write' "refused, database unchanged: $($case[0]) $($case[1].Values -join ' | ')" ($r.Status -in 302, 403, 404 -and (Get-Sum) -eq $before) "status $($r.Status)"
    }

    $count = Val 'SELECT COUNT(*) FROM services'
    $null = Send-Post $admin '/services/add' @{ building_id = '1'; name = $Literal; description = $Literal; price = '1000'; unit = 'x' }
    Add-Result 'stored' 'service text is stored literally' ((Val "SELECT COUNT(*) FROM services WHERE HEX(name)='$(Hex $Literal)' AND HEX(description)='$(Hex $Literal)'") -eq '1')
    Add-Result 'stored' 'exactly one service row was added' ([int](Val 'SELECT COUNT(*) FROM services') -eq [int]$count + 1)
    $r = Send-Post $manager '/users/profile' @{ fullname = $Literal; phone = '0000000002' }
    Add-Result 'stored' 'profile name is stored literally, other users untouched' ((Val "SELECT CONCAT(COUNT(*),0x2F,MIN(email)) FROM users WHERE HEX(fullname)='$(Hex $Literal)'") -eq '1/manager.a@example.test') "status $($r.Status)"
}
finally {
    & "$PSScriptRoot\seed-db.ps1" | Out-Null
}
exit (Complete-Run 'sql-input-results.csv')
