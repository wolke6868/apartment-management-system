# Gracefully stops ONLY the MariaDB of this clone, after checking PID, config, port and datadir.
. "$PSScriptRoot\common.ps1"

$owner = Get-PortOwner $DbPort
if (-not $owner) { Write-Output "Nothing is listening on $DbPort."; return }
if (-not (Test-Path $DbPidFile)) { throw "PID file missing; refusing to stop PID $owner" }

$procId = [int](Get-Content $DbPidFile -TotalCount 1)
$proc = Get-CimInstance Win32_Process -Filter "ProcessId=$procId"
if (-not $proc -or $proc.Name -ne 'mysqld.exe') { throw "PID $procId is not mysqld" }
if (-not $proc.CommandLine.Contains($DbIni)) { throw "PID $procId was not started with the config of this project" }
if ($owner -ne $procId) { throw "Port $DbPort belongs to PID $owner, PID file says $procId" }
Assert-TestServer

& "$MysqlBin\mysqladmin.exe" @(Get-RootArgs) shutdown
if ($LASTEXITCODE -ne 0) { throw 'Shutdown command failed' }
foreach ($i in 1..60) {
    Start-Sleep -Milliseconds 500
    if (-not (Get-Process -Id $procId -ErrorAction SilentlyContinue)) { Write-Output 'Local MariaDB stopped.'; return }
}
throw "PID $procId is still running"
