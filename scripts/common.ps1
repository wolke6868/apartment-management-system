# Shared settings and safety checks for the TEST environment only.
$ErrorActionPreference = 'Stop'
$Repo      = Split-Path -Parent $PSScriptRoot
$MysqlBin  = 'E:\xampp\mysql\bin'
$DbDir     = 'E:\dev\mariadb-test'
$DbIni     = Join-Path $PSScriptRoot 'mariadb-test.ini'
$DbPidFile = "$DbDir\mariadb-test.pid"
$DbPort    = 3307
$RootCnf   = "$Repo\.local\test-root.cnf"
$HttpdExe  = 'E:\xampp\apache\bin\httpd.exe'
$HttpdConf = Join-Path $PSScriptRoot 'httpd-test.conf'
$WebPidFile = "$Repo\.runtime\run\httpd-test.pid"
$WebPort   = 8088

function Get-PortOwner([int]$Port) {
    $c = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    if ($c) { return @($c)[0].OwningProcess }
    return $null
}

# Runs one statement as the TEST root account and returns the raw output.
function Invoke-TestSql([string]$Sql, [string]$Database = '') {
    $a = @("--defaults-file=$RootCnf", '--default-character-set=utf8mb4', '-N', '-B')
    if ($Database) { $a += $Database }
    $a += @('-e', $Sql)
    $out = & "$MysqlBin\mysql.exe" @a
    if ($LASTEXITCODE -ne 0) { throw "mysql failed (exit $LASTEXITCODE)" }
    return $out
}

# Password of one demo account (keys: admin, manager_a, manager_b, resident1..3).
function Get-DemoPassword([string]$Key) {
    $demo = ConvertFrom-StringData (Get-Content "$Repo\.local\demo-accounts.ini" -Raw)
    if (-not $demo[$Key]) { throw "demo-accounts.ini has no '$Key'" }
    return $demo[$Key].Trim('"')
}
function Get-DemoPasswordFor([string]$Email) {
    $key = @{ 'admin@example.test' = 'admin'; 'manager.a@example.test' = 'manager_a'; 'manager.b@example.test' = 'manager_b'
              'resident1@example.test' = 'resident1'; 'resident2@example.test' = 'resident2'; 'resident3@example.test' = 'resident3' }[$Email]
    return Get-DemoPassword $key
}
# Tables whose content the tests compare. login_throttle is excluded: every login updates its counters.
function Get-DataTables {
    (Invoke-TestSql "SELECT table_name FROM information_schema.tables WHERE table_schema='apartment_test' AND table_name <> 'login_throttle' ORDER BY 1") -join ','
}

# Runs a SQL file as the TEST root account. Fed through stdin: the client stops at the first error and
# exits non-zero (with its 'source' command it would carry on and report success).
function Invoke-TestSqlFile([string]$Path, [string]$Database = '') {
    $out = cmd /c "`"$MysqlBin\mysql.exe`" `"--defaults-file=$RootCnf`" --default-character-set=utf8mb4 -N -B $Database < `"$Path`""
    if ($LASTEXITCODE -ne 0) { throw "SQL file failed (exit $LASTEXITCODE): $(Split-Path -Leaf $Path)" }
    return $out
}

# Throws unless the server answering on 3307 really is the test instance.
function Assert-TestServer {
    $row = Invoke-TestSql 'SELECT @@port, @@datadir'
    $port, $dir = $row -split "`t"
    $dir = ($dir -replace '\\\\', '\' -replace '/', '\').TrimEnd('\')
    if ([int]$port -ne $DbPort -or $dir -ne $DbDir) {
        throw "Refusing: server is port=$port datadir=$dir, not the test instance"
    }
}
