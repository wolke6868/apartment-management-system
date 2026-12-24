# First-time setup of a clone, safe to run again: it never overwrites local configuration, never deletes
# a database and never reloads demo data over existing accounts. Installs nothing. This file is ASCII.
#   .\scripts\setup-local.ps1 [-XamppRoot D:\xampp] [-DbPort 3307] [-WebPort 8088] [-DataDir D:\data\apt]
param([string]$XamppRoot, [int]$DbPort, [int]$WebPort, [string]$DataDir, [switch]$NoStart)
$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot
$envFile = "$repoRoot\.local\env.ini"

$asked = [ordered]@{}
if ($XamppRoot) { $asked['xampp_root'] = $XamppRoot.Replace('\', '/') }
if ($DbPort)    { $asked['db_port'] = "$DbPort" }
if ($WebPort)   { $asked['web_port'] = "$WebPort" }
if ($DataDir)   { $asked['db_datadir'] = [IO.Path]::GetFullPath($DataDir).Replace('\', '/') }
$createdEnv = -not (Test-Path $envFile)
if ($createdEnv) {
    New-Item -ItemType Directory -Force "$repoRoot\.local" | Out-Null
    $lines = @('; Local settings of this clone. See config/env.ini.example.') + @($asked.Keys | ForEach-Object { "$_=`"$($asked[$_])`"" })
    [IO.File]::WriteAllLines($envFile, [string[]]$lines)
}
try { . "$PSScriptRoot\common.ps1" }
catch { if ($createdEnv) { Remove-Item -LiteralPath $envFile }; throw }
if (-not $createdEnv) {
    foreach ($k in $asked.Keys) {
        if ($LocalEnv[$k] -ne $asked[$k]) { throw ".local\env.ini already exists and has another $k. It is not overwritten: edit it, then run setup again." }
    }
}

Write-Output '== 1. Software'
foreach ($f in $PhpExe, $HttpdExe, "$ApacheRoot\modules\mod_rewrite.so", "$PhpDir\php8apache2_4.dll", "$PhpDir\php8ts.dll",
               "$MysqlBin\mysqld.exe", "$MysqlBin\mysql.exe", "$MysqlBin\mysqladmin.exe", "$MysqlBin\mysqldump.exe") {
    if (-not (Test-Path $f)) { throw "Not found: $f. Run again with -XamppRoot <folder of XAMPP>, or set php_dir, mariadb_bin, apache_root in .local\env.ini." }
}
$version = & $PhpExe -r 'echo PHP_VERSION;'
if ([version]($version -replace '[^\d.].*$') -lt [version]'8.1') { throw "PHP $version is too old; 8.1 or newer is needed." }
$missing = @(& $PhpExe -r "foreach (['pdo_mysql','mbstring','fileinfo','gd','openssl','json'] as `$e) if (!extension_loaded(`$e)) echo `$e, PHP_EOL; if (!defined('PASSWORD_ARGON2ID')) echo 'argon2id', PHP_EOL;")
if ($missing) { throw "PHP is missing: $($missing -join ', '). Enable it in $PhpDir\php.ini." }
Write-Output "PHP $version, Apache, MariaDB found."

Write-Output '== 2. Ports'
Write-ServerConfig
foreach ($p in @(@($DbPort, $DbIni, 'db_port'), @($WebPort, $HttpdConf, 'web_port'))) {
    $owner = Get-PortOwner $p[0]
    if ($owner -and -not "$((Get-CimInstance Win32_Process -Filter "ProcessId=$owner").CommandLine)".Contains($p[1])) {
        throw "Port $($p[0]) is used by another program (PID $owner). Set another $($p[2]) in .local\env.ini."
    }
}
Write-Output "Database 127.0.0.1:$DbPort, web 127.0.0.1:$WebPort."

Write-Output '== 3. Local configuration'
& "$PSScriptRoot\init-local-config.ps1"

Write-Output '== 4. Database'
$initFile = ''
if (-not (Test-Path "$DbDir\mysql")) {
    if ((Test-Path $DbDir) -and (Get-ChildItem -LiteralPath $DbDir -Force)) { throw "$DbDir exists, is not empty and is not a database. Nothing was changed." }
    $install = "$MysqlBin\mysql_install_db.exe"
    if (-not (Test-Path $install)) { $install = "$MysqlBin\mariadb-install-db.exe" }
    New-Item -ItemType Directory -Force (Split-Path -Parent $DbDir) | Out-Null
    & $install "--datadir=$DbDir" | Out-Null
    if ($LASTEXITCODE -ne 0) { throw "Database initialisation failed (exit $LASTEXITCODE)" }
    [IO.File]::WriteAllText($DbMarker, $Repo)
    # The new instance has an administrator without password: set it while the server starts, from a file.
    $line = Select-String -LiteralPath $RootCnf -Pattern '^password="?([A-Za-z0-9]+)"?\s*$'
    if (-not $line) { throw 'The password in .local\test-root.cnf must be letters and digits only' }
    $secret = $line.Matches[0].Groups[1].Value
    $initFile = "$Repo\.runtime\tmp\init-admin.sql"
    [IO.File]::WriteAllLines($initFile, [string[]]@(
        "DELETE FROM mysql.global_priv WHERE User='' OR (User='root' AND Host NOT IN ('localhost','127.0.0.1','::1'));",
        "UPDATE mysql.global_priv SET Priv=JSON_SET(Priv, '$.plugin', 'mysql_native_password', '$.authentication_string', PASSWORD('$secret')) WHERE User='root';",
        'FLUSH PRIVILEGES;'))
    Write-Output "New database directory: $DbDir"
}
try { Start-LocalDb $initFile }
finally { if ($initFile -and (Test-Path $initFile)) { Remove-Item -LiteralPath $initFile -Force } }
& "$PSScriptRoot\setup-db.ps1"

Write-Output '== 5. Demo data'
if ([int](Invoke-TestSql 'SELECT COUNT(*) FROM users' 'apartment_test') -eq 0) { & "$PSScriptRoot\seed-db.ps1" }
else { Write-Output 'Accounts already exist; demo data is not reloaded.' }

Write-Output '== 6. Image storage'
$media = "$Repo\.local\media"
if (Test-Path "$Repo\.local\media.ini") { Write-Output 'Using the directory named in .local\media.ini.' }
else { New-Item -ItemType Directory -Force "$media\avatars", "$media\buildings" | Out-Null; Write-Output '.local\media' }

if ($NoStart) { Write-Output 'Setup finished. Start with scripts\start-local.ps1.'; return }
Write-Output '== 7. Web server'
& "$PSScriptRoot\start-web.ps1"
Write-Output ''
Write-Output "Open:      http://127.0.0.1:$WebPort/Apartment/users/login"
Write-Output 'Accounts:  admin@example.test, manager.a@example.test, manager.b@example.test, resident1@example.test'
Write-Output 'Passwords: .local\demo-accounts.ini (open it on this computer; do not share or commit it)'
Write-Output 'Stop:      scripts\stop-local.ps1'
