# Applies pending database/migrations/*.sql to apartment_test on the TEST instance only.
# Prints counts only, never hashes. Take a backup first (see database/migrations/README.md).
. "$PSScriptRoot\common.ps1"
Assert-TestServer
$db = 'apartment_test'

function Get-UsersDigest { Invoke-TestSql "SET SESSION group_concat_max_len=1000000; SELECT CONCAT(COUNT(*),':',MD5(GROUP_CONCAT(CONCAT_WS('|',id,password,salt,role,IFNULL(email,''),phone) ORDER BY id SEPARATOR ';'))) FROM users" $db }

$hasTable = Invoke-TestSql "SHOW TABLES LIKE 'schema_migrations'" $db
$applied = @(if ($hasTable) { Invoke-TestSql 'SELECT version FROM schema_migrations' $db })
$pending = Get-ChildItem "$Repo\database\migrations\*.sql" | Sort-Object Name | Where-Object { $applied -notcontains $_.BaseName }
if (-not $pending) { Write-Output 'No pending migration.'; return }

# Existing bill values must survive every migration.
function Get-BillsDigest {
    $cols = "id,room_id,month,total_money,status,IFNULL(paid_at,''),created_at"
    if (Invoke-TestSql "SHOW COLUMNS FROM bills LIKE 'issued_at'" $db) { $cols += ",IFNULL(issued_at,''),IFNULL(calculation_snapshot,'')" }
    Invoke-TestSql "SET SESSION group_concat_max_len=10000000; SELECT CONCAT(COUNT(*),':',MD5(IFNULL(GROUP_CONCAT(CONCAT_WS('|',$cols) ORDER BY id SEPARATOR ';'),''))) FROM bills" $db
}
# Digest of the values that existed before a migration: taken with the same column list afterwards.

foreach ($m in $pending) {
    if ($m.BaseName -eq '003_unique_user_email') {
        # report conflicts by account id before anything is changed
        $dup = @(Invoke-TestSql "SELECT GROUP_CONCAT(id ORDER BY id) FROM users WHERE email <> '' GROUP BY email HAVING COUNT(*) > 1" $db)
        $odd = [string](Invoke-TestSql "SELECT IFNULL(GROUP_CONCAT(id ORDER BY id),'') FROM users WHERE email <> '' AND (LENGTH(email)<>CHAR_LENGTH(email) OR email REGEXP '[[:space:][:cntrl:]]')" $db)
        if ($dup.Count -or ($odd -and $odd -ne 'NULL')) {
            throw "Stopped before $($m.BaseName). Accounts sharing an e-mail: $($dup -join ' / '). Accounts with an unusable e-mail: $odd. Resolve manually; nothing was deleted or merged."
        }
    }
    if ($m.BaseName -eq '005_bill_ownership') {
        # a bill of a missing apartment would block the foreign key: report it, change nothing
        $orphan = [string](Invoke-TestSql "SELECT IFNULL(GROUP_CONCAT(b.id ORDER BY b.id),'') FROM bills b LEFT JOIN apartments a ON a.id=b.room_id WHERE a.id IS NULL" $db)
        if ($orphan -and $orphan -ne 'NULL') {
            throw "Stopped before $($m.BaseName). Bills of a missing apartment (bill ids): $orphan. Resolve with the Lead; nothing was changed or deleted."
        }
    }
    $before = Get-UsersDigest
    $bills = Get-BillsDigest
    Invoke-TestSqlFile $m.FullName $db | Out-Null
    $after = Get-UsersDigest
    if ($before -ne $after) { throw "users data changed by $($m.Name); restore the backup" }
    if ($bills -ne (Get-BillsDigest)) { throw "bills data changed by $($m.Name); restore the backup" }
    Write-Output "Applied $($m.BaseName). users rows, hashes, salts, roles, identifiers unchanged; existing bill values unchanged."
}
Write-Output ('Accounts needing reset: ' + (Invoke-TestSql 'SELECT COUNT(*) FROM users WHERE reset_required=1' $db) + ' of ' + (Invoke-TestSql 'SELECT COUNT(*) FROM users' $db))
