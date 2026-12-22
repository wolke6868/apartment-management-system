# Starts the isolated test MariaDB (127.0.0.1:3307). Does not touch the XAMPP service.
. "$PSScriptRoot\common.ps1"

if (Get-PortOwner $DbPort) {
    Assert-TestServer
    Write-Output "Test MariaDB is already running on $DbPort."
    return
}
if (-not (Test-Path "$DbDir\mysql")) { throw "Test datadir not initialised: $DbDir" }

# mysqld MUST get valid stdin/stdout/stderr. Without them Aria data files take descriptors 0-2,
# get overwritten when the error log is opened, and the system tables are corrupted.
New-Item -ItemType Directory -Force "$Repo\.runtime\logs", "$Repo\.runtime\tmp" | Out-Null
$console = "$Repo\.runtime\logs\mysqld-console.log"
Start-Process -FilePath $env:ComSpec -WindowStyle Hidden `
    -ArgumentList "/d /c $MysqlBin\mysqld.exe --defaults-file=$DbIni <NUL >>$console 2>&1"

foreach ($i in 1..60) {
    Start-Sleep -Milliseconds 500
    if (Get-PortOwner $DbPort) {
        Start-Sleep -Seconds 2
        Assert-TestServer
        Write-Output "Test MariaDB started on 127.0.0.1:$DbPort (PID $(Get-PortOwner $DbPort))."
        return
    }
}
throw "Test MariaDB did not start. See $DbDir\mariadb-test.err"
