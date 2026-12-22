# Starts the test Apache on 127.0.0.1:8088.
. "$PSScriptRoot\common.ps1"

if (Get-PortOwner $WebPort) { throw "Port $WebPort is already in use (PID $(Get-PortOwner $WebPort))" }
New-Item -ItemType Directory -Force "$Repo\.runtime\logs", "$Repo\.runtime\run", "$Repo\.runtime\sessions", "$Repo\.runtime\tmp", "$Repo\.runtime\docroot" | Out-Null

& $HttpdExe -t -f $HttpdConf
if ($LASTEXITCODE -ne 0) { throw 'Apache configuration test failed' }
Start-Process -FilePath $HttpdExe -ArgumentList '-f', "`"$HttpdConf`"" -WindowStyle Hidden

foreach ($i in 1..40) {
    Start-Sleep -Milliseconds 500
    if (Get-PortOwner $WebPort) { Write-Output "Test web server: http://127.0.0.1:$WebPort/Apartment/users/login"; return }
}
throw "Web server did not start. See $Repo\.runtime\logs\apache-error.log"
