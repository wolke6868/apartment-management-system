# (Re)loads the fake demo data into apartment_test. Replaces all rows in that TEST database.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$hashes = & php "$PSScriptRoot\hash-passwords.php"
if ($LASTEXITCODE -ne 0) { throw 'could not hash the demo passwords; nothing was loaded' }
$seed = "$Repo\database\seed_demo.sql" -replace '\\', '/'

$tmp = "$Repo\.runtime\tmp\run-seed.sql"
[IO.File]::WriteAllText($tmp, (($hashes -join "`n") + "`nsource $seed`n"))
try { Invoke-TestSql ("source " + ($tmp -replace '\\', '/')) 'apartment_test' }
finally { Remove-Item -LiteralPath $tmp -Force }
Write-Output 'Demo data loaded.'
