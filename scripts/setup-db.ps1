# Creates apartment_test, the application user, and imports schema.sql (only into an empty database).
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$app = Get-Content "$Repo\.local\app-db.ini" | ConvertFrom-StringData
$user = $app.user
$pass = $app.password.Trim('"')

# The default "test" database is open to every account, so remove it from this instance.
Invoke-TestSql "DROP DATABASE IF EXISTS test; DELETE FROM mysql.db WHERE Db IN ('test','test\\_%'); FLUSH PRIVILEGES;" | Out-Null
Invoke-TestSql 'CREATE DATABASE IF NOT EXISTS apartment_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;' | Out-Null

# SQL is passed through a short-lived file so the password is not on the command line.
$tmp = "$Repo\.runtime\tmp\create-user.sql"
[IO.File]::WriteAllText($tmp, @"
CREATE USER IF NOT EXISTS '$user'@'127.0.0.1' IDENTIFIED BY '$pass';
GRANT SELECT, INSERT, UPDATE, DELETE ON apartment_test.* TO '$user'@'127.0.0.1';
"@)
try { Invoke-TestSql ("source " + ($tmp -replace '\\', '/')) | Out-Null }
finally { Remove-Item -LiteralPath $tmp -Force }

$count = [int](Invoke-TestSql "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='apartment_test'")
if ($count -eq 0) {
    Invoke-TestSql ("source " + ("$Repo\database\schema.sql" -replace '\\', '/')) 'apartment_test' | Out-Null
    Write-Output 'Schema imported.'
} else {
    Write-Output "Database already has $count tables; schema import skipped."
}
