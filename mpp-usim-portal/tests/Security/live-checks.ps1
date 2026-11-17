<#
  Live security checks against a RUNNING portal (testing-phase plan, Part B: TC-16 and headers).
  Uses no real account: the sign-in attempts use a made-up matric number.

  Usage (Windows PowerShell):
    powershell -ExecutionPolicy Bypass -File tests\Security\live-checks.ps1 -BaseUrl http://127.0.0.1:8000
#>
param(
    [string]$BaseUrl = 'http://127.0.0.1:8000',
    [string]$CaCert   # optional: trust this certificate (self-signed staging HTTPS) without disabling checks
)

$ErrorActionPreference = 'Stop'
$BaseUrl = $BaseUrl.TrimEnd('/')
$tls = @(); if ($CaCert) { $tls = @('--cacert', $CaCert) }
$jar = Join-Path ([System.IO.Path]::GetTempPath()) ("mpp-csrf-" + [guid]::NewGuid() + ".txt")
$results = @()

function Add-Result($id, $test, $expected, $actual, $pass) {
    $script:results += [pscustomobject]@{ ID = $id; Test = $test; Expected = $expected; Actual = $actual; Result = $(if ($pass) { 'PASS' } else { 'FAIL' }) }
}

try {
    # 1. Load the sign-in page: gets a session cookie and the form's CSRF token.
    $page = & curl.exe @tls -s -c $jar -b $jar "$BaseUrl/login"
    $token = ([regex]'name="_token"\s+value="([^"]+)"').Match(($page -join "`n")).Groups[1].Value
    Add-Result 'TC-16a' 'Sign-in form carries a CSRF token' 'token present' $(if ($token) { 'token present' } else { 'missing' }) ([bool]$token)

    $fields = @('--data-urlencode', 'login=0000000', '--data-urlencode', 'password=not-a-real-password')

    # 2. Same session, POST WITHOUT the token -> must be 419.
    $code = & curl.exe @tls -s -o NUL -w '%{http_code}' -c $jar -b $jar @fields "$BaseUrl/login"
    Add-Result 'TC-16b' 'POST /login without _token' '419' $code ($code -eq '419')

    # 3. Same session, POST with a forged token -> must be 419.
    $code = & curl.exe @tls -s -o NUL -w '%{http_code}' -c $jar -b $jar @fields --data-urlencode '_token=forged-token' "$BaseUrl/login"
    Add-Result 'TC-16c' 'POST /login with a forged _token' '419' $code ($code -eq '419')

    # 4. Control: same session WITH the real token -> accepted (302 back with "Invalid credentials").
    $code = & curl.exe @tls -s -o NUL -w '%{http_code}' -c $jar -b $jar @fields --data-urlencode "_token=$token" "$BaseUrl/login"
    Add-Result 'TC-16d' 'Control: POST /login with the real _token' '302 (request accepted)' $code ($code -eq '302')

    # 5. Security headers on the sign-in page.
    $headerText = (& curl.exe @tls -s -D - -o NUL "$BaseUrl/login") -join "`n"
    $expectedHeaders = [ordered]@{
        'Content-Security-Policy' = "default-src 'self'"
        'X-Content-Type-Options'  = 'nosniff'
        'X-Frame-Options'         = 'DENY'
        'Referrer-Policy'         = 'strict-origin-when-cross-origin'
        'Permissions-Policy'      = 'camera=()'
    }
    foreach ($name in $expectedHeaders.Keys) {
        $m = ([regex]"(?im)^$([regex]::Escape($name)):\s*(.+)$").Match($headerText)
        $value = if ($m.Success) { $m.Groups[1].Value.Trim() } else { 'missing' }
        Add-Result 'HDR' "Header $name" $expectedHeaders[$name] $value ($m.Success -and $value.Contains($expectedHeaders[$name]))
    }
    $powered = ([regex]'(?im)^X-Powered-By:\s*(.+)$').Match($headerText)
    Add-Result 'HDR' 'X-Powered-By not sent' 'absent' $(if ($powered.Success) { $powered.Groups[1].Value.Trim() } else { 'absent' }) (-not $powered.Success)
}
finally {
    Remove-Item -LiteralPath $jar -ErrorAction SilentlyContinue
}

"Target: $BaseUrl   Run at: $((Get-Date).ToString('yyyy-MM-dd HH:mm:ss zzz'))"
$results | Format-Table -AutoSize -Wrap
$failed = @($results | Where-Object Result -eq 'FAIL').Count
"$($results.Count - $failed) passed, $failed failed"
if ($failed -gt 0) { exit 1 }
