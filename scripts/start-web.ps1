# Starts the Apache of this clone on 127.0.0.1.
. "$PSScriptRoot\common.ps1"
$url = "http://127.0.0.1:$WebPort/Apartment/users/login"

$owner = Get-PortOwner $WebPort
if ($owner) {
    $proc = Get-CimInstance Win32_Process -Filter "ProcessId=$owner"
    if ($proc.CommandLine -and $proc.CommandLine.Contains($HttpdConf)) { Write-Output "Web server is already running: $url"; return }
    throw "Port $WebPort is already in use (PID $owner). Set another web_port in .local\env.ini."
}
Write-ServerConfig

& $HttpdExe -t -f $HttpdConf
if ($LASTEXITCODE -ne 0) { throw 'Apache configuration test failed' }
Start-Process -FilePath $HttpdExe -ArgumentList '-f', "`"$HttpdConf`"" -WindowStyle Hidden

foreach ($i in 1..40) {
    Start-Sleep -Milliseconds 500
    if (Get-PortOwner $WebPort) { Write-Output "Web server: $url"; return }
}
throw "Web server did not start. See $Repo\.runtime\logs\apache-error.log"
