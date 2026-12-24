# (Re)loads the fake demo data into apartment_test. Replaces all rows in that TEST database.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$hashes = & php "$PSScriptRoot\hash-passwords.php"
if ($LASTEXITCODE -ne 0) { throw 'could not hash the demo passwords; nothing was loaded' }
$seed = [IO.File]::ReadAllText("$Repo\database\seed_demo.sql")

$tmp = "$Repo\.runtime\tmp\run-seed.sql"
[IO.File]::WriteAllText($tmp, (($hashes -join "`n") + "`n" + $seed))
try { Invoke-TestSqlFile $tmp 'apartment_test' }
finally { Remove-Item -LiteralPath $tmp -Force }
Write-Output 'Demo data loaded.'
