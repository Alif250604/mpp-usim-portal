<#
  Scripted security checks S1-S10 (testing-phase plan, Part B2; thesis 3.5.2) against a RUNNING portal.

  Use ONLY a disposable database seeded with PerformanceSeeder (synthetic perf.* accounts): the script
  creates reports, letterhead requests and proposals, and briefly suspends one synthetic account (S9),
  restoring it at the end.

  Usage (Windows PowerShell, from mpp-usim-portal):
    $env:PERF_SEED_PASSWORD = '<seeder password>'
    powershell -ExecutionPolicy Bypass -File tests\Security\security-checks.ps1 -BaseUrl http://127.0.0.1:8001
#>
param(
    [string]$BaseUrl = 'http://127.0.0.1:8001',
    [string]$OutCsv,  # optional: also save every result (with the actual value) as CSV evidence
    [string]$CaCert   # optional: trust this certificate (self-signed staging HTTPS) without disabling checks
)
$ErrorActionPreference = 'Stop'
$BaseUrl = $BaseUrl.TrimEnd('/')
$Password = $env:PERF_SEED_PASSWORD
if ([string]::IsNullOrEmpty($Password)) { throw 'Set $env:PERF_SEED_PASSWORD (the PerformanceSeeder password).' }

$work = Join-Path ([IO.Path]::GetTempPath()) ('mpp-sec-' + [guid]::NewGuid())
New-Item -ItemType Directory $work | Out-Null
$fixture = Join-Path $PSScriptRoot '..\Performance\fixtures\sample-proposal.pdf'
$results = New-Object System.Collections.ArrayList
$marker = 'SEC' + (Get-Random -Minimum 10000 -Maximum 99999)

function Add-Result([string]$id, [string]$check, [string]$expected, [string]$actual, [bool]$pass) {
    [void]$results.Add([pscustomobject]@{ ID = $id; Check = $check; Expected = $expected; Actual = $actual; Result = $(if ($pass) { 'PASS' } else { 'FAIL' }) })
}

# One HTTP call through curl.exe. Returns code, redirect target and body. Never follows redirects unless -Follow.
function Http([string]$jar, [string]$method, [string]$path, [string[]]$curlArgs = @(), [switch]$Follow, [string]$referer) {
    $bodyFile = Join-Path $work ([guid]::NewGuid().ToString() + '.html')
    $a = @('-s', '-o', $bodyFile, '-w', '%{http_code} %{redirect_url}', '-X', $method)
    if ($jar) { $a += @('-b', $jar, '-c', $jar) }
    if ($Follow) { $a += @('-L', '--post302') }
    if ($referer) { $a += @('-H', "Referer: $BaseUrl$referer") }
    if ($CaCert) { $a += @('--cacert', $CaCert) }
    $a += $curlArgs
    $a += "$BaseUrl$path"
    $meta = (& curl.exe @a) -split ' ', 2
    $body = if (Test-Path $bodyFile) { [IO.File]::ReadAllText($bodyFile) } else { '' }
    [pscustomobject]@{ Code = [int]$meta[0]; Location = $(if ($meta.Count -gt 1) { $meta[1].Trim() } else { '' }); Body = $body }
}
function Token([string]$jar, [string]$path) {
    $r = Http $jar 'GET' $path
    $m = [regex]::Match($r.Body, 'name="_token" value="([^"]+)"')
    if (-not $m.Success) { throw "No CSRF token on $path (HTTP $($r.Code))" }
    $m.Groups[1].Value
}
function New-Jar([string]$name) { Join-Path $work "$name.cookies" }
function Login([string]$jar, [string]$login, [string]$pw = $Password) {
    $t = Token $jar '/login'
    Http $jar 'POST' '/login' @('--data-urlencode', "_token=$t", '--data-urlencode', "login=$login", '--data-urlencode', "password=$pw")
}
function IdFrom([string]$location, [string]$pattern) {
    $m = [regex]::Match($location, $pattern); if ($m.Success) { $m.Groups[1].Value } else { $null }
}
function CountMatches([string]$jar, [string]$path, [string]$text) { ([regex]::Matches((Http $jar 'GET' $path).Body, [regex]::Escape($text))).Count }

