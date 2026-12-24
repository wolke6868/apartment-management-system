# Runs the test suites in order and summarises them. This file is ASCII.
#   .\scripts\test-all.ps1            full regression (replaces all rows of the LOCAL demo database)
#   .\scripts\test-all.ps1 -Quick     lint and smoke test only
# Start the instance first (scripts\start-local.ps1). Exit code: 0 = nothing failed (BLOCKED cases are
# listed and are not counted as passed), 1 = a case or a suite failed, 2 = pre-flight refused to run.
param([switch]$Quick)
. "$PSScriptRoot\common.ps1"
$logDir = "$Repo\.runtime\logs\test-all"
New-Item -ItemType Directory -Force $logDir | Out-Null

function Stop-Preflight([string]$Why) { Write-Output "PRE-FLIGHT FAILED: $Why"; exit 2 }

# Windows PowerShell 5.1 reads a script without BOM as ANSI: Vietnamese text in it would be corrupted.
foreach ($f in Get-ChildItem "$PSScriptRoot\*.ps1") {
    $bytes = [IO.File]::ReadAllBytes($f.FullName)
    $bom = $bytes.Length -ge 3 -and $bytes[0] -eq 0xEF -and $bytes[1] -eq 0xBB -and $bytes[2] -eq 0xBF
    if (-not $bom -and @($bytes | Where-Object { $_ -gt 127 }).Count) { Stop-Preflight "$($f.Name) has non-ASCII text but no UTF-8 BOM" }
}
try { Assert-TestServer } catch { Stop-Preflight "local database not usable ($($_.Exception.Message))" }
if (-not (Get-PortOwner $WebPort)) { Stop-Preflight "web server is not running on $WebPort (scripts\start-local.ps1)" }
if (-not $Quick) {
    # The suites replace every row. Refuse a database holding anything but the fake demo accounts.
    $real = [int](Invoke-TestSql "SELECT COUNT(*) FROM users WHERE email <> '' AND email NOT LIKE '%@example.test'" 'apartment_test')
    if ($real) { Stop-Preflight "$real account(s) are not @example.test demo accounts; the full run would delete them" }
}

$results = New-Object System.Collections.ArrayList
function Add-Suite($Name, $Pass, $Fail, $Blocked, $Seconds, $Code) {
    $state = if ($Fail -gt 0 -or $Code -ne 0) { 'FAIL' } elseif ($Blocked -gt 0) { 'BLOCKED' } else { 'PASS' }
    [void]$results.Add([pscustomobject]@{ Suite = $Name; State = $state; Pass = $Pass; Fail = $Fail; Blocked = $Blocked; Seconds = $Seconds; Exit = $Code })
    Write-Output ('{0,-28} {1,-8} pass={2} fail={3} blocked={4} {5}s exit={6}' -f $Name, $state, $Pass, $Fail, $Blocked, $Seconds, $Code)
}

$watch = [Diagnostics.Stopwatch]::StartNew()
$files = @(Get-ChildItem "$Repo\app", "$Repo\scripts" -Recurse -Filter *.php)
$bad = @($files | Where-Object { $null = & $PhpExe -l $_.FullName; $LASTEXITCODE -ne 0 })
Add-Suite 'php-lint' ($files.Count - $bad.Count) $bad.Count 0 ([int]$watch.Elapsed.TotalSeconds) ([int]($bad.Count -gt 0))

$suites = if ($Quick) { @('smoke-test') } else {
    @('smoke-test', 'test-authentication', 'test-authorization', 'test-authorization-positive', 'test-internal-access',
      'test-upload-security', 'test-csrf', 'test-xss', 'test-sql-input', 'test-billing', 'test-business-logic',
      'test-resident-portal', 'verify-sanitization', 'test-browser-forms', 'test-browser-security', 'test-browser-resident')
}
foreach ($s in $suites) {
    $watch.Restart()
    # A child process: a suite that exits or throws cannot end this run.
    $ErrorActionPreference = 'Continue'
    $out = & powershell -NoProfile -ExecutionPolicy Bypass -File "$PSScriptRoot\$s.ps1" 2>&1 | Out-String -Width 220
    $code = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'
    [IO.File]::WriteAllText("$logDir\$s.log", $out)
    $pass = 0; $fail = 0; $blocked = 0
    if ($out -match '(?m)^(?:TOTAL )?PASS=(\d+) FAIL=(\d+)(?: BLOCKED=(\d+))? of \d+') { $pass = [int]$Matches[1]; $fail = [int]$Matches[2]; $blocked = [int]('0' + $Matches[3]) }
    elseif ($out -match '(?m)^failed checks: (\d+)') { $fail = [int]$Matches[1]; $pass = [regex]::Matches($out, '(?m)^PASS\b').Count }
    else { $fail = 1 }   # no summary: the suite did not finish
    Add-Suite $s $pass $fail $blocked ([int]$watch.Elapsed.TotalSeconds) $code
}

Write-Output ''
Write-Output ($results | Format-Table -AutoSize | Out-String -Width 160).TrimEnd()
$sum = @{}; foreach ($k in 'Pass', 'Fail', 'Blocked', 'Seconds') { $sum[$k] = ($results | Measure-Object $k -Sum).Sum }
$failed = @($results | Where-Object State -eq 'FAIL')
Write-Output "TOTAL pass=$($sum.Pass) fail=$($sum.Fail) blocked=$($sum.Blocked) seconds=$($sum.Seconds) failed_suites=$($failed.Count). Logs: .runtime\logs\test-all"
$results | Export-Csv "$logDir\summary.csv" -NoTypeInformation -Encoding UTF8
if ($failed) { exit 1 }
exit 0
