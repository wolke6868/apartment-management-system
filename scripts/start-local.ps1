# Starts the database and the web server of this clone.
. "$PSScriptRoot\common.ps1"
Start-LocalDb
& "$PSScriptRoot\start-web.ps1"
