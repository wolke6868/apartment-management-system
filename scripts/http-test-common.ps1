# Raw HTTP helpers for the CSRF and XSS tests: LOCAL test site only, no auto-redirect, no sub-resources.
. "$PSScriptRoot\common.ps1"
Assert-TestServer

$Base = "http://127.0.0.1:$WebPort/Apartment"
$Results = New-Object System.Collections.Generic.List[object]
$PhpLog = "$Repo\.runtime\logs\php-error.log"
$PhpLogStart = if (Test-Path $PhpLog) { @(Get-Content $PhpLog).Count } else { 0 }

function ConvertTo-Query([hashtable]$Fields) {
    ($Fields.Keys | ForEach-Object { [Uri]::EscapeDataString($_) + '=' + [Uri]::EscapeDataString([string]$Fields[$_]) }) -join '&'
}

# One request. $Form (POST/PUT/...) is sent exactly as given: the token is added by the caller.
# $File = @{ Field; Name; Content } sends multipart.
function Send-Request($Who, [string]$Method, [string]$Path, [hashtable]$Form, [hashtable]$Headers, $File) {
    $req = [Net.HttpWebRequest]::Create("$Base$Path")
    $req.Method = $Method
    $req.AllowAutoRedirect = $false
    $req.CookieContainer = $Who.Jar
    $req.Proxy = $null
    $req.Timeout = 30000
    if ($Headers) {
        foreach ($k in $Headers.Keys) {
            if ($k -eq 'Referer') { $req.Referer = $Headers[$k] } else { $req.Headers.Add($k, $Headers[$k]) }
        }
    }
    if ($Method -notin 'GET', 'HEAD') {
        if ($File) {
            $b = 'httptest' + [Guid]::NewGuid().ToString('N')
            $text = ''
            foreach ($k in $Form.Keys) { $text += "--$b`r`nContent-Disposition: form-data; name=`"$k`"`r`n`r`n$($Form[$k])`r`n" }
            $text += "--$b`r`nContent-Disposition: form-data; name=`"$($File.Field)`"; filename=`"$($File.Name)`"`r`nContent-Type: text/csv`r`n`r`n$($File.Content)`r`n--$b--`r`n"
            $req.ContentType = "multipart/form-data; boundary=$b"
        } else {
            $text = if ($Form) { ConvertTo-Query $Form } else { '' }
            $req.ContentType = 'application/x-www-form-urlencoded'
        }
        $bytes = [Text.Encoding]::UTF8.GetBytes([string]$text)
        $req.ContentLength = $bytes.Length
        $s = $req.GetRequestStream(); $s.Write($bytes, 0, $bytes.Length); $s.Close()
    }
    try { $res = $req.GetResponse() }
    catch [Net.WebException] { $res = $_.Exception.Response; if (-not $res) { throw } }
    $reader = New-Object IO.StreamReader($res.GetResponseStream(), [Text.Encoding]::UTF8)
    $out = [pscustomobject]@{ Status = [int]$res.StatusCode; Location = $res.Headers['Location']; Type = $res.ContentType
                              Headers = $res.Headers; Body = $reader.ReadToEnd() }
    $res.Close()
    return $out
}

function Get-Page($Who, [string]$Path) { Send-Request $Who 'GET' $Path }

# A POST the way the application's own forms send it.
function Send-Post($Who, [string]$Path, [hashtable]$Form, [hashtable]$Headers, $File) {
    $fields = @{ csrf_token = $Who.Token }
    if ($Form) { foreach ($k in $Form.Keys) { $fields[$k] = $Form[$k] } }
    Send-Request $Who 'POST' $Path $fields $Headers $File
}

function Read-Token($Who, [string]$Path) {
    [regex]::Match((Get-Page $Who $Path).Body, 'name="csrf_token" value="([0-9a-f]+)"').Groups[1].Value
}

function New-Guest {
    $who = [pscustomobject]@{ Name = 'guest'; Jar = New-Object Net.CookieContainer; Token = '' }
    $who.Token = Read-Token $who '/users/login'
    return $who
}

function New-User([string]$Name, [string]$Email, [string]$Password) {
    if (-not $Password) { $Password = Get-DemoPasswordFor $Email }
    $who = New-Guest
    $who.Name = $Name
    $r = Send-Post $who '/users/login' @{ email = $Email; password = $Password }
    if ($r.Status -ne 302 -or $r.Location -ne "$Base/dashboard") { throw "login failed for $Name (HTTP $($r.Status))" }
    $who.Token = Read-Token $who '/users/profile'
    return $who
}

$Tables = Get-DataTables
function Get-Sum { (Invoke-TestSql "CHECKSUM TABLE $Tables" 'apartment_test') -join ';' }
function Sql([string]$q) { Invoke-TestSql $q 'apartment_test' }
function Val([string]$q) { [string](Invoke-TestSql $q 'apartment_test') }

function Add-Result([string]$Group, [string]$Case, [bool]$Ok, [string]$Detail = '') {
    $Results.Add([pscustomobject]@{ Group = $Group; Case = $Case; Result = $(if ($Ok) { 'PASS' } else { 'FAIL' }); Detail = $(if ($Ok) { '' } else { $Detail }) })
}

# Prints the summary, checks the PHP log written during the run and returns the exit code.
function Complete-Run([string]$CsvName) {
    $new = if (Test-Path $PhpLog) { @(Get-Content $PhpLog | Select-Object -Skip $PhpLogStart) } else { @() }
    $bad = @($new | Where-Object { $_ -match 'PHP (Warning|Notice|Deprecated|Fatal error|Parse error)|Uncaught ' })
    Add-Result 'log' 'no PHP warning or error was logged during the run' ($bad.Count -eq 0) (($bad | Select-Object -First 5) -join ' | ')
    $Results | Export-Csv "$Repo\.runtime\logs\$CsvName" -NoTypeInformation -Encoding UTF8
    $Results | Group-Object Group | ForEach-Object {
        Write-Host ('{0,-16} PASS={1} FAIL={2}' -f $_.Name, @($_.Group | Where-Object Result -eq 'PASS').Count, @($_.Group | Where-Object Result -eq 'FAIL').Count)
    }
    $failed = @($Results | Where-Object Result -eq 'FAIL')
    if ($failed) { $failed | Format-Table Group, Case, Detail -AutoSize -Wrap | Out-String -Width 200 | Write-Host }
    Write-Host "TOTAL PASS=$($Results.Count - $failed.Count) FAIL=$($failed.Count) of $($Results.Count)"
    if ($failed) { return 1 }
    return 0
}