try {
    # ---------- Setup: sign in the synthetic accounts ----------
    $jarA = New-Jar 'studentA'; $jarB = New-Jar 'studentB'; $jarAdmin = New-Jar 'admin'; $jarOwner = New-Jar 'owner'
    foreach ($pair in @(@($jarA, '8000091'), @($jarB, '8000092'), @($jarAdmin, 'perf.admin@usim.edu.my'), @($jarOwner, 'perf.owner@usim.edu.my'))) {
        $r = Login $pair[0] $pair[1]
        if ($r.Code -ne 302 -or $r.Location -notmatch '/home$') { throw "Setup: could not sign in $($pair[1]) (HTTP $($r.Code) -> $($r.Location)). Is the server using the *_perf database?" }
    }

    # Student A creates one record of each private kind.
    $payload = '<script>alert(1)</script>'
    $t = Token $jarA '/aduan/new'
    $r = Http $jarA 'POST' '/aduan' @('-F', "_token=$t", '-F', "title=$marker E-Aduan $payload", '-F', 'category=Facilities', '-F', 'location=Block A',
        '-F', "description=$marker private complaint text $payload with enough detail.", '-F', "attachments[]=@$fixture;type=application/pdf")
    $aduanId = IdFrom $r.Location '/aduan/(\d+)$'
    $aduanPage = (Http $jarA 'GET' "/aduan/$aduanId").Body
    $fileId = IdFrom $aduanPage '/files/(\d+)'

    $t = Token $jarA '/letterheads/new'
    $r = Http $jarA 'POST' '/letterheads' @('--data-urlencode', "_token=$t", '--data-urlencode', 'template_type=sponsorship',
        '--data-urlencode', "date_needed=$((Get-Date).AddDays(21).ToString('yyyy-MM-dd'))", '--data-urlencode', "purpose=$marker sponsorship letter for a club event")
    $letterId = IdFrom $r.Location '/letterheads/(\d+)$'

    $t = Token $jarA '/proposals/new'
    $r = Http $jarA 'POST' '/proposals' @('-F', "_token=$t", '-F', "title=$marker proposal", '-F', 'category=Academic', '-F', 'budget=100',
        '-F', "event_date=$((Get-Date).AddDays(30).ToString('yyyy-MM-dd'))", '-F', 'venue=Hall', '-F', 'description=Security check proposal',
        '-F', "document=@$fixture;type=application/pdf")
    $proposalId = IdFrom $r.Location '/proposals/(\d+)$'
    if (-not ($aduanId -and $fileId -and $letterId -and $proposalId)) { throw "Setup: could not create test records (aduan=$aduanId file=$fileId letter=$letterId proposal=$proposalId)" }

    # ---------- S1 RBAC by URL ----------
    foreach ($p in '/admin', '/admin/proposals', '/admin/aduan', '/admin/letterheads', '/owner', '/owner/users', '/audit-log') {
        $c = (Http $jarB 'GET' $p).Code
        Add-Result 'S1' "Student opens $p" '403' $c ($c -eq 403)
    }
    foreach ($p in '/owner', '/owner/users') {
        $c = (Http $jarAdmin 'GET' $p).Code
        Add-Result 'S1' "Administrator opens $p" '403' $c ($c -eq 403)
    }
    $r = Http $null 'GET' '/admin'
    Add-Result 'S1' 'Signed-out visitor opens /admin' '302 to /login' "$($r.Code) $($r.Location)" ($r.Code -eq 302 -and $r.Location -match '/login$')

    # ---------- S2 IDOR (student B changes the ID in the URL) ----------
    foreach ($p in "/proposals/$proposalId", "/aduan/$aduanId", "/letterheads/$letterId", "/files/$fileId") {
        $r = Http $jarB 'GET' $p
        Add-Result 'S2' "Student B opens student A's $p" '403/404, no content' "$($r.Code)$(if ($r.Body -match $marker) { ', CONTENT LEAKED' })" (($r.Code -in 403, 404) -and ($r.Body -notmatch $marker))
    }
    $r = Http $jarA 'GET' "/files/$fileId"
    Add-Result 'S2' "Control: owner of the file (student A) downloads /files/$fileId" '200' $r.Code ($r.Code -eq 200)
    $r = Http $null 'GET' "/files/$fileId"
    Add-Result 'S2' 'Signed-out visitor downloads the file' '302 to /login' "$($r.Code) $($r.Location)" ($r.Code -eq 302 -and $r.Location -match '/login$')

    # ---------- S3 CSRF (TC-16) on a signed-in action ----------
    $before = CountMatches $jarA '/aduan' $marker
    $r = Http $jarA 'POST' '/aduan' @('--data-urlencode', "title=$marker forged", '--data-urlencode', 'category=Other', '--data-urlencode', 'description=Forged request without a token')
    $after = CountMatches $jarA '/aduan' $marker
    Add-Result 'S3' 'Signed-in POST /aduan without _token' '419, nothing saved' "$($r.Code), reports $before -> $after" ($r.Code -eq 419 -and $after -eq $before)

    # ---------- S4 XSS (TC-17) ----------
    foreach ($pair in @(@($jarA, "/aduan/$aduanId", 'student'), @($jarAdmin, "/admin/aduan/$aduanId", 'administrator'))) {
        $b = (Http $pair[0] 'GET' $pair[1]).Body
        $raw = $b.Contains($payload); $esc = $b.Contains('&lt;script&gt;alert(1)&lt;/script&gt;')
        Add-Result 'S4' "Script in E-Aduan shown to the $($pair[2])" 'escaped, never raw' $(if ($raw) { 'RAW SCRIPT IN PAGE' } elseif ($esc) { 'escaped text' } else { 'not found' }) ((-not $raw) -and $esc)
    }

    # ---------- S5 SQL injection ----------
    $jarX = New-Jar 'sqli'
    $r = Login $jarX "' OR 1=1 -- " 'anything'
    $page = (Http $jarX 'GET' '/login').Body
    Add-Result 'S5' "Sign in with ' OR 1=1 --" 'refused, generic message, no SQL error' "$($r.Code) -> $($r.Location)$(if ($page -match 'SQLSTATE|syntax error') { ', SQL ERROR SHOWN' })" ($r.Code -eq 302 -and $r.Location -match '/login$' -and $page -match 'Invalid credentials' -and $page -notmatch 'SQLSTATE')
    foreach ($pair in @(@($jarOwner, "/owner/users?q=%27%20OR%20%271%27%3D%271"), @($jarAdmin, "/audit-log?area=%27%20OR%201%3D1%20--%20"), @($jarAdmin, "/admin/proposals?status=%27%20OR%201%3D1%20--%20"))) {
        $r = Http $pair[0] 'GET' $pair[1]
        Add-Result 'S5' "Injection in filter: $($pair[1])" 'no SQL error, no 500' "$($r.Code)$(if ($r.Body -match 'SQLSTATE') { ', SQL ERROR' })" ($r.Code -ne 500 -and $r.Body -notmatch 'SQLSTATE')
    }
    $r = Http $jarOwner 'GET' "/owner/users?q=%27%20OR%20%271%27%3D%271"
    Add-Result 'S5' "Owner search ' OR '1'='1 does not list every account" 'no perf accounts listed' $(if ($r.Body -match 'Perf Student') { 'ACCOUNTS LISTED' } else { 'none listed' }) ($r.Body -notmatch 'Perf Student')

    # ---------- S6 File upload ----------
    $exe = Join-Path $work 'evidence.pdf'; [IO.File]::WriteAllBytes($exe, [byte[]](0x4D, 0x5A, 0x90, 0x00) + [byte[]](1..200))   # Windows executable header, renamed .pdf
    $big = Join-Path $work 'big.pdf'; $bytes = New-Object byte[] (6MB); [byte[]][char[]]'%PDF-1.4' | ForEach-Object -Begin { $i = 0 } -Process { $bytes[$i++] = $_ }; [IO.File]::WriteAllBytes($big, $bytes)
    $txt = Join-Path $work 'notes.txt'; Set-Content $txt 'plain text' -Encoding ASCII
    $cases = @(
        @('Executable renamed to .pdf', @('-F', "attachments[]=@$exe;type=application/pdf")),
        @('6 MB file (limit 5 MB)', @('-F', "attachments[]=@$big;type=application/pdf")),
        @('Plain text file', @('-F', "attachments[]=@$txt;type=text/plain")),
        @('4 files (limit 3)', @('-F', "attachments[]=@$fixture;type=application/pdf", '-F', "attachments[]=@$fixture;type=application/pdf", '-F', "attachments[]=@$fixture;type=application/pdf", '-F', "attachments[]=@$fixture;type=application/pdf"))
    )
    foreach ($case in $cases) {
        $before = CountMatches $jarA '/aduan' $marker
        $t = Token $jarA '/aduan/new'
        $r = Http $jarA 'POST' '/aduan' (@('-F', "_token=$t", '-F', "title=$marker upload check", '-F', 'category=Other', '-F', 'description=Upload validation check with enough detail.') + $case[1]) -referer '/aduan/new'
        $after = CountMatches $jarA '/aduan' $marker
        Add-Result 'S6' $case[0] 'refused, nothing saved' "$($r.Code) -> $($r.Location), reports $before -> $after" ($r.Code -eq 302 -and $r.Location -match '/aduan/new$' -and $after -eq $before)
    }

    # ---------- S7 Direct access to private files and project files ----------
    foreach ($p in '/.env', '/storage/logs/laravel.log', '/storage/app/private/', '/vendor/autoload.php', '/composer.json', '/artisan', '/../.env', '/index.php/../.env') {
        # Follow redirects: under Apache, Laravel's .htaccess first 301s a trailing-slash URL to the
        # same path without the slash; what matters is the FINAL response (found 17 Nov 2026 on staging).
        $r = Http $null 'GET' $p @('--path-as-is') -Follow
        $leak = $r.Body -match 'APP_KEY=|DB_PASSWORD|<\?php|"require"\s*:'
        Add-Result 'S7' "Direct URL $p" 'not served (final 4xx)' "$($r.Code)$(if ($leak) { ', FILE CONTENT SERVED' })" ((-not $leak) -and $r.Code -ge 400 -and $r.Code -lt 500)
    }

    # ---------- S8 Brute force on one account ----------
    $jarBF = New-Jar 'brute'
    $codes = @(); for ($i = 1; $i -le 5; $i++) { $codes += (Login $jarBF '8000094' 'wrong-password-1').Code }
    [void](Login $jarBF '8000094' $Password)   # 6th attempt, even with the RIGHT password
    $page = (Http $jarBF 'GET' '/login').Body
    $homeCode = (Http $jarBF 'GET' '/student').Code
    # Since 20 Nov 2026 the account locks after 3 wrong passwords (reset its password afterwards to unlock it).
    $locked = $page -match 'Too many sign-in attempts|This account is locked after 3 wrong passwords'
    Add-Result 'S8' '5 wrong passwords, then the right one' 'locked: "account is locked" or "Too many sign-in attempts", not signed in' "$(if ($locked) { 'locked message shown' } else { 'no lock message' }), /student -> $homeCode" ($locked -and $homeCode -eq 302)

    # ---------- S9 Suspension ends an active session ----------
    $jarV = New-Jar 'victim'
    [void](Login $jarV '8000093')
    $c1 = (Http $jarV 'GET' '/student').Code
    $list = (Http $jarOwner 'GET' '/owner/users?q=8000093').Body
    $victimId = IdFrom $list '/owner/users/(\d+)"'
    $t = Token $jarOwner "/owner/users/$victimId"
    [void](Http $jarOwner 'POST' "/owner/users/$victimId/status" @('--data-urlencode', "_token=$t", '--data-urlencode', '_method=PUT', '--data-urlencode', 'expected_status=active', '--data-urlencode', 'status=suspended'))
    $r = Http $jarV 'GET' '/student'
    Add-Result 'S9' 'Owner suspends a signed-in student; student reloads' 'session ended (302 to /login)' "before $c1, after $($r.Code) $($r.Location)" ($c1 -eq 200 -and $r.Code -eq 302 -and $r.Location -match '/login$')
    $jarV2 = New-Jar 'victim2'
    $r = Login $jarV2 '8000093'
    Add-Result 'S9' 'Suspended student tries to sign in again' 'refused' "$($r.Code) -> $($r.Location)" ($r.Location -notmatch '/home$')
    $t = Token $jarOwner "/owner/users/$victimId"
    [void](Http $jarOwner 'POST' "/owner/users/$victimId/status" @('--data-urlencode', "_token=$t", '--data-urlencode', '_method=PUT', '--data-urlencode', 'expected_status=suspended', '--data-urlencode', 'status=active'))

    # ---------- S10 Owner privacy ----------
    foreach ($p in "/admin/aduan/$aduanId", "/files/$fileId", "/proposals/$proposalId", "/admin/proposals/$proposalId") {
        $r = Http $jarOwner 'GET' $p
        Add-Result 'S10' "Owner opens $p" '403/404, no content' "$($r.Code)$(if ($r.Body -match $marker) { ', CONTENT LEAKED' })" (($r.Code -in 403, 404) -and ($r.Body -notmatch $marker))
    }
    $auditList = (Http $jarOwner 'GET' '/audit-log?area=e_aduan').Body
    $logId = IdFrom $auditList '/audit-log/(\d+)"'
    $r = Http $jarOwner 'GET' "/audit-log/$logId"
    Add-Result 'S10' 'Owner opens an E-Aduan audit entry' 'metadata only, no complaint text' "$($r.Code)$(if ($r.Body -match $marker) { ', CONTENT LEAKED' })" ($r.Code -eq 200 -and $r.Body -notmatch $marker)
}
finally {
    Remove-Item -Recurse -Force $work -ErrorAction SilentlyContinue
}

"Target: $BaseUrl   Run at: $((Get-Date).ToString('yyyy-MM-dd HH:mm:ss zzz'))   Marker: $marker"
$results | Format-Table -AutoSize -Wrap
if ($OutCsv) { $results | Export-Csv -NoTypeInformation -Encoding UTF8 $OutCsv; "Saved: $OutCsv" }
$failed = @($results | Where-Object Result -eq 'FAIL').Count
"$($results.Count - $failed) passed, $failed failed"
if ($failed -gt 0) { exit 1 }
