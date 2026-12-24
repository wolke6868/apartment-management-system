# Starts the MariaDB instance of this clone (127.0.0.1 only). Does not touch the XAMPP service.
. "$PSScriptRoot\common.ps1"
Start-LocalDb
