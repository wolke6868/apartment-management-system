# (Re)loads the fake demo data into apartment_test. Replaces all rows in that TEST database.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$demo = Get-Content "$Repo\.local\demo-accounts.ini" | ConvertFrom-StringData
$pass = $demo.password.Trim('"')
$seed = "$Repo\database\seed_demo.sql" -replace '\\', '/'

$tmp = "$Repo\.runtime\tmp\run-seed.sql"
[IO.File]::WriteAllText($tmp, "SET @demo_password = '$pass';`nsource $seed`n")
try { Invoke-TestSql ("source " + ($tmp -replace '\\', '/')) 'apartment_test' }
finally { Remove-Item -LiteralPath $tmp -Force }
Write-Output 'Demo data loaded.'
