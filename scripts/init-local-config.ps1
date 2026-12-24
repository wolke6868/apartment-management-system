# Creates the .local files from config/*.example with random passwords.
# Existing files are never overwritten. Passwords are not printed.
. "$PSScriptRoot\common.ps1"
New-Item -ItemType Directory -Force "$Repo\.local" | Out-Null

function New-Secret {
    $bytes = New-Object byte[] 48
    [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    return ([Convert]::ToBase64String($bytes) -replace '[^A-Za-z0-9]', '').Substring(0, 24)
}

foreach ($name in 'test-root.cnf', 'app-db.ini', 'demo-accounts.ini') {
    $target = "$Repo\.local\$name"
    if (Test-Path $target) { Write-Output "keep    .local\$name"; continue }
    $lines = Get-Content "$Repo\config\$name.example" | ForEach-Object {
        if ($_ -match 'CHANGE_ME') { $_ -replace 'CHANGE_ME', (New-Secret) }
        elseif ($name -eq 'test-root.cnf' -and $_ -match '^port=') { "port=$DbPort" }
        else { $_ }
    }
    [IO.File]::WriteAllLines($target, [string[]]$lines)
    Write-Output "created .local\$name"
}
