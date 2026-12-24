# Stops ONLY the Apache of this clone (the process started with its generated config, and its worker).
. "$PSScriptRoot\common.ps1"

if (-not (Test-Path $WebPidFile)) { Write-Output 'No PID file; the web server is not running.'; return }
$procId = [int](Get-Content $WebPidFile -TotalCount 1)
$proc = Get-CimInstance Win32_Process -Filter "ProcessId=$procId"
if (-not $proc) { Write-Output "PID $procId is not running."; return }
if ($proc.Name -ne 'httpd.exe' -or -not "$($proc.CommandLine)".Contains($HttpdConf)) { throw "PID $procId is not the web server of this project" }

$workers = @(Get-CimInstance Win32_Process -Filter "ParentProcessId=$procId AND Name='httpd.exe'")
$owner = Get-PortOwner $WebPort
if ($owner -and $owner -ne $procId -and $owner -notin $workers.ProcessId) { throw "Port $WebPort belongs to another process (PID $owner)" }

Stop-Process -Id $procId -Force
foreach ($w in $workers) { Stop-Process -Id $w.ProcessId -Force -ErrorAction SilentlyContinue }
Write-Output 'Web server stopped.'
