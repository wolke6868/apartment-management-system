# Shared settings and safety checks of the LOCAL instance of this clone. This file is ASCII.
# Settings come from .local\env.ini (see config\env.ini.example); nothing here depends on a drive letter.
$ErrorActionPreference = 'Stop'
$Repo = Split-Path -Parent $PSScriptRoot

function Read-LocalEnv {
    $values = @{}
    $file = "$Repo\.local\env.ini"
    if (Test-Path $file) {
        foreach ($line in Get-Content $file) {
            if ($line -match '^\s*(\w+)\s*=\s*"?([^"]*?)"?\s*$') { $values[$Matches[1]] = $Matches[2] }
        }
    }
    return $values
}
$LocalEnv = Read-LocalEnv
function Get-Setting([string]$Name, $Default) { if ($LocalEnv[$Name]) { $LocalEnv[$Name] } else { $Default } }
function Get-FullPath([string]$Path) { [IO.Path]::GetFullPath($Path.Replace('/', '\')).TrimEnd('\') }

function Find-Xampp {
    $drives = @("$env:SystemDrive\") + @(Get-PSDrive -PSProvider FileSystem | ForEach-Object Root)
    foreach ($root in $drives) { if (Test-Path "${root}xampp\php\php.exe") { return "${root}xampp" } }
    return "$env:SystemDrive\xampp"
}

$XamppRoot  = Get-FullPath (Get-Setting 'xampp_root' (Find-Xampp))
$PhpDir     = Get-FullPath (Get-Setting 'php_dir' "$XamppRoot\php")
$PhpExe     = "$PhpDir\php.exe"
$MysqlBin   = Get-FullPath (Get-Setting 'mariadb_bin' "$XamppRoot\mysql\bin")
$ApacheRoot = Get-FullPath (Get-Setting 'apache_root' "$XamppRoot\apache")
$HttpdExe   = "$ApacheRoot\bin\httpd.exe"
$DbPort     = [int](Get-Setting 'db_port' 3307)
$WebPort    = [int](Get-Setting 'web_port' 8088)
$DbDir      = Get-FullPath (Get-Setting 'db_datadir' "$Repo\.data\mariadb")
$DbMarker   = "$DbDir\.apartment-instance"
$DbIni      = "$Repo\.runtime\conf\mariadb.ini"
$DbPidFile  = "$DbDir\mariadb-test.pid"
$HttpdConf  = "$Repo\.runtime\conf\httpd.conf"
$WebPidFile = "$Repo\.runtime\run\httpd-test.pid"
$RootCnf    = "$Repo\.local\test-root.cnf"

# The scripts administer only the instance of this clone, never another database server.
if ($DbPort -eq 3306) { throw 'Refusing: port 3306 belongs to the installed MariaDB/MySQL. Set another db_port in .local\env.ini.' }
if ($DbPort -lt 1024 -or $DbPort -gt 65535 -or $WebPort -lt 1024 -or $WebPort -gt 65535 -or $DbPort -eq $WebPort) { throw 'db_port and web_port must be two different ports between 1024 and 65535.' }
foreach ($foreign in $XamppRoot, (Split-Path -Parent $MysqlBin)) {
    if ("$DbDir\".StartsWith("$foreign\", [StringComparison]::OrdinalIgnoreCase)) { throw "Refusing: db_datadir $DbDir is inside $foreign. It must be a directory of this project only." }
}
if ((Test-Path $RootCnf) -and -not (Select-String -LiteralPath $RootCnf -Pattern "^port=$DbPort\s*$" -Quiet)) {
    throw "Refusing: .local\test-root.cnf is for another port than db_port=$DbPort. Correct its 'port=' line."
}
# PHP of this setup, for this process only; no system setting is changed.
$env:Path = "$PhpDir;$env:Path"

function Get-PortOwner([int]$Port) {
    $c = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
    if ($c) { return @($c)[0].OwningProcess }
    return $null
}

# Writes the server configuration of this clone from scripts\templates.
function Write-ServerConfig {
    New-Item -ItemType Directory -Force "$Repo\.runtime\conf", "$Repo\.runtime\logs", "$Repo\.runtime\run", "$Repo\.runtime\sessions", "$Repo\.runtime\tmp", "$Repo\.runtime\docroot" | Out-Null
    foreach ($pair in @(@('mariadb.ini', $DbIni), @('httpd.conf', $HttpdConf))) {
        $text = [IO.File]::ReadAllText("$PSScriptRoot\templates\$($pair[0]).template")
        foreach ($v in @{ REPO = $Repo; DATADIR = $DbDir; APACHE = $ApacheRoot; PHP = $PhpDir; DBPORT = "$DbPort"; WEBPORT = "$WebPort" }.GetEnumerator()) {
            $text = $text.Replace("{{$($v.Key)}}", $v.Value.Replace('\', '/'))
        }
        [IO.File]::WriteAllText($pair[1], $text)
    }
}

# A data directory belongs to the clone whose path its marker file holds.
function Test-DbMarker {
    (Test-Path $DbMarker) -and ((Get-FullPath ([IO.File]::ReadAllText($DbMarker).Trim())) -eq (Get-FullPath $Repo))
}

# Starts mysqld of this clone. $InitFile is used once, by setup, to set the administrator password.
function Start-LocalDb([string]$InitFile = '') {
    if (Get-PortOwner $DbPort) {
        Assert-TestServer
        Write-Output "Local MariaDB is already running on $DbPort."
        return
    }
    if (-not (Test-Path "$DbDir\mysql")) { throw "Database not initialised: $DbDir. Run scripts\setup-local.ps1." }
    if (-not (Test-DbMarker)) { throw "Refusing: $DbDir has no .apartment-instance marker of this project. See docs\LOCAL_DEVELOPMENT.md." }
    Write-ServerConfig
    # mysqld MUST get valid stdin/stdout/stderr. Without them Aria data files take descriptors 0-2,
    # get overwritten when the error log is opened, and the system tables are corrupted.
    $console = "$Repo\.runtime\logs\mysqld-console.log"
    $extra = if ($InitFile) { " `"--init-file=$InitFile`"" } else { '' }
    Start-Process -FilePath $env:ComSpec -WindowStyle Hidden `
        -ArgumentList "/d /s /c `"`"$MysqlBin\mysqld.exe`" `"--defaults-file=$DbIni`"$extra <NUL >>`"$console`" 2>&1`""
    foreach ($i in 1..60) {
        Start-Sleep -Milliseconds 500
        if (Get-PortOwner $DbPort) {
            Start-Sleep -Seconds 2
            Assert-TestServer
            Write-Output "Local MariaDB started on 127.0.0.1:$DbPort (PID $(Get-PortOwner $DbPort))."
            return
        }
    }
    throw "Local MariaDB did not start. See $DbDir\mariadb-test.err"
}

# Arguments of every client call: the credentials file, then the address, which overrides the file.
function Get-RootArgs { @("--defaults-file=$RootCnf", '--host=127.0.0.1', "--port=$DbPort", '--protocol=tcp') }

# Runs one statement as the administrator of the local instance and returns the raw output.
function Invoke-TestSql([string]$Sql, [string]$Database = '') {
    $a = @(Get-RootArgs) + @('--default-character-set=utf8mb4', '-N', '-B')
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

# Runs a SQL file as the administrator. Fed through stdin: the client stops at the first error and
# exits non-zero (with its 'source' command it would carry on and report success).
function Invoke-TestSqlFile([string]$Path, [string]$Database = '') {
    $a = (Get-RootArgs | ForEach-Object { "`"$_`"" }) -join ' '
    # The command line is handed to cmd exactly as written here. PowerShell 5.1 re-quotes the arguments of
    # native programs, which breaks when a path contains spaces.
    $psi = New-Object Diagnostics.ProcessStartInfo
    $psi.FileName = $env:ComSpec
    $psi.Arguments = "/d /s /c `"`"$MysqlBin\mysql.exe`" $a --default-character-set=utf8mb4 -N -B $Database < `"$Path`"`""
    $psi.UseShellExecute = $false
    $psi.RedirectStandardOutput = $true
    $psi.RedirectStandardError = $true
    $process = [Diagnostics.Process]::Start($psi)
    $stderr = $process.StandardError.ReadToEndAsync()
    $out = $process.StandardOutput.ReadToEnd()
    $process.WaitForExit()
    if ($stderr.Result.Trim()) { Write-Error $stderr.Result.Trim() -ErrorAction Continue }
    if ($process.ExitCode -ne 0) { throw "SQL file failed (exit $($process.ExitCode)): $(Split-Path -Leaf $Path)" }
    return @($out -split "`r?`n" | Where-Object { $_ -ne '' })
}

# Throws unless the server answering on the configured port is the instance of this clone.
function Assert-TestServer {
    $row = Invoke-TestSql 'SELECT @@port, @@datadir'
    $port, $dir = $row -split "`t"
    $dir = Get-FullPath ($dir -replace '\\\\', '\')
    if ([int]$port -ne $DbPort -or $dir -ne $DbDir -or -not (Test-DbMarker)) {
        throw "Refusing: server is port=$port datadir=$dir, not the local instance of this project"
    }
}
