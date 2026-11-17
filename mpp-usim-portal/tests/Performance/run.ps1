<#
  Runs one JMeter scenario of the MPP USIM Portal performance test in non-GUI mode and builds the HTML report.
  See tests/Performance/README.md for the full procedure.

  Example (Windows PowerShell, from the mpp-usim-portal folder):
    $env:PERF_SEED_PASSWORD = '<the password used for PerformanceSeeder>'
    powershell -ExecutionPolicy Bypass -File tests\Performance\run.ps1 -Scenario login -Users 50

  The password is read from $env:PERF_SEED_PASSWORD, written to a temporary properties file for JMeter,
  and deleted after the run. It never appears on the command line, in the plan or in the results.
#>
param(
    [ValidateSet('login', 'feed', 'proposal')]
    [Parameter(Mandatory = $true)] [string]$Scenario,
    [int]$Users = 50,
    [int]$RampSeconds = 60,
    [int]$DurationSeconds = 300,
    [string]$BaseUrl = 'http://127.0.0.1:8000',
    [string]$JMeterHome = 'C:\Users\alif2\Tools\apache-jmeter-5.6.3',
    [int]$TargetP95Ms = 3000,
    [double]$TargetErrorPct = 1.0
)
$ErrorActionPreference = 'Stop'

$here = $PSScriptRoot
$plan = Join-Path $here 'mpp-portal.jmx'
$jmeter = Join-Path $JMeterHome 'bin\jmeter.bat'
if (-not (Test-Path $jmeter)) { throw "JMeter not found at $jmeter (use -JMeterHome)." }
if (-not (Test-Path (Join-Path $here 'data\users.csv'))) { throw 'tests\Performance\data\users.csv is missing: run PerformanceSeeder first (see README).' }
$password = $env:PERF_SEED_PASSWORD
if ([string]::IsNullOrEmpty($password)) { throw 'Set $env:PERF_SEED_PASSWORD to the password used for PerformanceSeeder.' }

$uri = [Uri]$BaseUrl
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$out = Join-Path $here "results\$stamp-$Scenario-${Users}u"
New-Item -ItemType Directory -Force $out | Out-Null

$counts = @{ login = 0; feed = 0; proposal = 0 }; $counts[$Scenario] = $Users
$props = Join-Path $out 'run.properties'
@(
    "host=$($uri.Host)", "port=$($uri.Port)", "protocol=$($uri.Scheme)",
    "login_users=$($counts.login)", "feed_users=$($counts.feed)", "proposal_users=$($counts.proposal)",
    "ramp=$RampSeconds", "duration=$DurationSeconds",
    # Keep the one-off sign-in of P2/P3 users out of the report: only P1/P2/P3 samples are measured.
    'jmeter.reportgenerator.sample_filter=^P[123] .*',
    # Record only the main request, not each redirect hop (-0, -1 ...), so nothing is counted twice.
    'jmeter.save.saveservice.subresults=false',
    # Like a browser, never reuse a keep-alive connection the server has already closed. Apache closes
    # idle connections after 5 s (KeepAliveTimeout) and P3 waits 4-6 s between requests, so without
    # this JMeter reported "failed to respond" (staging run, 17 Nov 2026). Check connections idle for
    # over 1 s before reuse, and close idle ones after 4 s.
    'httpclient4.validate_after_inactivity=1000',
    'httpclient4.idletimeout=4000',
    "jmeter.reportgenerator.apdex_satisfied_threshold=1000",
    "jmeter.reportgenerator.apdex_tolerated_threshold=$TargetP95Ms"
) | Set-Content -Encoding ASCII $props
$secret = Join-Path $env:TEMP ("mpp-perf-" + [guid]::NewGuid() + '.properties')
"password=$($password.Replace('\', '\\'))" | Set-Content -Encoding ASCII $secret

"Scenario ${Scenario}: $Users users, ramp $RampSeconds s, hold $DurationSeconds s against $BaseUrl"
try {
    & $jmeter -n -t $plan -q $props -q $secret -l (Join-Path $out 'results.jtl') -j (Join-Path $out 'jmeter.log') -e -o (Join-Path $out 'report')
    if ($LASTEXITCODE -ne 0) { throw "JMeter exited with code $LASTEXITCODE" }
} finally {
    Remove-Item -LiteralPath $secret -ErrorAction SilentlyContinue
}

# Summarise from the report's statistics.json and compare with the Table 5.2 targets.
$stats = Get-Content (Join-Path $out 'report\statistics.json') -Raw | ConvertFrom-Json
$rows = foreach ($p in $stats.PSObject.Properties) {
    $s = $p.Value
    [pscustomobject]@{
        Request = $s.transaction; Samples = $s.sampleCount; 'Errors %' = [math]::Round($s.errorPct, 2)
        'Mean ms' = [math]::Round($s.meanResTime); 'Median ms' = [math]::Round($s.medianResTime)
        'P90 ms' = [math]::Round($s.pct1ResTime); 'P95 ms' = [math]::Round($s.pct2ResTime); 'P99 ms' = [math]::Round($s.pct3ResTime)
        'Req/s' = [math]::Round($s.throughput, 2)
    }
}
$total = $rows | Where-Object Request -eq 'Total'
$meets = ($total.'P95 ms' -lt $TargetP95Ms) -and ($total.'Errors %' -lt $TargetErrorPct)
$md = @(
    "# Performance run: ${Scenario}",
    '',
    "- Date: $(Get-Date -Format 'yyyy-MM-dd HH:mm zzz')",
    "- Target: $BaseUrl",
    "- Load: $Users concurrent users, ramp-up $RampSeconds s, hold $DurationSeconds s",
    "- Machine: $((Get-CimInstance Win32_Processor | Select-Object -First 1).Name.Trim()), $([math]::Round((Get-CimInstance Win32_ComputerSystem).TotalPhysicalMemory / 1GB, 1)) GB RAM",
    "- Targets (Table 5.2, to confirm): 95th percentile < $TargetP95Ms ms, errors < $TargetErrorPct %",
    "- **Result: $(if ($meets) { 'meets both targets' } else { 'does NOT meet the targets' })** (all measured requests together)",
    '',
    '| Request | Samples | Errors % | Mean ms | Median ms | P90 ms | P95 ms | P99 ms | Req/s |',
    '|---|---|---|---|---|---|---|---|---|'
)
foreach ($r in $rows) { $md += "| $($r.Request) | $($r.Samples) | $($r.'Errors %') | $($r.'Mean ms') | $($r.'Median ms') | $($r.'P90 ms') | $($r.'P95 ms') | $($r.'P99 ms') | $($r.'Req/s') |" }
$md += ''; $md += 'Full HTML report: report/index.html'
$md | Set-Content -Encoding UTF8 (Join-Path $out 'summary.md')

$rows | Format-Table -AutoSize
"Result: $(if ($meets) { 'meets' } else { 'does NOT meet' }) the targets (P95 < $TargetP95Ms ms, errors < $TargetErrorPct %)."
"Saved: $out"

