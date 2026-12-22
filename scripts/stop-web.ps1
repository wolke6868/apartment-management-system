# Stops ONLY the test Apache (the process started with scripts/httpd-test.conf and its worker).
. "$PSScriptRoot\common.ps1"

if (-not (Test-Path $WebPidFile)) { Write-Output 'No PID file; test web server is not running.'; return }
$procId = [int](Get-Content $WebPidFile -TotalCount 1)
$proc = Get-CimInstance Win32_Process -Filter "ProcessId=$procId"
if (-not $proc) { Write-Output "PID $procId is not running."; return }
if ($proc.Name -ne 'httpd.exe' -or $proc.CommandLine -notlike "*$HttpdConf*") { throw "PID $procId is not the test web server" }

$workers = @(Get-CimInstance Win32_Process -Filter "ParentProcessId=$procId AND Name='httpd.exe'")
$owner = Get-PortOwner $WebPort
if ($owner -and $owner -ne $procId -and $owner -notin $workers.ProcessId) { throw "Port $WebPort belongs to another process (PID $owner)" }

Stop-Process -Id $procId -Force
foreach ($w in $workers) { Stop-Process -Id $w.ProcessId -Force -ErrorAction SilentlyContinue }
Write-Output 'Test web server stopped.'
