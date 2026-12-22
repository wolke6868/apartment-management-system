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

# Throws unless the server answering on 3307 really is the test instance.
function Assert-TestServer {
    $row = Invoke-TestSql 'SELECT @@port, @@datadir'
    $port, $dir = $row -split "`t"
    $dir = ($dir -replace '\\\\', '\' -replace '/', '\').TrimEnd('\')
    if ([int]$port -ne $DbPort -or $dir -ne $DbDir) {
        throw "Refusing: server is port=$port datadir=$dir, not the test instance"
    }
}
